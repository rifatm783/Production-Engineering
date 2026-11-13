<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryParameter extends Model
{
    public const STATUS_CALCULATED = 'calculated';
    public const STATUS_INSUFFICIENT = 'insufficient_data';

    // Status hasil perhitungan (kelengkapan & verifikasi data SS/ROP).
    public const REVIEW_INCOMPLETE = 'incomplete';
    public const REVIEW_PENDING = 'review';
    public const REVIEW_VERIFIED = 'verified';

    public const REVIEW_LABELS = [
        self::REVIEW_INCOMPLETE => 'Belum Lengkap',
        self::REVIEW_PENDING => 'Perlu Review',
        self::REVIEW_VERIFIED => 'Terverifikasi',
    ];

    public const LT_ACTUAL = 'actual';
    public const LT_STANDARD = 'standard';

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
        'review_status',
        'lead_time_source',
        'validation_notes',
        'verified_by',
        'verified_at',
        'calculated_at',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'calculated_at' => 'datetime',
            'verified_at' => 'datetime',
            'validation_notes' => 'array',
            'demand_data_points' => 'integer',
            'lead_time_data_points' => 'integer',
        ];
    }

    public function sparePart(): BelongsTo
    {
        return $this->belongsTo(SparePart::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function reviewLabel(): string
    {
        return self::REVIEW_LABELS[$this->review_status] ?? self::REVIEW_LABELS[self::REVIEW_INCOMPLETE];
    }

    public function isCalculated(): bool
    {
        return $this->calculation_status === self::STATUS_CALCULATED;
    }
}
