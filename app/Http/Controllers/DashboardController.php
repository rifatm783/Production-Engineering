<?php

namespace App\Http\Controllers;

use App\Models\IncomingTransaction;
use App\Models\OutgoingTransaction;
use App\Models\SparePart;
use App\Services\HistoryQuery;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $counts = SparePart::query()->active()
            ->leftJoin('inventory_parameters as ip', 'ip.spare_part_id', '=', 'spare_parts.id')
            ->selectRaw(SparePart::statusSql().' as stock_status, count(*) as total')
            ->groupBy('stock_status')
            ->pluck('total', 'stock_status');

        $stats = [
            'types' => SparePart::active()->count(),
            'total_stock' => (int) SparePart::active()->sum('current_stock'),
            'empty' => (int) ($counts['empty'] ?? 0),
            'reorder' => (int) ($counts['reorder'] ?? 0),
            'safe' => (int) ($counts['safe'] ?? 0),
            'insufficient' => (int) ($counts['insufficient'] ?? 0),
        ];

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
        ];

        $needOrder = SparePart::query()->withStockStatus()->active()
            ->whereStockStatus([SparePart::STOCK_EMPTY, SparePart::STOCK_REORDER])
            ->orderByRaw(SparePart::statusOrderSql())
            ->orderBy('spare_parts.current_stock')
            ->limit(8)->get();

        $recent = HistoryQuery::make([])
            ->whereIn('stock_movements.transaction_type', ['in', 'out'])
            ->limit(8)->get();

        return view('dashboard.index', compact('stats', 'chart', 'needOrder', 'recent'));
    }
}
