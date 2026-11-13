<?php

namespace App\Http\Controllers;

use App\Models\StockAlert;
use App\Services\AlertService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Tindak lanjut alert: Acknowledged (sudah diketahui) dan Resolved (selesai). */
class StockAlertController extends Controller
{
    public function __construct(private AlertService $alerts) {}

    public function acknowledge(Request $request, StockAlert $alert): RedirectResponse
    {
        abort_unless($alert->isOpen() && ! $alert->acknowledged_at, 422, 'Alert ini sudah di-acknowledge atau sudah selesai.');
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $this->alerts->acknowledge($alert, $data['note'] ?? null);

        return back()->with('success', "Alert {$alert->sparePart->unique_code} ditandai Acknowledged.");
    }

    public function resolve(Request $request, StockAlert $alert): RedirectResponse
    {
        abort_unless($alert->isOpen(), 422, 'Alert ini sudah selesai.');
        $data = $request->validate(['note' => ['required', 'string', 'min:5', 'max:500']], [
            'note.required' => 'Tuliskan tindak lanjut sebelum menandai Resolved.',
        ], ['note' => 'catatan tindak lanjut']);
        $this->alerts->resolve($alert, $data['note']);

        return back()->with('success', "Alert {$alert->sparePart->unique_code} ditandai Resolved.");
    }
}
