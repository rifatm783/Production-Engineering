<?php

namespace App\Http\Controllers;

use App\Models\IncomingTransaction;
use App\Models\OutgoingTransaction;
use App\Models\SparePart;
use App\Models\StockMovement;
use App\Services\ActivityLogger;
use App\Services\HistoryQuery;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SparePartController extends Controller
{
    public function __construct(private StockService $stock) {}

    public function index(Request $request): View
    {
        $filters = $request->only('q', 'die', 'customer', 'status', 'crit');
        $status = $filters['status'] ?? SparePart::STATUS_ACTIVE;

        $parts = SparePart::query()
            ->search($filters['q'] ?? null)
            ->when($filters['die'] ?? null, fn ($q, $v) => $q->where('die_number', $v))
            ->when($filters['customer'] ?? null, fn ($q, $v) => $q->where('customer', $v))
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->tap(fn ($q) => SparePart::applyCriticalityFilter($q, $filters['crit'] ?? null))
            ->orderBy('unique_code')
            ->paginate(15)
            ->withQueryString();

        return view('spare-parts.index', [
            'parts' => $parts,
            'filters' => $filters + ['status' => $status],
            'dies' => SparePart::whereNotNull('die_number')->distinct()->orderBy('die_number')->pluck('die_number'),
            'customers' => SparePart::whereNotNull('customer')->distinct()->orderBy('customer')->pluck('customer'),
        ]);
    }

    public function create(): View
    {
        return view('spare-parts.form', ['part' => new SparePart(['unit' => 'pcs', 'status' => SparePart::STATUS_ACTIVE, 'initial_stock' => 0]), 'locked' => false, 'suppliers' => $this->suppliers()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $part = $this->stock->createSparePart($this->validated($request));

        return redirect()->route('spare-parts.index')->with('success', "Spare part {$part->unique_code} berhasil ditambahkan.");
    }

    /** Halaman rincian satu spare part: stok, SS/ROP, grafik, dan kartu stok terakhir. */
    public function show(SparePart $sparePart): View
    {
        $part = SparePart::query()->withStockStatus()->whereKey($sparePart->id)->firstOrFail();

        $start = Carbon::now()->startOfMonth()->subMonths(11);
        $months = collect(range(0, 11))->map(fn ($i) => $start->copy()->addMonths($i));
        $sum = fn ($model) => $model::valid()->where('spare_part_id', $part->id)
            ->whereDate('transaction_date', '>=', $start->toDateString())
            ->get(['transaction_date', 'quantity'])
            ->groupBy(fn ($t) => $t->transaction_date->format('Y-m'))
            ->map->sum('quantity');
        $in = $sum(IncomingTransaction::class);
        $out = $sum(OutgoingTransaction::class);

        return view('spare-parts.show', [
            'part' => $part,
            'param' => $sparePart->inventoryParameter,
            'assessment' => $sparePart->latestAssessment,
            'procurement' => $sparePart->procurements()->latest('id')->first(),
            'chart' => [
                'labels' => $months->map(fn ($m) => $m->locale('id')->translatedFormat('M y'))->values(),
                'incoming' => $months->map(fn ($m) => (int) ($in[$m->format('Y-m')] ?? 0))->values(),
                'outgoing' => $months->map(fn ($m) => (int) ($out[$m->format('Y-m')] ?? 0))->values(),
            ],
            'totals' => [
                'in' => (int) IncomingTransaction::valid()->where('spare_part_id', $part->id)->sum('quantity'),
                'out' => (int) OutgoingTransaction::valid()->where('spare_part_id', $part->id)->sum('quantity'),
                'out_events' => OutgoingTransaction::valid()->where('spare_part_id', $part->id)->count(),
                'last_in' => IncomingTransaction::valid()->where('spare_part_id', $part->id)->max('transaction_date'),
                'last_out' => OutgoingTransaction::valid()->where('spare_part_id', $part->id)->max('transaction_date'),
                'lead_times' => IncomingTransaction::valid()->where('spare_part_id', $part->id)->whereNotNull('lead_time_days')->count(),
            ],
            'movements' => HistoryQuery::make([])->where('stock_movements.spare_part_id', $part->id)->limit(15)->get(),
            'movementCount' => StockMovement::where('spare_part_id', $part->id)->count(),
        ]);
    }

    public function edit(SparePart $sparePart): View
    {
        return view('spare-parts.form', ['part' => $sparePart, 'locked' => $sparePart->hasTransactions(), 'suppliers' => $this->suppliers()]);
    }

    public function update(Request $request, SparePart $sparePart): RedirectResponse
    {
        $this->stock->updateSparePart($sparePart, $this->validated($request, $sparePart));

        return redirect()->route('spare-parts.index')->with('success', "Data spare part {$sparePart->unique_code} berhasil diperbarui.");
    }

    public function toggleStatus(SparePart $sparePart): RedirectResponse
    {
        $old = $sparePart->status;
        $sparePart->status = $sparePart->isActive() ? SparePart::STATUS_INACTIVE : SparePart::STATUS_ACTIVE;
        $sparePart->save();

        $label = $sparePart->isActive() ? 'diaktifkan kembali' : 'dinonaktifkan';
        ActivityLogger::log('spare_part.status', "Spare part {$sparePart->unique_code} {$label}.", $sparePart, [
            'before' => ['status' => $old], 'after' => ['status' => $sparePart->status],
        ]);

        return back()->with('success', "Spare part {$sparePart->unique_code} {$label}.");
    }

    public function destroy(SparePart $sparePart): RedirectResponse
    {
        if ($sparePart->hasTransactions()) {
            return back()->with('error', "Spare part {$sparePart->unique_code} sudah memiliki transaksi sehingga tidak dapat dihapus. Gunakan Nonaktifkan.");
        }

        DB::transaction(function () use ($sparePart) {
            $snapshot = $sparePart->only($sparePart->getFillable());
            StockMovement::where('spare_part_id', $sparePart->id)->delete();
            $sparePart->inventoryParameter()->delete();
            $sparePart->delete();
            ActivityLogger::log('spare_part.delete', "Menghapus spare part {$snapshot['unique_code']} (belum memiliki transaksi).", null, ['before' => $snapshot]);
        });

        return redirect()->route('spare-parts.index')->with('success', 'Spare part berhasil dihapus.');
    }

    private function suppliers()
    {
        return SparePart::whereNotNull('supplier')->distinct()->orderBy('supplier')->pluck('supplier');
    }

    private function validated(Request $request, ?SparePart $part = null): array
    {
        $request->merge([
            'unique_code' => trim((string) $request->input('unique_code')),
            'part_code' => trim((string) $request->input('part_code')),
        ]);

        return $request->validate([
            'unique_code' => ['required', 'string', 'max:50', Rule::unique('spare_parts', 'unique_code')->ignore($part?->id)],
            'part_code' => ['required', 'string', 'max:100'],
            'part_name' => ['required', 'string', 'max:150'],
            'die_number' => ['nullable', 'string', 'max:50'],
            'customer' => ['nullable', 'string', 'max:50'],
            'unit' => ['required', 'string', 'max:20'],
            'initial_stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'status' => ['required', Rule::in([SparePart::STATUS_ACTIVE, SparePart::STATUS_INACTIVE])],
            'unit_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'criticality' => ['nullable', Rule::in(array_keys(SparePart::CRITICALITY_LABELS))],
            'supplier' => ['nullable', 'string', 'max:100'],
            'standard_lead_time' => ['nullable', 'integer', 'min:1', 'max:365'],
        ], [
            'unique_code.unique' => 'Unique code :input sudah dipakai oleh spare part lain.',
        ]);
    }
}
