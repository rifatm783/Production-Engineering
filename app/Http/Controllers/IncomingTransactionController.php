<?php

namespace App\Http\Controllers;

use App\Models\IncomingTransaction;
use App\Models\Procurement;
use App\Services\ProcurementService;
use App\Models\SparePart;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class IncomingTransactionController extends Controller
{
    public function __construct(private StockService $stock) {}

    public function index(Request $request): View
    {
        $transactions = IncomingTransaction::with(['sparePart', 'user', 'canceller'])
            ->when($request->input('q'), fn ($q, $v) => $q->where(fn ($w) => $w
                ->whereHas('sparePart', fn ($s) => $s->search($v))
                ->orWhere('transaction_code', 'like', "%{$v}%")))
            ->latest('transaction_date')->latest('id')
            ->paginate(10)->withQueryString();

        // Penerimaan dari pengadaan (Received): isian diisi otomatis.
        $procurement = $request->filled('procurement')
            ? Procurement::with('sparePart')->whereKey($request->integer('procurement'))->whereIn('status', Procurement::OPEN_STATUSES)->first()
            : null;

        return view('incoming.index', [
            'procurement' => $procurement,
            'procurementLeadTime' => $procurement ? app(ProcurementService::class)->leadTime($procurement, now()->startOfDay()) : null,
            'transactions' => $transactions,
            'parts' => SparePart::query()->withStockStatus()->active()->orderBy('unique_code')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'spare_part_id' => ['required', 'integer', Rule::exists('spare_parts', 'id')],
            'transaction_date' => ['required', 'date', 'before_or_equal:today'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'lead_time_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'document_reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'procurement_id' => ['nullable', 'integer'],
        ], [
            'quantity.min' => 'Kuantitas harus lebih dari nol.',
        ]);

        $procurement = null;
        if (! empty($data['procurement_id'])) {
            $procurement = Procurement::whereKey($data['procurement_id'])->whereIn('status', Procurement::OPEN_STATUSES)->first();
            if (! $procurement || $procurement->spare_part_id !== (int) $data['spare_part_id']) {
                return back()->withInput()->with('error', 'Pengadaan yang dipilih tidak ditemukan, sudah diterima, atau berbeda spare part.');
            }
        }
        unset($data['procurement_id']);

        $trx = DB::transaction(function () use ($data, $procurement) {
            $trx = $this->stock->recordIncoming($data);
            if ($procurement) {
                app(ProcurementService::class)->markReceived($procurement, $trx);
            }

            return $trx;
        });
        $trx->load('sparePart');

        return redirect()->route('incoming.index')->with('success',
            "Barang masuk {$trx->transaction_code} tersimpan".($procurement ? ' dan pengadaan ditandai Received' : '').". Stok {$trx->sparePart->unique_code} sekarang {$trx->sparePart->current_stock} {$trx->sparePart->unit}.");
    }
}
