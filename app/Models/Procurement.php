<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Status pengadaan spare part: PR → PO → Delivery → Received (atau Dibatalkan). */
class Procurement extends Model
{
    public const ST_PR = 'pr';
    public const ST_PO = 'po';
    public const ST_DELIVERY = 'delivery';
    public const ST_RECEIVED = 'received';
    public const ST_CANCELLED = 'cancelled';

    /** "Belum Request" = tidak ada pengadaan yang berjalan. */
    public const NONE_LABEL = 'Belum Request';

    public const STATUS_LABELS = [
        self::ST_PR => 'PR',
        self::ST_PO => 'PO',
        self::ST_DELIVERY => 'Delivery',
        self::ST_RECEIVED => 'Received',
        self::ST_CANCELLED => 'Dibatalkan',
    ];

    public const OPEN_STATUSES = [self::ST_PR, self::ST_PO, self::ST_DELIVERY];

    protected $fillable = [
        'spare_part_id', 'status', 'quantity', 'pr_number', 'pr_date', 'po_number', 'po_date',
        'delivery_date', 'received_date', 'supplier', 'notes', 'incoming_transaction_id', 'user_id',
    ];

    protected function casts(): array
    {
        return [
            'pr_date' => 'date', 'po_date' => 'date', 'delivery_date' => 'date', 'received_date' => 'date',
            'quantity' => 'integer',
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

    public function incomingTransaction(): BelongsTo
    {
        return $this->belongsTo(IncomingTransaction::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    /** Tanggal awal untuk menghitung lead time: tanggal PR, bila kosong tanggal PO. */
    public function leadTimeStart(): ?\Illuminate\Support\Carbon
    {
        return $this->pr_date ?? $this->po_date;
    }
}
