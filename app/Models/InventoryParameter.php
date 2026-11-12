<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryParameter extends Model
{
    public const STATUS_CALCULATED = 'calculated';
    public const STATUS_INSUFFICIENT = 'insufficient_data';

    protected $fillable = [
        'spare_part_id',
        'period_start',
        'period_end',
        'average_daily_demand',
        'maximum_daily_demand',
        'average_lead_time',
        'maximum_lead_time',
        'demand_data_points',
        'lead_time_data_points',
        'safety_stock',
        'reorder_point',
        'calculation_status',
        'calculated_at',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'calculated_at' => 'datetime',
            'demand_data_points' => 'integer',
            'lead_time_data_points' => 'integer',
        ];
    }

    public function sparePart(): BelongsTo
    {
        return $this->belongsTo(SparePart::class);
    }

    public function isCalculated(): bool
    {
        return $this->calculation_status === self::STATUS_CALCULATED;
    }
}
