<?php

namespace App\Services;

use App\Models\IncomingTransaction;
use App\Models\OutgoingTransaction;
use App\Models\SparePart;
use App\Models\StockMovement;
use App\Support\Format;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Menyusun isi laporan langsung dari database. Dipakai untuk pratinjau
 * di layar maupun file Excel/PDF agar isinya selalu sama.
 */
class ReportBuilder
{
    public const TYPES = [
        'stock' => ['Stok saat ini', 'Saldo seluruh spare part aktif', false],
        'incoming' => ['Barang masuk', 'Per periode tanggal diterima', true],
        'outgoing' => ['Barang keluar', 'Per periode tanggal keluar', true],
        'empty' => ['Stok kosong', 'Spare part aktif dengan stok 0', false],
        'below_rop' => ['Di bawah ROP', 'Stok ≤ Reorder Point', false],
        'history' => ['Riwayat transaksi', 'Kartu stok seluruh pergerakan', true],
        'opname' => ['Stock opname', 'Hasil hitung fisik dan selisihnya', true],
    ];

    public static function title(string $type): string
    {
        return 'Laporan '.mb_strtolower(self::TYPES[$type][0]);
    }

    public static function usesPeriod(string $type): bool
    {
        return self::TYPES[$type][2];
    }

    /**
     * @return array{title:string, columns:array<int,array{0:string,1:string}>, query:Builder, map:\Closure}
     */
    public function build(string $type, array $f): array
    {
        $from = ! empty($f['from']) ? Carbon::parse($f['from'])->toDateString() : null;
        $to = ! empty($f['to']) ? Carbon::parse($f['to'])->toDateString() : null;
        $q = $f['q'] ?? null;

        return match ($type) {
            'stock', 'empty', 'below_rop' => $this->stock($type, $q, $f['die'] ?? null),
            'incoming' => $this->incoming($from, $to, $q),
            'outgoing' => $this->outgoing($from, $to, $q),
            'history' => $this->history($from, $to, $q),
            'opname' => $this->opname($from, $to, $q),
        };
    }

    private function stock(string $type, ?string $q, ?string $die): array
    {
        $query = SparePart::query()->withStockStatus()->active()->search($q)
            ->when($die, fn ($b) => $b->where('spare_parts.die_number', $die));

        if ($type === 'empty') {
            $query->where('spare_parts.current_stock', 0);
        } elseif ($type === 'below_rop') {
            $query->whereNotNull('ip.reorder_point')
                ->where('ip.calculation_status', 'calculated')
                ->whereColumn('spare_parts.current_stock', '<=', 'ip.reorder_point');
        }
        $query->orderBy('spare_parts.unique_code');

        return [
            'title' => self::title($type),
            'columns' => [
                ['Unique code', 'l'], ['Part code', 'l'], ['Nama spare part', 'l'], ['Die no.', 'l'], ['Customer', 'l'],
                ['Stok', 'r'], ['Satuan', 'l'], ['Safety stock', 'r'], ['ROP', 'r'], ['Status', 'l'],
            ],
            'query' => $query,
            'map' => fn ($p) => [
                $p->unique_code, $p->part_code, $p->part_name, $p->die_number ?? '—', $p->customer ?? '—',
                $p->current_stock, $p->unit, Format::num($p->safety_stock, 2), Format::num($p->reorder_point, 2),
                SparePart::STOCK_LABELS[$p->stock_status],
            ],
        ];
    }

    private function incoming(?string $from, ?string $to, ?string $q): array
    {
        $query = IncomingTransaction::query()->valid()->with(['sparePart', 'user'])
            ->when($from, fn ($b) => $b->whereDate('transaction_date', '>=', $from))
            ->when($to, fn ($b) => $b->whereDate('transaction_date', '<=', $to))
            ->when($q, fn ($b) => $b->whereHas('sparePart', fn ($s) => $s->search($q)))
            ->orderByDesc('transaction_date')->orderByDesc('id');

        return [
            'title' => self::title('incoming'),
            'columns' => [
                ['No. transaksi', 'l'], ['Tanggal', 'l'], ['Unique code', 'l'], ['Nama spare part', 'l'],
                ['Qty', 'r'], ['Lead time (hk)', 'r'], ['No. dokumen', 'l'], ['Keterangan', 'l'], ['Dicatat oleh', 'l'],
            ],
            'query' => $query,
            'map' => fn ($t) => [
                $t->transaction_code, Format::date($t->transaction_date), $t->sparePart->unique_code, $t->sparePart->part_name,
                $t->quantity, $t->lead_time_days ?? '—', $t->document_reference ?? '—', $t->notes ?? '—', $t->user->name,
            ],
        ];
    }

