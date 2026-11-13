<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Alert stok (Stock Out / Critical / Warning). Dibuka otomatis saat status
 * stok masuk kategori alert, ditindaklanjuti dengan Acknowledged lalu
 * Resolved (manual), atau tertutup otomatis saat stok kembali aman.
 */
class StockAlert extends Model
{
    public const RES_MANUAL = 'manual';
    public const RES_AUTO = 'auto';

    protected $fillable = [
        'spare_part_id', 'level', 'opened_at', 'acknowledged_at', 'acknowledged_by', 'acknowledge_note',
        'resolved_at', 'resolved_by', 'resolution', 'resolution_note',
    ];

    protected function casts(): array
    {
        return ['opened_at' => 'datetime', 'acknowledged_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function sparePart(): BelongsTo
    {
        return $this->belongsTo(SparePart::class);
    }

    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereNull('stock_alerts.resolved_at');
    }

    public function isOpen(): bool
    {
        return $this->resolved_at === null;
    }

    public function stateLabel(): string
    {
        return match (true) {
            $this->resolved_at !== null => 'Resolved',
            $this->acknowledged_at !== null => 'Acknowledged',
            default => 'Baru',
        };
    }
}
