<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';
    public const ROLE_OPERATOR = 'operator';

    public const STATUS_PENDING = 'pending';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_INACTIVE = 'inactive';

    public const ROLE_LABELS = [
        self::ROLE_ADMIN => 'Admin/Supervisor',
        self::ROLE_OPERATOR => 'Operator',
    ];

    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'Menunggu persetujuan',
        self::STATUS_ACTIVE => 'Aktif',
        self::STATUS_REJECTED => 'Ditolak',
        self::STATUS_INACTIVE => 'Nonaktif',
    ];

    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'role',
        'status',
        'must_change_password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function roleLabel(): string
    {
        return self::ROLE_LABELS[$this->role] ?? $this->role;
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function initials(): string
    {
        $words = preg_split('/\s+/', trim($this->name)) ?: [];
        $initials = '';
        foreach (array_slice($words, 0, 2) as $word) {
            $initials .= mb_strtoupper(mb_substr($word, 0, 1));
        }

        return $initials !== '' ? $initials : '?';
    }

    /**
     * Apakah akun ini sudah meninggalkan jejak data (transaksi, kartu stok,
     * opname, keputusan persetujuan)? Akun seperti ini tidak boleh dihapus
     * permanen agar riwayat tetap utuh; cukup dinonaktifkan.
     */
    public function hasDataHistory(): bool
    {
        return IncomingTransaction::where('user_id', $this->id)->orWhere('cancelled_by', $this->id)->exists()
            || OutgoingTransaction::where('user_id', $this->id)->orWhere('cancelled_by', $this->id)->exists()
            || StockMovement::where('user_id', $this->id)->exists()
            || StockAdjustment::where('user_id', $this->id)->exists()
            || AccountApproval::where('approved_by', $this->id)->exists()
            || Upload::where('user_id', $this->id)->exists()
            || Procurement::where('user_id', $this->id)->exists()
            || CriticalityAssessment::where('user_id', $this->id)->exists();
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(AccountApproval::class, 'user_id');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }
}
