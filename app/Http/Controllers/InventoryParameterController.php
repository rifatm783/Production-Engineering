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
            ->when(in_array($filter, [InventoryParameter::REVIEW_PENDING, InventoryParameter::REVIEW_VERIFIED], true), fn ($q) => $q->where('ip.review_status', $filter))
            ->when($filter === InventoryParameter::REVIEW_INCOMPLETE, fn ($q) => $q->where(fn ($w) => $w->whereNull('ip.id')
                ->orWhere('ip.review_status', InventoryParameter::REVIEW_INCOMPLETE)))
            ->orderByRaw("CASE ip.review_status WHEN 'review' THEN 0 WHEN 'verified' THEN 1 ELSE 2 END")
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
                'review' => InventoryParameter::where('review_status', InventoryParameter::REVIEW_PENDING)->whereHas('sparePart', fn ($q) => $q->active())->count(),
                'verified' => InventoryParameter::where('review_status', InventoryParameter::REVIEW_VERIFIED)->whereHas('sparePart', fn ($q) => $q->active())->count(),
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
            "Perhitungan selesai: {$result['calculated']} spare part terhitung (Perlu Review/Terverifikasi), {$result['insufficient']} Belum Lengkap.");
    }

    /** Admin/Supervisor memverifikasi hasil SS/ROP satu spare part. */
    public function verify(Request $request, SparePart $sparePart): RedirectResponse
    {
        $param = $sparePart->inventoryParameter;
        abort_unless($param && $param->review_status === InventoryParameter::REVIEW_PENDING, 422,
            'Hanya hasil berstatus Perlu Review yang dapat diverifikasi.');

        $param->update(['review_status' => InventoryParameter::REVIEW_VERIFIED, 'verified_by' => $request->user()->id, 'verified_at' => now()]);
        ActivityLogger::log('parameter.verify', "Memverifikasi SS {$param->safety_stock} / ROP {$param->reorder_point} spare part {$sparePart->unique_code}.", $sparePart);

        return back()->with('success', "SS/ROP {$sparePart->unique_code} terverifikasi.");
    }

    /** Verifikasi sekaligus semua hasil Perlu Review yang memakai lead time aktual. */
    public function verifyAll(Request $request): RedirectResponse
    {
        $ids = InventoryParameter::where('review_status', InventoryParameter::REVIEW_PENDING)
            ->where('lead_time_source', InventoryParameter::LT_ACTUAL)->pluck('id');
        InventoryParameter::whereIn('id', $ids)->update([
            'review_status' => InventoryParameter::REVIEW_VERIFIED, 'verified_by' => $request->user()->id, 'verified_at' => now(),
        ]);
        ActivityLogger::log('parameter.verify', "Memverifikasi sekaligus {$ids->count()} hasil SS/ROP (lead time aktual).");

        return back()->with('success', "{$ids->count()} hasil SS/ROP dengan lead time aktual terverifikasi. Hasil yang memakai lead time standar tetap perlu ditinjau satu per satu.");
    }
}
