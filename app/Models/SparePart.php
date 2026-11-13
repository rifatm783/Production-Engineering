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

    // Status persediaan (dihitung, tidak disimpan).
    public const STOCK_EMPTY = 'empty';
    public const STOCK_LOW = 'low';
    public const STOCK_REORDER = 'reorder';
    public const STOCK_SAFE = 'safe';
    public const STOCK_INSUFFICIENT = 'insufficient';

    public const STOCK_LABELS = [
        self::STOCK_EMPTY => 'Stok kosong',
        self::STOCK_LOW => 'Hampir habis',
        self::STOCK_REORDER => 'Perlu reorder',
        self::STOCK_SAFE => 'Aman',
        self::STOCK_INSUFFICIENT => 'Data belum mencukupi',
    ];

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
        'unit',
        'initial_stock',
        'status',
        'unit_price',
        'criticality',
    ];

    // Tingkat kritis spare part (diisi pengguna).
    public const CRIT_HIGH = 'high';
    public const CRIT_MEDIUM = 'medium';
    public const CRIT_LOW = 'low';

    public const CRITICALITY_LABELS = [
        self::CRIT_HIGH => 'Tinggi',
        self::CRIT_MEDIUM => 'Sedang',
        self::CRIT_LOW => 'Rendah',
    ];

    /** Teks yang diterima di Excel untuk kolom Tingkat Kritis. */
    public const CRITICALITY_ALIASES = [
        'tinggi' => self::CRIT_HIGH, 'kritis' => self::CRIT_HIGH, 'critical' => self::CRIT_HIGH, 'high' => self::CRIT_HIGH, 'a' => self::CRIT_HIGH, '1' => self::CRIT_HIGH,
        'sedang' => self::CRIT_MEDIUM, 'medium' => self::CRIT_MEDIUM, 'b' => self::CRIT_MEDIUM, '2' => self::CRIT_MEDIUM,
        'rendah' => self::CRIT_LOW, 'low' => self::CRIT_LOW, 'c' => self::CRIT_LOW, '3' => self::CRIT_LOW,
    ];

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

    /** Filter ?crit=high|medium|low|none (none = belum ditentukan). */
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

    /** Urutan kritis: Tinggi → Sedang → Rendah → belum ditentukan. */
    public static function criticalityOrderSql(): string
    {
        return "CASE spare_parts.criticality WHEN 'high' THEN 1 WHEN 'medium' THEN 2 WHEN 'low' THEN 3 ELSE 4 END";
    }

    protected function casts(): array
    {
        return [
            'initial_stock' => 'integer',
            'current_stock' => 'integer',
            'unit_price' => 'decimal:2',
            'price_updated_at' => 'datetime',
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
     * Ekspresi SQL status stok. Urutan pemeriksaan (tidak tumpang tindih):
     * 1. stok = 0                     -> empty (stok kosong)
     * 2. 0 < stok <= batas hampir habis -> low (hampir habis, peringatan dini)
     * 3. ROP belum dapat dihitung     -> insufficient (data belum mencukupi)
     * 4. stok <= ROP                  -> reorder (perlu reorder)
     * 5. stok > ROP                   -> safe (aman)
     */
    public static function statusSql(): string
    {
        $low = Setting::lowStockThreshold();

        return "CASE
            WHEN spare_parts.current_stock = 0 THEN 'empty'
            WHEN spare_parts.current_stock <= {$low} THEN 'low'
            WHEN ip.reorder_point IS NULL OR ip.calculation_status <> 'calculated' THEN 'insufficient'
            WHEN spare_parts.current_stock <= ip.reorder_point THEN 'reorder'
            ELSE 'safe' END";
    }

    public static function statusOrderSql(): string
    {
        return 'CASE ('.self::statusSql().")
            WHEN 'empty' THEN 1 WHEN 'low' THEN 2 WHEN 'reorder' THEN 3 WHEN 'insufficient' THEN 4 ELSE 5 END";
    }

    /** Tambahkan kolom SS, ROP, dan stock_status ke query. */
    public function scopeWithStockStatus(Builder $query): Builder
    {
        return $query
            ->leftJoin('inventory_parameters as ip', 'ip.spare_part_id', '=', 'spare_parts.id')
            ->select('spare_parts.*', 'ip.safety_stock', 'ip.reorder_point', 'ip.calculation_status', 'ip.calculated_at')
            ->selectRaw(self::statusSql().' as stock_status');
    }

    public function scopeWhereStockStatus(Builder $query, string|array $status): Builder
    {
        $statuses = (array) $status;
        $placeholders = implode(',', array_fill(0, count($statuses), '?'));

        return $query->whereRaw('('.self::statusSql().") in ($placeholders)", $statuses);
    }

    /** Status stok untuk satu objek (dipakai bila tidak memakai scope). */
    /** Status yang perlu ditindaklanjuti (muncul di Notifikasi). */
    public const ALERT_STATUSES = [self::STOCK_EMPTY, self::STOCK_LOW, self::STOCK_REORDER];

    public function stockStatus(): string
    {
        if (isset($this->attributes['stock_status'])) {
            return $this->attributes['stock_status'];
        }

        if ($this->current_stock === 0) {
            return self::STOCK_EMPTY;
        }
        if ($this->current_stock <= Setting::lowStockThreshold()) {
            return self::STOCK_LOW;
        }

        $param = $this->inventoryParameter;
        if (! $param || $param->calculation_status !== InventoryParameter::STATUS_CALCULATED || $param->reorder_point === null) {
            return self::STOCK_INSUFFICIENT;
        }

        return $this->current_stock <= (float) $param->reorder_point ? self::STOCK_REORDER : self::STOCK_SAFE;
    }
}
