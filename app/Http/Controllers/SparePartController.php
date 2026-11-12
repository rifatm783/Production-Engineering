<?php

namespace App\Http\Controllers;

use App\Models\SparePart;
use App\Models\StockMovement;
use App\Services\ActivityLogger;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SparePartController extends Controller
{
    public function __construct(private StockService $stock) {}

    public function index(Request $request): View
    {
        $filters = $request->only('q', 'die', 'customer', 'status');
        $status = $filters['status'] ?? SparePart::STATUS_ACTIVE;

        $parts = SparePart::query()
            ->search($filters['q'] ?? null)
            ->when($filters['die'] ?? null, fn ($q, $v) => $q->where('die_number', $v))
            ->when($filters['customer'] ?? null, fn ($q, $v) => $q->where('customer', $v))
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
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
        return view('spare-parts.form', ['part' => new SparePart(['unit' => 'pcs', 'status' => SparePart::STATUS_ACTIVE, 'initial_stock' => 0]), 'locked' => false]);
    }

    public function store(Request $request): RedirectResponse
    {
        $part = $this->stock->createSparePart($this->validated($request));

        return redirect()->route('spare-parts.index')->with('success', "Spare part {$part->unique_code} berhasil ditambahkan.");
    }

    public function edit(SparePart $sparePart): View
    {
        return view('spare-parts.form', ['part' => $sparePart, 'locked' => $sparePart->hasTransactions()]);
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
        ], [
            'unique_code.unique' => 'Unique code :input sudah dipakai oleh spare part lain.',
        ]);
    }
}
