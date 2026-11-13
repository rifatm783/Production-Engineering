<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Upload extends Model
{
    protected $table = 'uploaded_files';

    public const CAT_MASTER = 'master_import';
    public const CAT_OPNAME = 'opname_import';
    public const CAT_INITIAL = 'initial_import';
    public const CAT_DOCUMENT = 'document';

    public const CATEGORY_LABELS = [
        self::CAT_MASTER => 'Import master spare part',
        self::CAT_OPNAME => 'Upload stock opname',
        self::CAT_INITIAL => 'Import data awal',
        self::CAT_DOCUMENT => 'Dokumen pendukung',
    ];

    public const ST_PREVIEW = 'preview';
    public const ST_APPLIED = 'applied';
    public const ST_REJECTED = 'rejected';
    public const ST_CANCELLED = 'cancelled';
    public const ST_ARCHIVED = 'archived';

    public const STATUS_LABELS = [
        self::ST_PREVIEW => 'Pratinjau, belum disimpan',
        self::ST_APPLIED => 'Diproses ke data',
        self::ST_REJECTED => 'Ditolak (ada kesalahan)',
        self::ST_CANCELLED => 'Dibatalkan',
        self::ST_ARCHIVED => 'Arsip',
    ];

    public const SPREADSHEETS = ['xlsx', 'xls', 'csv'];
    public const INLINE = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg'];

    protected $fillable = [
        'category', 'status', 'original_name', 'path', 'extension', 'mime_type',
        'size', 'checksum', 'reference', 'summary', 'notes', 'user_id',
    ];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function categoryLabel(): string
    {
        return self::CATEGORY_LABELS[$this->category] ?? $this->category;
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function isSpreadsheet(): bool
    {
        return in_array($this->extension, self::SPREADSHEETS, true);
    }

    public function isInlineViewable(): bool
    {
        return isset(self::INLINE[$this->extension]);
    }

    public function sizeLabel(): string
    {
        $kb = $this->size / 1024;

        return $kb >= 1024 ? number_format($kb / 1024, 1, ',', '.').' MB' : number_format(max($kb, 0.1), 1, ',', '.').' KB';
    }

    public function scopeFilter(Builder $q, array $f): Builder
    {
        return $q
            ->when($f['category'] ?? null, fn ($q, $v) => $q->where('category', $v))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['user'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->when(trim((string) ($f['q'] ?? '')) !== '', function ($q) use ($f) {
                $like = '%'.trim($f['q']).'%';
                $q->where(fn ($w) => $w->where('original_name', 'like', $like)
                    ->orWhere('reference', 'like', $like)
                    ->orWhere('summary', 'like', $like)
                    ->orWhere('notes', 'like', $like));
            });
    }
}
