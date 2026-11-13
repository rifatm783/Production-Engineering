<?php

namespace App\Models;

use Database\Factories\SparePartFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SparePart extends Model
{
    /** @use HasFactory<SparePartFactory> */
    use HasFactory;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';

    // Status pengendalian stok (dihitung, tidak disimpan). Berbasis SS & ROP:
    //   Stock Out : stok = 0
    //   Critical  : 0 < stok ≤ Safety Stock
    //   Warning   : Safety Stock < stok ≤ ROP
    //   Aman      : stok > ROP
    //   Belum dapat dinilai: stok > 0 tetapi SS/ROP belum ada
    // Kelengkapan data SS/ROP ditampilkan terpisah (InventoryParameter::REVIEW_*).
    public const STOCK_EMPTY = 'empty';
    public const STOCK_CRITICAL = 'critical';
    public const STOCK_REORDER = 'reorder';
    public const STOCK_SAFE = 'safe';
    public const STOCK_INSUFFICIENT = 'insufficient';

    public const STOCK_LABELS = [
        self::STOCK_EMPTY => 'Stock Out',
        self::STOCK_CRITICAL => 'Critical',
        self::STOCK_REORDER => 'Warning',
        self::STOCK_SAFE => 'Aman',
        self::STOCK_INSUFFICIENT => 'Belum dapat dinilai',
    ];

    /** Status yang menimbulkan alert di Notifikasi. */
    public const ALERT_STATUSES = [self::STOCK_EMPTY, self::STOCK_CRITICAL, self::STOCK_REORDER];

    /**
     * current_stock sengaja TIDAK ada di $fillable: nilainya hanya diubah
     * oleh StockService melalui transaksi.
     */
    protected $fillable = [
        'unique_code',
        'part_code',
        'part_name',
        'die_number',
        'customer',
        'supplier',
        'standard_lead_time',
        'unit',
        'initial_stock',
        'status',
        'unit_price',
        'criticality',
    ];

    // Criticality Level (A paling kritis).
    public const CRIT_A = 'A';
    public const CRIT_B = 'B';
    public const CRIT_C = 'C';

    public const CRITICALITY_LABELS = [
        self::CRIT_A => 'A',
        self::CRIT_B => 'B',
        self::CRIT_C => 'C',
    ];

    public const CRITICALITY_DESCRIPTIONS = [
        self::CRIT_A => 'Kritis: kehabisan menghentikan produksi',
        self::CRIT_B => 'Penting: berdampak tetapi masih ada alternatif',
        self::CRIT_C => 'Umum: dampak kecil',
    ];

    /** Teks yang diterima di Excel untuk kolom Criticality. */
    public const CRITICALITY_ALIASES = [
        'a' => self::CRIT_A, 'tinggi' => self::CRIT_A, 'kritis' => self::CRIT_A, 'critical' => self::CRIT_A, 'high' => self::CRIT_A,
        'b' => self::CRIT_B, 'sedang' => self::CRIT_B, 'medium' => self::CRIT_B,
        'c' => self::CRIT_C, 'rendah' => self::CRIT_C, 'low' => self::CRIT_C,
    ];

    // Prioritas alert = gabungan status stok dan criticality.
    public const PRIORITY_LABELS = [1 => 'P1 · Mendesak', 2 => 'P2 · Tinggi', 3 => 'P3 · Normal'];

    protected static function booted(): void
    {
        // Catat kapan harga terakhir diubah.
        static::saving(function (SparePart $part) {
            if ($part->isDirty('unit_price')) {
                $part->price_updated_at = $part->unit_price === null ? null : now();
            }
        });
    }

    public function criticalityLabel(): ?string
    {
        return self::CRITICALITY_LABELS[$this->criticality] ?? null;
    }

    /** Nilai persediaan = stok × harga satuan (null bila harga belum diisi). */
    public function stockValue(): ?float
    {
        return $this->unit_price === null ? null : $this->current_stock * (float) $this->unit_price;
    }

    /** Filter ?crit=A|B|C|none (none = belum ditentukan). */
    public static function applyCriticalityFilter(Builder $q, ?string $crit): Builder
    {
        if ($crit === 'none') {
            return $q->whereNull('spare_parts.criticality');
        }
        if (isset(self::CRITICALITY_LABELS[$crit ?? ''])) {
            return $q->where('spare_parts.criticality', $crit);
        }

        return $q;
    }

    /** Urutan kritis: A → B → C → belum ditentukan. */
    public static function criticalityOrderSql(): string
    {
        return "CASE spare_parts.criticality WHEN 'A' THEN 1 WHEN 'B' THEN 2 WHEN 'C' THEN 3 ELSE 4 END";
    }

    /**
     * Prioritas alert (1 = paling mendesak):
     *            Stock Out  Critical  Warning
     *   A           P1         P1        P2
     *   B           P1         P2        P3
     *   C / kosong  P2         P3        P3
     */
    public static function priority(string $stockStatus, ?string $criticality): ?int
    {
        $matrix = [
            self::CRIT_A => [self::STOCK_EMPTY => 1, self::STOCK_CRITICAL => 1, self::STOCK_REORDER => 2],
            self::CRIT_B => [self::STOCK_EMPTY => 1, self::STOCK_CRITICAL => 2, self::STOCK_REORDER => 3],
            'other' => [self::STOCK_EMPTY => 2, self::STOCK_CRITICAL => 3, self::STOCK_REORDER => 3],
        ];

        return ($matrix[$criticality] ?? $matrix['other'])[$stockStatus] ?? null;
    }

    /** @param  string|null  $statusExpr  ekspresi SQL status stok (bawaan: statusSql()) */
    public static function prioritySql(?string $statusExpr = null): string
    {
        $s = '('.($statusExpr ?? self::statusSql()).')';

        return "CASE
            WHEN spare_parts.criticality = 'A' AND {$s} IN ('empty','critical') THEN 1
            WHEN spare_parts.criticality = 'A' THEN 2
            WHEN spare_parts.criticality = 'B' AND {$s} = 'empty' THEN 1
            WHEN spare_parts.criticality = 'B' AND {$s} = 'critical' THEN 2
            WHEN {$s} = 'empty' THEN 2
            ELSE 3 END";
    }

    protected function casts(): array
    {
        return [
            'initial_stock' => 'integer',
            'current_stock' => 'integer',
            'unit_price' => 'decimal:2',
            'price_updated_at' => 'datetime',
            'standard_lead_time' => 'integer',
        ];
    }

    public function incomingTransactions(): HasMany
    {
        return $this->hasMany(IncomingTransaction::class);
    }

    public function outgoingTransactions(): HasMany
    {
        return $this->hasMany(OutgoingTransaction::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function stockAdjustments(): HasMany
    {
        return $this->hasMany(StockAdjustment::class);
    }

    public function criticalityAssessments(): HasMany
    {
        return $this->hasMany(CriticalityAssessment::class);
    }

    public function latestAssessment(): HasOne
    {
        return $this->hasOne(CriticalityAssessment::class)->latestOfMany();
    }

    public function procurements(): HasMany
    {
        return $this->hasMany(Procurement::class);
    }

    /** Pengadaan yang masih berjalan (PR/PO/Delivery). */
    public function openProcurement(): HasOne
    {
        return $this->hasOne(Procurement::class)->ofMany(['id' => 'max'], fn ($q) => $q->whereIn('status', Procurement::OPEN_STATUSES));
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(StockAlert::class);
    }

    /**
     * Stok kosong dipisah menjadi "pernah tersedia" (pernah punya saldo > 0)
     * dan "belum pernah memiliki stok" (saldo kartu stok selalu 0).
     */
    public function scopeEverStocked(Builder $query, bool $ever = true): Builder
    {
        $sub = fn ($q) => $q->selectRaw('1')->from('stock_movements as smv')
            ->whereColumn('smv.spare_part_id', 'spare_parts.id')->where('smv.stock_after', '>', 0);

        return $ever ? $query->whereExists($sub) : $query->whereNotExists($sub);
    }

    public function inventoryParameter(): HasOne
    {
        return $this->hasOne(InventoryParameter::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /** Sudah punya transaksi masuk/keluar (selain stok awal)? */
    public function hasTransactions(): bool
    {
        return $this->incomingTransactions()->exists()
            || $this->outgoingTransactions()->exists()
            || $this->stockAdjustments()->exists();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('spare_parts.status', self::STATUS_ACTIVE);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $like = '%'.$term.'%';
            $q->where('spare_parts.unique_code', 'like', $like)
                ->orWhere('spare_parts.part_code', 'like', $like)
                ->orWhere('spare_parts.part_name', 'like', $like);
        });
    }

    /**
     * Ekspresi SQL status pengendalian stok. Urutan pemeriksaan:
     * 1. stok = 0                         -> empty (Stock Out)
     * 2. SS/ROP belum ada                 -> insufficient (Belum dapat dinilai)
     * 3. stok <= Safety Stock             -> critical
     * 4. stok <= ROP                      -> reorder (Warning)
     * 5. stok > ROP                       -> safe (Aman)
     */
    public static function statusSql(): string
    {
        return "CASE
            WHEN spare_parts.current_stock = 0 THEN 'empty'
            WHEN ip.reorder_point IS NULL OR ip.calculation_status <> 'calculated' THEN 'insufficient'
            WHEN spare_parts.current_stock <= ip.safety_stock THEN 'critical'
            WHEN spare_parts.current_stock <= ip.reorder_point THEN 'reorder'
            ELSE 'safe' END";
    }

    public static function statusOrderSql(): string
    {
        return 'CASE ('.self::statusSql().")
            WHEN 'empty' THEN 1 WHEN 'critical' THEN 2 WHEN 'reorder' THEN 3 WHEN 'insufficient' THEN 4 ELSE 5 END";
    }

    /** Tambahkan kolom SS, ROP, dan stock_status ke query. */
    public function scopeWithStockStatus(Builder $query): Builder
    {
        return $query
            ->leftJoin('inventory_parameters as ip', 'ip.spare_part_id', '=', 'spare_parts.id')
            ->select('spare_parts.*', 'ip.safety_stock', 'ip.reorder_point', 'ip.calculation_status', 'ip.review_status', 'ip.calculated_at')
            ->selectRaw(self::statusSql().' as stock_status');
    }

    public function scopeWhereStockStatus(Builder $query, string|array $status): Builder
    {
        $statuses = (array) $status;
        $placeholders = implode(',', array_fill(0, count($statuses), '?'));

        return $query->whereRaw('('.self::statusSql().") in ($placeholders)", $statuses);
    }

    /** Status stok untuk satu objek (dipakai bila tidak memakai scope). */
    public function stockStatus(): string
    {
        if (isset($this->attributes['stock_status'])) {
            return $this->attributes['stock_status'];
        }

        if ($this->current_stock === 0) {
            return self::STOCK_EMPTY;
        }

        $param = $this->inventoryParameter;
        if (! $param || $param->calculation_status !== InventoryParameter::STATUS_CALCULATED || $param->reorder_point === null) {
            return self::STOCK_INSUFFICIENT;
        }

        if ($this->current_stock <= (float) $param->safety_stock) {
            return self::STOCK_CRITICAL;
        }

        return $this->current_stock <= (float) $param->reorder_point ? self::STOCK_REORDER : self::STOCK_SAFE;
    }
}
