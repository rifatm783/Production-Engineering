<?php

namespace App\Http\Controllers;

use App\Models\IncomingTransaction;
use App\Models\OutgoingTransaction;
use App\Models\Setting;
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
            'low' => (int) ($counts['low'] ?? 0),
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

        // Fokus utama: stok kosong, diurutkan dari yang paling baru dipakai
        // (part yang aktif dipakai lalu habis paling mendesak), lalu kode.
        $lastOut = OutgoingTransaction::query()->valid()
            ->selectRaw('spare_part_id, MAX(transaction_date) as last_out')->groupBy('spare_part_id');
        $withLastOut = fn () => SparePart::query()->withStockStatus()->active()
            ->leftJoinSub($lastOut, 'lo', 'lo.spare_part_id', '=', 'spare_parts.id')
            ->addSelect('lo.last_out');
        $emptyParts = $withLastOut()->whereStockStatus(SparePart::STOCK_EMPTY)
            ->orderByRaw(SparePart::criticalityOrderSql())
            ->orderByRaw('lo.last_out IS NULL')->orderByDesc('lo.last_out')->orderBy('spare_parts.unique_code')
            ->limit(10)->get();
        $lowParts = $withLastOut()->whereStockStatus(SparePart::STOCK_LOW)
            ->orderByRaw(SparePart::criticalityOrderSql())
            ->orderBy('spare_parts.current_stock')->orderByRaw('lo.last_out IS NULL')->orderByDesc('lo.last_out')
            ->orderBy('spare_parts.unique_code')
            ->limit(10)->get();
        $lowThreshold = Setting::lowStockThreshold();
        $critical = [
            'empty' => SparePart::query()->withStockStatus()->active()->whereStockStatus(SparePart::STOCK_EMPTY)->where('spare_parts.criticality', SparePart::CRIT_HIGH)->count(),
            'low' => SparePart::query()->withStockStatus()->active()->whereStockStatus(SparePart::STOCK_LOW)->where('spare_parts.criticality', SparePart::CRIT_HIGH)->count(),
        ];
        $value = SparePart::active()->whereNotNull('unit_price')
            ->selectRaw('SUM(current_stock * unit_price) as total, COUNT(*) as priced')->first();
        $stats['value'] = (float) ($value->total ?? 0);
        $stats['priced'] = (int) ($value->priced ?? 0);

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

        return view('dashboard.index', compact('stats', 'chart', 'emptyParts', 'lowParts', 'lowThreshold', 'critical', 'recent', 'topUsage'));
    }
}
