<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Die dan jadwal preventive berbasis shot (papan "Monitoring Shot" PT).
 *
 *   Target            = After + Std Shot
 *   Toleransi (shot)  = Std Shot × toleransi% (bawaan ±10%)
 *   Waktunya preventive : Running ≥ Target − toleransi
 *   Lewat batas         : Running > Target + toleransi
 */
class DieMaster extends Model
{
    protected $table = 'dies';

    public const ST_NORMAL = 'normal';
    public const ST_DUE = 'due';
    public const ST_OVERDUE = 'overdue';
    public const ST_MAINTENANCE = 'maintenance';
    public const ST_NO_BASELINE = 'no_baseline';

    public const STATUS_LABELS = [
        self::ST_OVERDUE => 'Lewat batas',
        self::ST_DUE => 'Waktunya preventive',
        self::ST_MAINTENANCE => 'Sedang maintenance',
        self::ST_NORMAL => 'Normal',
        self::ST_NO_BASELINE => 'Data After belum diisi',
    ];

    /** Kelas warna badge (memakai warna status stok yang sudah ada). */
    public const STATUS_CLASS = [
        self::ST_OVERDUE => 'empty',
        self::ST_DUE => 'reorder',
        self::ST_MAINTENANCE => 'in',
        self::ST_NORMAL => 'safe',
        self::ST_NO_BASELINE => 'insufficient',
    ];

    /** Status yang tampil di dashboard (perlu tindakan). */
    public const ALERT_STATUSES = [self::ST_OVERDUE, self::ST_DUE, self::ST_MAINTENANCE];

    protected $fillable = [
        'die_number', 'customer', 'product_name', 'product_number', 'std_shot', 'tolerance_percent',
        'after_shot', 'running_shot', 'running_recorded_on', 'maintenance_date_in', 'maintenance_target_date',
        'last_preventive_on', 'location', 'notes', 'is_active',
    ];

    /** Ringkasan spare part die ini (diisi oleh attachSparePartSummary). */
    public ?array $spareSummary = null;

    protected function casts(): array
    {
        return [
            'std_shot' => 'integer', 'tolerance_percent' => 'integer',
            'after_shot' => 'integer', 'running_shot' => 'integer',
            'running_recorded_on' => 'date', 'maintenance_date_in' => 'date',
            'maintenance_target_date' => 'date', 'last_preventive_on' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function logs(): HasMany
    {
        return $this->hasMany(DieShotLog::class, 'die_id');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function target(): ?int
    {
        return $this->after_shot === null ? null : $this->after_shot + $this->std_shot;
    }

    public function toleranceShot(): int
    {
        return (int) round($this->std_shot * $this->tolerance_percent / 100);
    }

    /** Sisa shot sampai Target (negatif = sudah melewati Target). */
    public function remaining(): ?int
    {
        $target = $this->target();

        return $target === null ? null : $target - $this->running_shot;
    }

    public function status(): string
    {
        if ($this->maintenance_date_in !== null) {
            return self::ST_MAINTENANCE;
        }
        $target = $this->target();
        if ($target === null) {
            return self::ST_NO_BASELINE;
        }
        $tol = $this->toleranceShot();
        if ($this->running_shot > $target + $tol) {
            return self::ST_OVERDUE;
        }
        if ($this->running_shot >= $target - $tol) {
            return self::ST_DUE;
        }

        return self::ST_NORMAL;
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status()];
    }

    /** Persentase pemakaian shot sejak preventive terakhir (Running − After) / Std Shot. */
    public function usagePercent(): ?float
    {
        if ($this->after_shot === null || $this->std_shot <= 0) {
            return null;
        }

        return max(0, ($this->running_shot - $this->after_shot) / $this->std_shot * 100);
    }

    /**
     * Ringkasan ketersediaan spare part per die, dari master spare part (kolom die_number).
     * Sparepart dianggap ADA bila semua item aktif die tersebut stoknya ≥ 1.
     *
     * @return array<string, array{total:int, empty:int}>
     */
    public static function sparePartSummaries(array $dieNumbers): array
    {
        if ($dieNumbers === []) {
            return [];
        }

        return SparePart::query()->active()
            ->whereIn('die_number', $dieNumbers)
            ->selectRaw('die_number, COUNT(*) as total, SUM(CASE WHEN current_stock < 1 THEN 1 ELSE 0 END) as empty_count')
            ->groupBy('die_number')
            ->get()
            ->mapWithKeys(fn ($r) => [(string) $r->die_number => ['total' => (int) $r->total, 'empty' => (int) $r->empty_count]])
            ->all();
    }

    public static function attachSparePartSummary(Collection $dies): Collection
    {
        $map = self::sparePartSummaries($dies->pluck('die_number')->map(fn ($d) => (string) $d)->all());
        foreach ($dies as $die) {
            $die->spareSummary = $map[(string) $die->die_number] ?? ['total' => 0, 'empty' => 0];
        }

        return $dies;
    }

    /** Status sparepart: ready | missing | none. */
    public function spareStatus(): string
    {
        $s = $this->spareSummary ?? self::sparePartSummaries([(string) $this->die_number])[(string) $this->die_number] ?? ['total' => 0, 'empty' => 0];
        $this->spareSummary = $s;

        if ($s['total'] === 0) {
            return 'none';
        }

        return $s['empty'] > 0 ? 'missing' : 'ready';
    }

    public function spareLabel(): string
    {
        $this->spareStatus();
        $s = $this->spareSummary;

        return match ($this->spareStatus()) {
            'none' => 'Belum ada sparepart terdaftar',
            'missing' => "{$s['empty']} dari {$s['total']} sparepart kosong",
            default => "Sparepart tersedia ({$s['total']} item)",
        };
    }

    /** Urutan: Lewat batas → Waktunya → Maintenance → Normal → belum ada data; lalu sisa shot terkecil. */
    public static function sortForAttention(Collection $dies): Collection
    {
        $order = array_flip(array_keys(self::STATUS_LABELS));

        return $dies->sortBy([
            fn ($a, $b) => $order[$a->status()] <=> $order[$b->status()],
            fn ($a, $b) => ($a->remaining() ?? PHP_INT_MAX) <=> ($b->remaining() ?? PHP_INT_MAX),
            fn ($a, $b) => strcmp((string) $a->die_number, (string) $b->die_number),
        ])->values();
    }

    /** Die aktif yang perlu tindakan, untuk dashboard. */
    public static function needingAttention(): Collection
    {
        $dies = self::active()->get()->filter(fn (DieMaster $d) => in_array($d->status(), self::ALERT_STATUSES, true));

        return self::sortForAttention(self::attachSparePartSummary(new Collection($dies->values()->all())));
    }
}
