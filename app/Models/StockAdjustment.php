<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockAdjustment extends Model
{
    protected $fillable = [
        'adjustment_code',
        'spare_part_id',
        'adjustment_date',
        'system_stock',
        'physical_stock',
        'difference',
        'batch_code',
        'notes',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'adjustment_date' => 'date',
            'system_stock' => 'integer',
            'physical_stock' => 'integer',
            'difference' => 'integer',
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
}
