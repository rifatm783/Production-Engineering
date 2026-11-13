<?php

namespace App\Services;

use App\Models\SparePart;
use App\Models\StockAlert;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Menyelaraskan alert dengan status stok terkini.
 *
 * - Part berstatus Stock Out / Critical / Warning mendapat satu alert terbuka.
 * - Bila tingkatnya berubah (mis. Warning → Stock Out), alert lama ditutup
 *   otomatis dan alert baru dibuka dengan tingkat yang baru.
 * - Bila stok kembali Aman / tidak dapat dinilai, alert ditutup otomatis.
 * - Alert yang sudah di-Resolve manual tidak dibuka lagi selama tingkatnya
 *   sama; baru dibuka bila tingkatnya berubah.
 */
class AlertService
{
    /** @param  array<int>|null  $partIds  null = semua spare part */
    public function sync(?array $partIds = null): void
    {
        $current = SparePart::query()->withStockStatus()->active()
            ->when($partIds !== null, fn ($q) => $q->whereIn('spare_parts.id', $partIds))
            ->get(['spare_parts.id'])
            ->mapWithKeys(fn ($p) => [$p->id => $p->stock_status]);

        // Part nonaktif/terhapus: alertnya ikut ditutup.
        $latest = StockAlert::query()
            ->whereIn('id', StockAlert::selectRaw('MAX(id)')->groupBy('spare_part_id')
                ->when($partIds !== null, fn ($q) => $q->whereIn('spare_part_id', $partIds)))
            ->get()->keyBy('spare_part_id');

        $now = now();
        DB::transaction(function () use ($current, $latest, $now, $partIds) {
            foreach ($current as $partId => $status) {
                $alert = $latest[$partId] ?? null;
                $isAlert = in_array($status, SparePart::ALERT_STATUSES, true);

                if ($alert && $alert->isOpen() && (! $isAlert || $alert->level !== $status)) {
                    $alert->update([
                        'resolved_at' => $now, 'resolution' => StockAlert::RES_AUTO,
                        'resolution_note' => $isAlert
                            ? 'Status berubah menjadi '.SparePart::STOCK_LABELS[$status].'.'
                            : 'Stok kembali '.mb_strtolower(SparePart::STOCK_LABELS[$status]).'.',
                    ]);
                }

                if (! $isAlert) {
                    continue;
                }
                $sameLevelStillHandled = $alert && $alert->level === $status
                    && ($alert->isOpen() || $alert->resolution === StockAlert::RES_MANUAL);
                if (! $sameLevelStillHandled) {
                    StockAlert::create(['spare_part_id' => $partId, 'level' => $status, 'opened_at' => $now]);
                }
            }

            // Alert terbuka milik part yang tidak lagi aktif.
            StockAlert::open()
                ->when($partIds !== null, fn ($q) => $q->whereIn('spare_part_id', $partIds))
                ->whereNotIn('spare_part_id', $current->keys()->all() ?: [0])
                ->update(['resolved_at' => $now, 'resolution' => StockAlert::RES_AUTO, 'resolution_note' => 'Spare part dinonaktifkan.']);
        });
    }

    public function acknowledge(StockAlert $alert, ?string $note): void
    {
        $alert->update(['acknowledged_at' => now(), 'acknowledged_by' => Auth::id(), 'acknowledge_note' => $note]);
        ActivityLogger::log('alert.acknowledge', "Acknowledged alert {$this->label($alert)}.".($note ? " Catatan: {$note}" : ''), $alert->sparePart);
    }

    public function resolve(StockAlert $alert, string $note): void
    {
        $alert->update([
            'acknowledged_at' => $alert->acknowledged_at ?? now(),
            'acknowledged_by' => $alert->acknowledged_by ?? Auth::id(),
            'resolved_at' => now(), 'resolved_by' => Auth::id(),
            'resolution' => StockAlert::RES_MANUAL, 'resolution_note' => $note,
        ]);
        ActivityLogger::log('alert.resolve', "Resolved alert {$this->label($alert)}: {$note}", $alert->sparePart);
    }

    private function label(StockAlert $alert): string
    {
        return SparePart::STOCK_LABELS[$alert->level].' '.$alert->sparePart->unique_code;
    }
}
