<?php

namespace App\Http\Controllers;

use App\Models\SparePart;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filter = $request->input('status');
        $statuses = in_array($filter, SparePart::ALERT_STATUSES, true)
            ? [$filter]
            : SparePart::ALERT_STATUSES;

        $q = $request->input('q');
        $base = fn () => SparePart::query()->withStockStatus()->active()
            ->tap(fn ($b) => SparePart::applyCriticalityFilter($b, $request->input('crit')));

        return view('notifications.index', [
            'parts' => $base()->search($q)->whereStockStatus($statuses)
                ->orderByRaw(SparePart::statusOrderSql())
                ->orderByRaw(SparePart::criticalityOrderSql())
                ->orderBy('spare_parts.current_stock')
                ->orderBy('spare_parts.unique_code')
                ->paginate(20)->withQueryString(),
            'counts' => [
                'empty' => $base()->whereStockStatus(SparePart::STOCK_EMPTY)->count(),
                'low' => $base()->whereStockStatus(SparePart::STOCK_LOW)->count(),
                'reorder' => $base()->whereStockStatus(SparePart::STOCK_REORDER)->count(),
            ],
            'filter' => $filter,
            'lowThreshold' => \App\Models\Setting::lowStockThreshold(),
        ]);
    }
}
