<?php

namespace App\Http\Controllers;

use App\Models\DieMaster;
use App\Models\IncomingTransaction;
use App\Models\OutgoingTransaction;
use App\Models\Procurement;
use App\Models\SparePart;
use App\Models\StockAlert;
use App\Services\AlertService;
use App\Services\HistoryQuery;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(AlertService $alerts): View
    {
        $alerts->sync();

        $counts = SparePart::query()->active()
            ->leftJoin('inventory_parameters as ip', 'ip.spare_part_id', '=', 'spare_parts.id')
            ->selectRaw(SparePart::statusSql().' as stock_status, count(*) as total')
            ->groupBy('stock_status')
            ->pluck('total', 'stock_status');

        $stats = [
            'types' => SparePart::active()->count(),
            'total_stock' => (int) SparePart::active()->sum('current_stock'),
        ];
        foreach (array_keys(SparePart::STOCK_LABELS) as $s) {
            $stats[$s] = (int) ($counts[$s] ?? 0);
        }

        // Stock Out dipisah: pernah tersedia vs belum pernah memiliki stok.
        $emptyBase = fn () => SparePart::query()->withStockStatus()->active()->whereStockStatus(SparePart::STOCK_EMPTY);
        $stats['empty_ever'] = $emptyBase()->everStocked()->count();
        $stats['empty_never'] = $emptyBase()->everStocked(false)->count();

        $critA = SparePart::query()->withStockStatus()->active()->where('spare_parts.criticality', SparePart::CRIT_A);
        $stats['crit_a'] = (clone $critA)->count();
        $stats['crit_a_alert'] = (clone $critA)->whereStockStatus(SparePart::ALERT_STATUSES)->count();
        $stats['crit_none'] = SparePart::active()->whereNull('criticality')->count();

        $openProc = Procurement::whereIn('status', Procurement::OPEN_STATUSES)->whereHas('sparePart', fn ($q) => $q->active());
        $stats['proc_open'] = (clone $openProc)->count();
        $stats['proc_by_status'] = (clone $openProc)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        $prioritySql = SparePart::prioritySql('stock_alerts.level');
        $stats['alerts_p1'] = StockAlert::open()->join('spare_parts', 'spare_parts.id', '=', 'stock_alerts.spare_part_id')
            ->whereRaw("({$prioritySql}) = 1")->count();

        $value = SparePart::active()->whereNotNull('unit_price')
            ->selectRaw('SUM(current_stock * unit_price) as total, COUNT(*) as priced')->first();
        $stats['value'] = (float) ($value->total ?? 0);
        $stats['priced'] = (int) ($value->priced ?? 0);

        // Grafik 6 bulan terakhir (dikelompokkan di PHP agar tidak bergantung fungsi tanggal MySQL).
        $start = Carbon::now()->startOfMonth()->subMonths(5);
        $months = collect(range(0, 5))->map(fn ($i) => $start->copy()->addMonths($i));
        $sumByMonth = fn ($model) => $model::valid()->whereDate('transaction_date', '>=', $start->toDateString())
            ->get(['transaction_date', 'quantity'])
            ->groupBy(fn ($t) => $t->transaction_date->format('Y-m'))
            ->map->sum('quantity');
        $in = $sumByMonth(IncomingTransaction::class);
        $out = $sumByMonth(OutgoingTransaction::class);

        $chart = [
            'labels' => $months->map(fn ($m) => $m->locale('id')->translatedFormat('M Y'))->values(),
            'incoming' => $months->map(fn ($m) => (int) ($in[$m->format('Y-m')] ?? 0))->values(),
            'outgoing' => $months->map(fn ($m) => (int) ($out[$m->format('Y-m')] ?? 0))->values(),
            'distribution' => [
                'labels' => array_values(array_map(fn ($k) => SparePart::STOCK_LABELS[$k], ['safe', 'reorder', 'critical', 'empty', 'insufficient'])),
                'values' => [$stats['safe'], $stats['reorder'], $stats['critical'], $stats['empty'], $stats['insufficient']],
            ],
        ];

        $lastOut = OutgoingTransaction::query()->valid()
            ->selectRaw('spare_part_id, MAX(transaction_date) as last_out')->groupBy('spare_part_id');
        $withLastOut = fn () => SparePart::query()->withStockStatus()->active()
            ->leftJoinSub($lastOut, 'lo', 'lo.spare_part_id', '=', 'spare_parts.id')
            ->addSelect('lo.last_out');

        // Stock Out yang pernah tersedia: urut Criticality lalu yang paling baru dipakai.
        $emptyEver = $withLastOut()->whereStockStatus(SparePart::STOCK_EMPTY)->everStocked()
            ->orderByRaw(SparePart::criticalityOrderSql())
            ->orderByRaw('lo.last_out IS NULL')->orderByDesc('lo.last_out')->orderBy('spare_parts.unique_code')
            ->limit(8)->get();
        $emptyNever = $withLastOut()->whereStockStatus(SparePart::STOCK_EMPTY)->everStocked(false)
            ->orderByRaw(SparePart::criticalityOrderSql())->orderBy('spare_parts.unique_code')
            ->limit(8)->get();

        // Critical & Warning: urut prioritas.
        $atRisk = $withLastOut()->whereStockStatus([SparePart::STOCK_CRITICAL, SparePart::STOCK_REORDER])
            ->selectRaw(SparePart::prioritySql().' as priority')
            ->orderBy('priority')->orderByRaw(SparePart::statusOrderSql())->orderBy('spare_parts.current_stock')
            ->limit(8)->get();

        $recent = HistoryQuery::make([])
            ->whereIn('stock_movements.transaction_type', ['in', 'out'])
            ->limit(8)->get();

        $usage = OutgoingTransaction::query()->valid()
            ->whereDate('transaction_date', '>=', now()->subMonths(3)->toDateString())
            ->selectRaw('spare_part_id, SUM(quantity) as total_out, COUNT(*) as events')
            ->groupBy('spare_part_id');
        $topUsage = SparePart::query()->withStockStatus()
            ->joinSub($usage, 'o', 'o.spare_part_id', '=', 'spare_parts.id')
            ->addSelect('o.total_out', 'o.events')
            ->orderByDesc('o.total_out')->orderByDesc('o.events')
            ->limit(5)->get();

        // Die yang waktunya / lewat batas preventive, beserta status spare part-nya.
        $dieAlerts = DieMaster::needingAttention();
        $dieCount = DieMaster::active()->count();

        return view('dashboard.index', compact('stats', 'chart', 'emptyEver', 'emptyNever', 'atRisk', 'recent', 'topUsage', 'dieAlerts', 'dieCount'));
    }
}
