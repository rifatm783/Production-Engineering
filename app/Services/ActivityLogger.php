<?php

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Audit trail: mencatat siapa melakukan apa, pada data apa, dan kapan.
 */
class ActivityLogger
{
    public static function log(
        string $activity,
        string $description,
        ?Model $subject = null,
        array $properties = [],
        ?int $userId = null,
    ): ActivityLog {
        return ActivityLog::create([
            'user_id' => $userId ?? Auth::id(),
            'activity' => $activity,
            'description' => $description,
            'subject_type' => $subject?->getTable(),
            'subject_id' => $subject?->getKey(),
            'properties' => $properties ?: null,
            'ip_address' => request()?->ip(),
        ]);
    }

    /** Ambil hanya kolom yang berubah: ['before' => [...], 'after' => [...]]. */
    public static function diff(array $before, array $after): array
    {
        $changed = [];
        foreach ($after as $key => $value) {
            if (array_key_exists($key, $before) && (string) $before[$key] !== (string) $value) {
                $changed['before'][$key] = $before[$key];
                $changed['after'][$key] = $value;
            }
        }

        return $changed;
    }
}
