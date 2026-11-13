<?php

namespace App\Http\Controllers;

use App\Models\InventoryParameter;
use App\Models\SparePart;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MonitoringController extends Controller
{
    public function __invoke(Request $request): View
    {
        $status = $request->input('status');
        $statuses = array_keys(SparePart::STOCK_LABELS);

        $base = fn () => SparePart::query()->withStockStatus()->active()
            ->search($request->input('q'))
            ->when($request->input('die'), fn ($q, $v) => $q->where('spare_parts.die_number', $v))
            ->tap(fn ($q) => SparePart::applyCriticalityFilter($q, $request->input('crit')))
            ->addSelect('ip.average_lead_time')
            ->when($request->input('review'), function ($q, $v) {
                if ($v === InventoryParameter::REVIEW_INCOMPLETE) {
                    $q->where(fn ($w) => $w->whereNull('ip.review_status')->orWhere('ip.review_status', $v));
                } elseif (isset(InventoryParameter::REVIEW_LABELS[$v])) {
                    $q->where('ip.review_status', $v);
                }
            });

        $counts = [];
        foreach ($statuses as $s) {
            $counts[$s] = $base()->whereStockStatus($s)->count();
        }
        $counts['all'] = array_sum($counts);

        $query = $base()->when(in_array($status, $statuses, true), fn ($q) => $q->whereStockStatus($status));
        if ($request->input('sort') === 'code') {
            $query->orderBy('spare_parts.unique_code');
        } elseif ($request->input('sort') === 'crit') {
            $query->orderByRaw(SparePart::criticalityOrderSql())->orderByRaw(SparePart::statusOrderSql())->orderBy('spare_parts.unique_code');
        } else {
            $query->orderByRaw(SparePart::statusOrderSql())->orderByRaw(SparePart::criticalityOrderSql())
                ->orderBy('spare_parts.current_stock')->orderBy('spare_parts.unique_code');
        }

        return view('monitoring.index', [
            'parts' => $query->paginate(15)->withQueryString(),
            'counts' => $counts,
            'status' => $status,
            'dies' => SparePart::active()->whereNotNull('die_number')->distinct()->orderBy('die_number')->pluck('die_number'),
            'lastCalculated' => InventoryParameter::max('calculated_at'),
        ]);
    }
}
