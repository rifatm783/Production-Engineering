<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    public const TYPE_INITIAL = 'initial';
    public const TYPE_IN = 'in';
    public const TYPE_OUT = 'out';

    public const TYPE_LABELS = [
        self::TYPE_INITIAL => 'Stok awal',
        self::TYPE_IN => 'Masuk',
        self::TYPE_OUT => 'Keluar',
    ];

    protected $fillable = [
        'spare_part_id',
        'transaction_type',
        'reference_id',
        'movement_date',
        'quantity',
        'stock_before',
        'stock_after',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'movement_date' => 'date',
            'quantity' => 'integer',
            'stock_before' => 'integer',
            'stock_after' => 'integer',
        ];
    }

    public function sparePart(): BelongsTo
    {
        return $this->belongsTo(SparePart::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->transaction_type] ?? $this->transaction_type;
    }
}
