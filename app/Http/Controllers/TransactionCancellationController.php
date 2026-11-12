<?php

namespace App\Http\Controllers;

use App\Models\IncomingTransaction;
use App\Models\OutgoingTransaction;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Pembatalan transaksi salah input (khusus Admin/Supervisor). */
class TransactionCancellationController extends Controller
{
    public function __construct(private StockService $stock) {}

    public function incoming(Request $request, IncomingTransaction $incoming): RedirectResponse
    {
        $this->stock->cancelIncoming($incoming, $this->reason($request));

        return back()->with('success', "Barang masuk {$incoming->transaction_code} dibatalkan dan stok sudah dikembalikan.");
    }

    public function outgoing(Request $request, OutgoingTransaction $outgoing): RedirectResponse
    {
        $this->stock->cancelOutgoing($outgoing, $this->reason($request));

        return back()->with('success', "Barang keluar {$outgoing->transaction_code} dibatalkan dan stok sudah dikembalikan.");
    }

    private function reason(Request $request): string
    {
        return $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], [
            'reason.required' => 'Alasan pembatalan wajib diisi.',
            'reason.min' => 'Alasan pembatalan minimal 5 karakter.',
        ])['reason'];
    }
}
