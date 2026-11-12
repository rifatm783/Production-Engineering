<?php

namespace App\Http\Controllers;

use App\Models\InventoryParameter;
use App\Models\SparePart;
use App\Services\ActivityLogger;
use App\Services\InventoryCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class InventoryParameterController extends Controller
{
    public function index(Request $request): View
    {
        $filter = $request->input('status');

        $parts = SparePart::query()->active()->search($request->input('q'))
            ->with('inventoryParameter')
            ->leftJoin('inventory_parameters as ip', 'ip.spare_part_id', '=', 'spare_parts.id')
            ->select('spare_parts.*')
            ->when($filter === 'calculated', fn ($q) => $q->where('ip.calculation_status', InventoryParameter::STATUS_CALCULATED))
            ->when($filter === 'insufficient', fn ($q) => $q->where(fn ($w) => $w->whereNull('ip.id')
                ->orWhere('ip.calculation_status', InventoryParameter::STATUS_INSUFFICIENT)))
            ->orderByRaw("CASE WHEN ip.calculation_status = 'calculated' THEN 0 ELSE 1 END")
            ->orderBy('spare_parts.unique_code')
            ->paginate(15)->withQueryString();

        $selected = $request->filled('part')
            ? SparePart::with('inventoryParameter')->find($request->integer('part'))
            : null;

        $latest = InventoryParameter::latest('calculated_at')->first();

        return view('parameters.index', [
            'parts' => $parts,
            'selected' => $selected,
            'filter' => $filter,
            'summary' => [
                'calculated' => InventoryParameter::where('calculation_status', InventoryParameter::STATUS_CALCULATED)
                    ->whereHas('sparePart', fn ($q) => $q->active())->count(),
                'total' => SparePart::active()->count(),
            ],
            'latest' => $latest,
            'defaultFrom' => $latest?->period_start ?? now()->subMonths(config('inventory.default_period_months'))->addDay(),
            'defaultTo' => $latest?->period_end ?? now(),
            'config' => config('inventory'),
        ]);
    }

    public function calculate(Request $request, InventoryCalculator $calculator): RedirectResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from', 'before_or_equal:today'],
        ]);

        $from = Carbon::parse($data['from']);
        $to = Carbon::parse($data['to']);
        $result = $calculator->calculateAll($from, $to);

        ActivityLogger::log('parameter.calculate', sprintf(
            'Menghitung ulang SS & ROP periode %s s.d. %s: %d terhitung, %d data belum mencukupi.',
            $from->toDateString(), $to->toDateString(), $result['calculated'], $result['insufficient']
        ), null, $result + ['from' => $from->toDateString(), 'to' => $to->toDateString()]);

        return redirect()->route('parameters.index')->with('success',
            "Perhitungan selesai: {$result['calculated']} spare part terhitung, {$result['insufficient']} data belum mencukupi.");
    }
}
