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
        'empty' => ['Stock Out', 'Spare part aktif dengan stok 0', false],
        'critical' => ['Critical', 'Stok ≤ Safety Stock (belum 0)', false],
        'below_rop' => ['Warning & Critical', 'Stok ≤ Reorder Point', false],
        'procurement' => ['Pengadaan PR/PO', 'Status PR, PO, Delivery, Received', true],
        'history' => ['Riwayat transaksi', 'Kartu stok seluruh pergerakan', true],
        'opname' => ['Stock opname', 'Hasil hitung fisik dan selisihnya', true],
        'top_usage' => ['Pemakaian terbanyak', 'Peringkat jumlah keluar per periode', true],
        'dead_stock' => ['Barang tidak bergerak', 'Ada stok, tidak keluar selama periode', true],
    ];

    /** Laporan analisis memakai periode bawaan 6 bulan terakhir. */
    public const LONG_PERIOD = ['top_usage', 'dead_stock'];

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
            'procurement' => $this->procurement($from, $to, $q),
            'stock', 'empty', 'critical', 'below_rop' => $this->stock($type, $q, $f['die'] ?? null),
            'incoming' => $this->incoming($from, $to, $q),
            'outgoing' => $this->outgoing($from, $to, $q),
            'history' => $this->history($from, $to, $q),
            'opname' => $this->opname($from, $to, $q),
            'top_usage' => $this->topUsage($from, $to, $q),
            'dead_stock' => $this->deadStock($from, $to, $q),
        };
    }

    private function stock(string $type, ?string $q, ?string $die): array
    {
        $query = SparePart::query()->withStockStatus()->active()->search($q)
            ->when($die, fn ($b) => $b->where('spare_parts.die_number', $die));
        if ($type !== 'stock') {
            $query->orderByRaw(SparePart::criticalityOrderSql());
        }

        if ($type === 'empty') {
            $query->where('spare_parts.current_stock', 0);
        } elseif ($type === 'critical') {
            $query->whereStockStatus(SparePart::STOCK_CRITICAL);
        } elseif ($type === 'below_rop') {
            $query->whereNotNull('ip.reorder_point')
                ->where('ip.calculation_status', 'calculated')
                ->whereColumn('spare_parts.current_stock', '<=', 'ip.reorder_point');
        }
        $query->orderBy('spare_parts.unique_code');

        return [
            'title' => self::title($type),
            'columns' => [
                ['Unique code', 'l'], ['Part code', 'l'], ['Nama spare part', 'l'], ['Die no.', 'l'], ['Customer', 'l'], ['Crit.', 'l'],
                ['Stok', 'r'], ['Satuan', 'l'], ['Safety stock', 'r'], ['ROP', 'r'], ['Harga satuan', 'r'], ['Nilai stok', 'r'], ['Status', 'l'],
            ],
            'query' => $query,
            'map' => fn ($p) => [
                $p->unique_code, $p->part_code, $p->part_name, $p->die_number ?? '—', $p->customer ?? '—', $p->criticalityLabel() ?? '—',
                $p->current_stock, $p->unit, Format::num($p->safety_stock, 2), Format::num($p->reorder_point, 2),
                Format::rupiah($p->unit_price), $p->unit_price !== null ? Format::rupiah($p->current_stock * (float) $p->unit_price) : '—',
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

    private function topUsage(?string $from, ?string $to, ?string $q): array
    {
        $agg = OutgoingTransaction::query()->valid()
            ->when($from, fn ($b) => $b->whereDate('transaction_date', '>=', $from))
            ->when($to, fn ($b) => $b->whereDate('transaction_date', '<=', $to))
            ->selectRaw('spare_part_id, SUM(quantity) as total_out, COUNT(*) as events, MAX(transaction_date) as last_out')
            ->groupBy('spare_part_id');

        $query = SparePart::query()
            ->joinSub($agg, 'o', 'o.spare_part_id', '=', 'spare_parts.id')
            ->select('spare_parts.*', 'o.total_out', 'o.events', 'o.last_out')
            ->search($q)
            ->orderByDesc('o.total_out')->orderByDesc('o.events')->orderBy('spare_parts.unique_code');

        return [
            'title' => self::title('top_usage'),
            'columns' => [
                ['Unique code', 'l'], ['Part code', 'l'], ['Nama spare part', 'l'], ['Die no.', 'l'],
                ['Jumlah keluar', 'r'], ['Frekuensi keluar', 'r'], ['Keluar terakhir', 'l'], ['Stok saat ini', 'r'], ['Satuan', 'l'],
            ],
            'query' => $query,
            'map' => fn ($p) => [
                $p->unique_code, $p->part_code, $p->part_name, $p->die_number ?? '—',
                (int) $p->total_out, (int) $p->events.' kali', Format::date($p->last_out), $p->current_stock, $p->unit,
            ],
        ];
    }

    private function deadStock(?string $from, ?string $to, ?string $q): array
    {
        $lastOut = OutgoingTransaction::query()->valid()
            ->selectRaw('spare_part_id, MAX(transaction_date) as last_out')->groupBy('spare_part_id');

        $query = SparePart::query()->active()->search($q)
            ->where('spare_parts.current_stock', '>', 0)
            ->whereNotExists(function ($sub) use ($from, $to) {
                $sub->selectRaw('1')->from('outgoing_transactions as ot')
                    ->whereColumn('ot.spare_part_id', 'spare_parts.id')
                    ->whereNull('ot.cancelled_at')
                    ->when($from, fn ($b) => $b->whereDate('ot.transaction_date', '>=', $from))
                    ->when($to, fn ($b) => $b->whereDate('ot.transaction_date', '<=', $to));
            })
            ->leftJoinSub($lastOut, 'lo', 'lo.spare_part_id', '=', 'spare_parts.id')
            ->select('spare_parts.*', 'lo.last_out')
            ->orderByDesc('spare_parts.current_stock')->orderBy('spare_parts.unique_code');

        return [
            'title' => self::title('dead_stock'),
            'columns' => [
                ['Unique code', 'l'], ['Part code', 'l'], ['Nama spare part', 'l'], ['Die no.', 'l'], ['Customer', 'l'],
                ['Stok saat ini', 'r'], ['Satuan', 'l'], ['Keluar terakhir', 'l'],
            ],
            'query' => $query,
            'map' => fn ($p) => [
                $p->unique_code, $p->part_code, $p->part_name, $p->die_number ?? '—', $p->customer ?? '—',
                $p->current_stock, $p->unit, $p->last_out ? Format::date($p->last_out) : 'Belum pernah keluar',
            ],
        ];
    }

    private function procurement(?string $from, ?string $to, ?string $q): array
    {
        $query = \App\Models\Procurement::query()->with(['sparePart', 'user', 'incomingTransaction'])
            ->when($from, fn ($b) => $b->whereDate('created_at', '>=', $from))
            ->when($to, fn ($b) => $b->whereDate('created_at', '<=', $to))
            ->when($q, fn ($b) => $b->whereHas('sparePart', fn ($s) => $s->search($q)))
            ->orderByDesc('id');
        $svc = app(ProcurementService::class);

        return [
            'title' => self::title('procurement'),
            'columns' => [
                ['Unique code', 'l'], ['Nama spare part', 'l'], ['Crit.', 'l'], ['Status', 'l'], ['No. PR', 'l'], ['Tgl PR', 'l'],
                ['No. PO', 'l'], ['Tgl PO', 'l'], ['ETA', 'l'], ['Diterima', 'l'], ['Lead time (hk)', 'r'], ['Qty', 'r'], ['Supplier', 'l'],
            ],
            'query' => $query,
            'map' => fn ($p) => [
                $p->sparePart->unique_code, $p->sparePart->part_name, $p->sparePart->criticality ?? '—', $p->statusLabel(),
                $p->pr_number ?? '—', Format::date($p->pr_date), $p->po_number ?? '—', Format::date($p->po_date),
                Format::date($p->delivery_date), Format::date($p->received_date),
                $p->received_date ? ($svc->leadTime($p, $p->received_date) ?? '—') : '—', $p->quantity ?? '—', $p->supplier ?? '—',
            ],
        ];
    }
}
