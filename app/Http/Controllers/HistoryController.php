<?php

namespace App\Http\Controllers;

use App\Services\HistoryQuery;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HistoryController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'code' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:initial,in,out,cancel_in,cancel_out,adjustment'],
        ]);

        return view('history.index', [
            'movements' => HistoryQuery::make($filters)->paginate(20)->withQueryString(),
            'filters' => $filters,
        ]);
    }
}
