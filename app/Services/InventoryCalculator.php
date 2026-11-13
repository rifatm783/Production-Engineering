<?php

namespace App\Services;

use App\Models\IncomingTransaction;
use App\Models\InventoryParameter;
use App\Models\OutgoingTransaction;
use App\Models\SparePart;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Menghitung Safety Stock (SS) dan Reorder Point (ROP).
 *
 *   SS  = (Dmax x Lmax) - (Davg x Lavg)
 *   ROP = (Davg x Lavg) + SS
 *
 * Davg  = total pemakaian dalam periode / jumlah hari kerja periode
 * Dmax  = laju pemakaian tertinggi per hari kerja pada satu periode agregasi
 *         (bulan/minggu, lihat config/inventory.php): pemakaian periode
 *         tersebut / jumlah hari kerja penuh periode tersebut
 * Lavg  = rata-rata lead time (hari kerja) dari transaksi barang masuk
 * Lmax  = lead time terlama (hari kerja)
 *
 * Transaksi yang dibatalkan dan penyesuaian stock opname tidak dihitung
 * sebagai pemakaian maupun lead time.
 *
 * Bila jumlah data kurang dari batas minimum, SS dan ROP TIDAK diisi
 * (NULL) dan statusnya "insufficient_data". Tidak ada angka asumsi.
 *
 * Status hasil (review_status):
 *  - Belum Lengkap : data pemakaian/lead time/periode belum memenuhi syarat
 *  - Perlu Review  : SS/ROP terhitung, menunggu verifikasi Admin/Supervisor
 *                    (termasuk bila lead time memakai lead time standar master)
 *  - Terverifikasi : sudah diperiksa Admin; tetap terverifikasi selama hasil
 *                    hitung ulang tidak berubah
 */
class InventoryCalculator
{
    /** @return array{calculated:int, insufficient:int} */
    public function calculateAll(Carbon $start, Carbon $end): array
    {
        $result = ['calculated' => 0, 'insufficient' => 0];

        SparePart::active()->orderBy('id')->chunkById(200, function ($parts) use ($start, $end, &$result) {
            foreach ($parts as $part) {
                $param = $this->calculate($part, $start, $end);
                $param->isCalculated() ? $result['calculated']++ : $result['insufficient']++;
            }
        });
        app(AlertService::class)->sync();

        return $result;
    }

