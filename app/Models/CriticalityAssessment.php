<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Criticality Assessment: 5 parameter, skor 1–5 (5 = paling kritis).
 * Total 5–25 → A ≥ 19, B 13–18, C ≤ 12.
 */
class CriticalityAssessment extends Model
{
    public const SCORE_MIN = 1;
    public const SCORE_MAX = 5;
    public const THRESHOLD_A = 19;
    public const THRESHOLD_B = 13;

    /** Parameter penilaian beserta arti skor 1 dan skor 5. */
    public const PARAMETERS = [
        'production_impact' => ['Dampak ke produksi bila part habis', '1 = tidak berdampak', '5 = produksi/die berhenti total'],
        'substitute_availability' => ['Ketersediaan pengganti/substitusi', '1 = banyak pengganti', '5 = tidak ada pengganti'],
        'procurement_lead_time' => ['Lead time pengadaan', '1 = sangat cepat', '5 = sangat lama'],
        'usage_frequency' => ['Frekuensi pemakaian', '1 = sangat jarang', '5 = sangat sering'],
        'part_value' => ['Harga/nilai part', '1 = sangat murah', '5 = sangat mahal'],
    ];

    protected $fillable = [
        'spare_part_id', 'production_impact', 'substitute_availability', 'procurement_lead_time',
        'usage_frequency', 'part_value', 'total_score', 'criticality', 'notes', 'user_id',
    ];

    protected function casts(): array
    {
        return array_fill_keys(array_merge(array_keys(self::PARAMETERS), ['total_score']), 'integer');
    }

    public static function classify(int $total): string
    {
        return $total >= self::THRESHOLD_A ? SparePart::CRIT_A : ($total >= self::THRESHOLD_B ? SparePart::CRIT_B : SparePart::CRIT_C);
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
