<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Riwayat shot & preventive die. */
class DieShotLog extends Model
{
    public const T_CREATE = 'create';
    public const T_SHOT = 'shot';
    public const T_MAINTENANCE_IN = 'maintenance_in';
    public const T_PREVENTIVE = 'preventive';
    public const T_EDIT = 'edit';

    public const TYPE_LABELS = [
        self::T_CREATE => 'Data awal',
        self::T_SHOT => 'Update shot',
        self::T_MAINTENANCE_IN => 'Masuk maintenance',
        self::T_PREVENTIVE => 'Preventive selesai',
        self::T_EDIT => 'Koreksi data',
    ];

    protected $fillable = ['die_id', 'type', 'previous_running', 'running_shot', 'after_shot', 'recorded_on', 'notes', 'user_id'];

    protected function casts(): array
    {
        return [
            'recorded_on' => 'date', 'previous_running' => 'integer',
            'running_shot' => 'integer', 'after_shot' => 'integer',
        ];
    }

    public function die(): BelongsTo
    {
        return $this->belongsTo(DieMaster::class, 'die_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->type] ?? $this->type;
    }
}