    public function calculate(SparePart $part, Carbon $start, Carbon $end): InventoryParameter
    {
        $start = $start->copy()->startOfDay();
        $end = $end->copy()->startOfDay();

        $outgoing = OutgoingTransaction::valid()->where('spare_part_id', $part->id)
            ->whereBetween('transaction_date', [$start->toDateString(), $end->toDateString()])
            ->get(['transaction_date', 'quantity']);

        $leadTimes = IncomingTransaction::valid()->where('spare_part_id', $part->id)
            ->whereBetween('transaction_date', [$start->toDateString(), $end->toDateString()])
            ->whereNotNull('lead_time_days')
            ->pluck('lead_time_days')
            ->map(fn ($v) => (int) $v);

        $workdays = $this->countWorkdays($start, $end);
        $demandPoints = $outgoing->count();
        $leadPoints = $leadTimes->count();
        $minDemand = (int) config('inventory.min_demand_events');
        $minLead = (int) config('inventory.min_lead_time_samples');
        $minPeriod = (int) config('inventory.min_period_workdays', 20);
        $notes = [];

        $davg = $workdays > 0 ? $outgoing->sum('quantity') / $workdays : null;
        $dmax = $demandPoints > 0 ? $this->maxDemandRate($outgoing) : null;
        $lavg = $leadPoints > 0 ? $leadTimes->avg() : null;
        $lmax = $leadPoints > 0 ? $leadTimes->max() : null;
        $leadSource = $leadPoints > 0 ? InventoryParameter::LT_ACTUAL : null;

        // 1. Kecukupan data.
        $periodOk = $workdays >= $minPeriod;
        $notes[] = [$periodOk ? 'ok' : 'err', "Periode {$workdays} hari kerja (minimal {$minPeriod})."];
        $demandOk = $demandPoints >= $minDemand;
        $notes[] = [$demandOk ? 'ok' : 'err', "Data pemakaian: {$demandPoints} transaksi keluar (minimal {$minDemand})."];
        $leadOk = $leadPoints >= $minLead;
        if ($leadOk) {
            $notes[] = ['ok', "Data lead time aktual: {$leadPoints} penerimaan (minimal {$minLead})."];
        } elseif ($part->standard_lead_time) {
            $lavg = $lmax = (float) $part->standard_lead_time;
            $leadSource = InventoryParameter::LT_STANDARD;
            $notes[] = ['warn', "Data lead time aktual baru {$leadPoints} (minimal {$minLead}); dipakai lead time standar master {$part->standard_lead_time} hari kerja sehingga Lavg = Lmax. Perlu ditinjau."];
        } else {
            $notes[] = ['err', "Data lead time: {$leadPoints} penerimaan (minimal {$minLead}) dan lead time standar di master belum diisi."];
        }

        $enough = $periodOk && $demandOk && $lavg !== null && ($leadOk || $leadSource === InventoryParameter::LT_STANDARD);

        // 2. Konsistensi rumus dan satuan.
        $ss = $rop = null;
        if ($enough) {
            $notes[] = ['ok', 'Satuan konsisten: D (pcs/hari kerja) × L (hari kerja) = pcs; hari kerja dihitung dari kalender kerja yang sama.'];
            if ($dmax < $davg) {
                $notes[] = ['warn', 'Dmax lebih kecil dari Davg karena periode tidak mencakup bulan penuh; Dmax disamakan dengan Davg agar SS tidak negatif. Perlu ditinjau.'];
                $dmax = $davg;
            }
            $ss = ($dmax * $lmax) - ($davg * $lavg);
            $rop = ($davg * $lavg) + $ss;
            $notes[] = ['ok', 'Pemeriksaan hasil: SS ≥ 0 dan ROP ≥ SS.'];
        }

        $old = InventoryParameter::where('spare_part_id', $part->id)->first();
        $ssR = $ss !== null ? round($ss, 2) : null;
        $ropR = $rop !== null ? round($rop, 2) : null;
        $review = InventoryParameter::REVIEW_INCOMPLETE;
        $verifiedBy = $verifiedAt = null;
        if ($enough) {
            $unchanged = $old && $old->review_status === InventoryParameter::REVIEW_VERIFIED
                && abs((float) $old->safety_stock - $ssR) < 0.005
                && abs((float) $old->reorder_point - $ropR) < 0.005
                && $old->lead_time_source === $leadSource;
            $review = $unchanged ? InventoryParameter::REVIEW_VERIFIED : InventoryParameter::REVIEW_PENDING;
            if ($unchanged) {
                [$verifiedBy, $verifiedAt] = [$old->verified_by, $old->verified_at];
            }
        }

        return InventoryParameter::updateOrCreate(
            ['spare_part_id' => $part->id],
            [
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'average_daily_demand' => $davg !== null ? round($davg, 4) : null,
                'maximum_daily_demand' => $dmax !== null ? round($dmax, 4) : null,
                'average_lead_time' => $lavg !== null ? round($lavg, 2) : null,
                'maximum_lead_time' => $lmax !== null ? round($lmax, 2) : null,
                'demand_data_points' => $demandPoints,
                'lead_time_data_points' => $leadPoints,
                'safety_stock' => $ssR,
                'reorder_point' => $ropR,
                'calculation_status' => $enough ? InventoryParameter::STATUS_CALCULATED : InventoryParameter::STATUS_INSUFFICIENT,
                'review_status' => $review,
                'lead_time_source' => $leadSource,
                'validation_notes' => $notes,
                'verified_by' => $verifiedBy,
                'verified_at' => $verifiedAt,
                'calculated_at' => now(),
            ]
        );
    }

    public function countWorkdays(Carbon $start, Carbon $end): int
    {
        if ($end->lt($start)) {
            return 0;
        }

        $workdays = config('inventory.workdays');
        $count = 0;
        foreach (CarbonPeriod::create($start, $end) as $day) {
            if (in_array($day->dayOfWeekIso, $workdays, true)) {
                $count++;
            }
        }

        return $count;
    }

    /** Laju pemakaian per hari kerja tertinggi di antara periode agregasi. */
    private function maxDemandRate(Collection $outgoing): float
    {
        $bucket = config('inventory.demand_bucket');

        if ($bucket === 'day') {
            return (float) $outgoing
                ->groupBy(fn ($t) => $t->transaction_date->toDateString())
                ->map(fn ($g) => $g->sum('quantity'))
                ->max();
        }

        $max = 0.0;
        $groups = $outgoing->groupBy(fn ($t) => $this->bucketKey($t->transaction_date, $bucket));

        foreach ($groups as $key => $items) {
            // Pembagi = hari kerja PENUH pada bulan/minggu tersebut, sehingga
            // bulan berjalan yang baru beberapa hari tidak menghasilkan laju
            // pemakaian yang membengkak (bias periode parsial).
            [$bStart, $bEnd] = $this->bucketRange($key, $bucket);
            $days = $this->countWorkdays($bStart, $bEnd);
            if ($days > 0) {
                $max = max($max, $items->sum('quantity') / $days);
            }
        }

        return $max;
    }

    private function bucketKey(Carbon $date, string $bucket): string
    {
        return $bucket === 'week' ? $date->format('o-\WW') : $date->format('Y-m');
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function bucketRange(string $key, string $bucket): array
    {
        if ($bucket === 'week') {
            [$year, $week] = explode('-W', $key);
            $s = Carbon::now()->setISODate((int) $year, (int) $week)->startOfWeek(Carbon::MONDAY)->startOfDay();

            return [$s, $s->copy()->addDays(6)];
        }

        $s = Carbon::createFromFormat('Y-m-d', $key.'-01')->startOfDay();

        return [$s, $s->copy()->endOfMonth()->startOfDay()];
    }
}