    private function outgoing(?string $from, ?string $to, ?string $q): array
    {
        $query = OutgoingTransaction::query()->valid()->with(['sparePart', 'user'])
            ->when($from, fn ($b) => $b->whereDate('transaction_date', '>=', $from))
            ->when($to, fn ($b) => $b->whereDate('transaction_date', '<=', $to))
            ->when($q, fn ($b) => $b->whereHas('sparePart', fn ($s) => $s->search($q)))
            ->orderByDesc('transaction_date')->orderByDesc('id');

        return [
            'title' => self::title('outgoing'),
            'columns' => [
                ['No. transaksi', 'l'], ['Tanggal', 'l'], ['Unique code', 'l'], ['Nama spare part', 'l'], ['Die no.', 'l'],
                ['Qty', 'r'], ['PIC', 'l'], ['Penggunaan', 'l'], ['Dicatat oleh', 'l'],
            ],
            'query' => $query,
            'map' => fn ($t) => [
                $t->transaction_code, Format::date($t->transaction_date), $t->sparePart->unique_code, $t->sparePart->part_name,
                $t->die_number ?? '—', $t->quantity, $t->pic_name ?? '—', $t->usage_description ?? '—', $t->user->name,
            ],
        ];
    }

    private function opname(?string $from, ?string $to, ?string $q): array
    {
        $query = \App\Models\StockAdjustment::query()->with(['sparePart', 'user'])
            ->when($from, fn ($b) => $b->whereDate('adjustment_date', '>=', $from))
            ->when($to, fn ($b) => $b->whereDate('adjustment_date', '<=', $to))
            ->when($q, fn ($b) => $b->whereHas('sparePart', fn ($s) => $s->search($q)))
            ->orderByDesc('adjustment_date')->orderByDesc('id');

        return [
            'title' => self::title('opname'),
            'columns' => [
                ['No. opname', 'l'], ['Tanggal', 'l'], ['Unique code', 'l'], ['Nama spare part', 'l'],
                ['Stok sistem', 'r'], ['Stok fisik', 'r'], ['Selisih', 'r'], ['Hasil', 'l'], ['Keterangan', 'l'], ['Petugas', 'l'],
            ],
            'query' => $query,
            'map' => fn ($a) => [
                $a->adjustment_code, Format::date($a->adjustment_date), $a->sparePart->unique_code, $a->sparePart->part_name,
                $a->system_stock, $a->physical_stock, ($a->difference > 0 ? '+' : '').$a->difference,
                $a->difference === 0 ? 'Sesuai' : 'Selisih', $a->notes ?? '—', $a->user->name,
            ],
        ];
    }

    private function history(?string $from, ?string $to, ?string $q): array
    {
        $query = HistoryQuery::make(['from' => $from, 'to' => $to, 'code' => $q]);

        return [
            'title' => self::title('history'),
            'columns' => [
                ['No. transaksi', 'l'], ['Tanggal', 'l'], ['Unique code', 'l'], ['Nama spare part', 'l'], ['Jenis', 'l'],
                ['Qty', 'r'], ['Stok sebelum', 'r'], ['Stok sesudah', 'r'], ['Pengguna', 'l'], ['Dicatat pada', 'l'],
            ],
            'query' => $query,
            'map' => fn ($m) => [
                $m->reference_code, Format::date($m->movement_date), $m->sparePart->unique_code, $m->sparePart->part_name,
                StockMovement::TYPE_LABELS[$m->transaction_type], ($m->isDecrease() ? -1 : 1) * $m->quantity, $m->stock_before, $m->stock_after,
                $m->user->name, Format::datetime($m->created_at),
            ],
        ];
    }
}
