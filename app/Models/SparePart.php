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
    public const STOCK_REORDER = 'reorder';
    public const STOCK_SAFE = 'safe';
    public const STOCK_INSUFFICIENT = 'insufficient';

    public const STOCK_LABELS = [
        self::STOCK_EMPTY => 'Stok kosong',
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
    ];

    protected function casts(): array
    {
        return [
            'initial_stock' => 'integer',
            'current_stock' => 'integer',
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
     * 2. ROP belum dapat dihitung     -> insufficient (data belum mencukupi)
     * 3. stok <= ROP                  -> reorder (perlu reorder)
     * 4. stok > ROP                   -> safe (aman)
     */
    public static function statusSql(): string
    {
        return "CASE
            WHEN spare_parts.current_stock = 0 THEN 'empty'
            WHEN ip.reorder_point IS NULL OR ip.calculation_status <> 'calculated' THEN 'insufficient'
            WHEN spare_parts.current_stock <= ip.reorder_point THEN 'reorder'
            ELSE 'safe' END";
    }

    public static function statusOrderSql(): string
    {
        return 'CASE ('.self::statusSql().")
            WHEN 'empty' THEN 1 WHEN 'reorder' THEN 2 WHEN 'insufficient' THEN 3 ELSE 4 END";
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

        return $this->current_stock <= (float) $param->reorder_point ? self::STOCK_REORDER : self::STOCK_SAFE;
    }
}
