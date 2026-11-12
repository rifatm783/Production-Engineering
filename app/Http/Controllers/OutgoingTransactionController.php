<?php

namespace App\Http\Controllers;

use App\Models\OutgoingTransaction;
use App\Models\SparePart;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OutgoingTransactionController extends Controller
{
    public function __construct(private StockService $stock) {}

    public function index(Request $request): View
    {
        $transactions = OutgoingTransaction::with(['sparePart', 'user', 'canceller'])
            ->when($request->input('q'), fn ($q, $v) => $q->where(fn ($w) => $w
                ->whereHas('sparePart', fn ($s) => $s->search($v))
                ->orWhere('transaction_code', 'like', "%{$v}%")))
            ->latest('transaction_date')->latest('id')
            ->paginate(10)->withQueryString();

        return view('outgoing.index', [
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
            'die_number' => ['nullable', 'string', 'max:50'],
            'pic_name' => ['nullable', 'string', 'max:100'],
            'document_reference' => ['nullable', 'string', 'max:100'],
            'usage_description' => ['nullable', 'string', 'max:1000'],
        ], [
            'quantity.min' => 'Kuantitas harus lebih dari nol.',
        ]);

        $trx = $this->stock->recordOutgoing($data);
        $trx->load('sparePart');

        return redirect()->route('outgoing.index')->with('success',
            "Barang keluar {$trx->transaction_code} tersimpan. Stok {$trx->sparePart->unique_code} sekarang {$trx->sparePart->current_stock} {$trx->sparePart->unit}.");
    }
}
