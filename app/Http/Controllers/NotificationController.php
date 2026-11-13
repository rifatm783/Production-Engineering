<?php

namespace App\Http\Controllers;

use App\Models\Procurement;
use App\Models\SparePart;
use App\Models\StockAlert;
use App\Services\AlertService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Notifikasi Reorder: daftar alert stok (Stock Out / Critical / Warning)
 * diurutkan menurut prioritas (status stok × Criticality), lengkap dengan
 * status pengadaan dan tindak lanjut Acknowledged / Resolved.
 */
class NotificationController extends Controller
{
    public function __invoke(Request $request, AlertService $alerts): View
    {
        $alerts->sync();

        $state = $request->input('state', 'open');
        $level = $request->input('status');
        $priority = $request->integer('priority') ?: null;

        $base = fn () => StockAlert::query()
            ->join('spare_parts', 'spare_parts.id', '=', 'stock_alerts.spare_part_id')
            ->leftJoin('inventory_parameters as ip', 'ip.spare_part_id', '=', 'spare_parts.id')
            ->when($request->input('q'), fn ($q, $v) => $q->where(fn ($w) => $w
                ->where('spare_parts.unique_code', 'like', "%{$v}%")
                ->orWhere('spare_parts.part_code', 'like', "%{$v}%")
                ->orWhere('spare_parts.part_name', 'like', "%{$v}%")))
            ->tap(fn ($q) => SparePart::applyCriticalityFilter($q, $request->input('crit')));

        $prioritySql = SparePart::prioritySql('stock_alerts.level');
        $openBase = fn () => $base()->whereNull('stock_alerts.resolved_at');

        $query = match ($state) {
            'new' => $openBase()->whereNull('stock_alerts.acknowledged_at'),
            'acknowledged' => $openBase()->whereNotNull('stock_alerts.acknowledged_at'),
            'resolved' => $base()->whereNotNull('stock_alerts.resolved_at'),
            default => $openBase(),
        };
        $query->when(in_array($level, SparePart::ALERT_STATUSES, true), fn ($q) => $q->where('stock_alerts.level', $level))
            ->when($priority, fn ($q) => $q->whereRaw("({$prioritySql}) = ?", [$priority]))
            ->select('stock_alerts.*', 'spare_parts.unique_code', 'spare_parts.part_code', 'spare_parts.part_name', 'spare_parts.unit',
                'spare_parts.current_stock', 'spare_parts.criticality', 'spare_parts.supplier', 'spare_parts.standard_lead_time',
                'ip.safety_stock', 'ip.reorder_point', 'ip.review_status')
            ->selectRaw("{$prioritySql} as priority");

        if ($state === 'resolved') {
            $query->orderByDesc('stock_alerts.resolved_at');
        } else {
            $query->orderBy('priority')
                ->orderByRaw("CASE stock_alerts.level WHEN 'empty' THEN 1 WHEN 'critical' THEN 2 ELSE 3 END")
                ->orderByRaw(SparePart::criticalityOrderSql())
                ->orderBy('spare_parts.current_stock')->orderBy('spare_parts.unique_code');
        }

        $rows = $query->with(['sparePart', 'acknowledger', 'resolver'])->paginate(20)->withQueryString();
        $procurements = Procurement::whereIn('spare_part_id', $rows->pluck('spare_part_id'))
            ->latest('id')->get()->unique('spare_part_id')->keyBy('spare_part_id');

        $counts = $openBase()->selectRaw('stock_alerts.level, count(*) as n')->groupBy('stock_alerts.level')->pluck('n', 'level');
        // Dihitung di PHP agar aman untuk mode ONLY_FULL_GROUP_BY MySQL.
        $prioCounts = $openBase()->selectRaw("({$prioritySql}) as p")->pluck('p')->countBy();

        return view('notifications.index', [
            'rows' => $rows,
            'procurements' => $procurements,
            'state' => $state,
            'level' => $level,
            'counts' => [
                'empty' => (int) ($counts['empty'] ?? 0),
                'critical' => (int) ($counts['critical'] ?? 0),
                'reorder' => (int) ($counts['reorder'] ?? 0),
                'new' => $openBase()->whereNull('stock_alerts.acknowledged_at')->count(),
                'acknowledged' => $openBase()->whereNotNull('stock_alerts.acknowledged_at')->count(),
            ],
            'prioCounts' => $prioCounts,
        ]);
    }
}
