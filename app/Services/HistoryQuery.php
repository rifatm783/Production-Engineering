<?php

namespace App\Services;

use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Builder;

/** Query kartu stok (stock_movements) lengkap dengan nomor transaksinya. */
class HistoryQuery
{
    public static function make(array $f): Builder
    {
        $codeSql = "CASE stock_movements.transaction_type
            WHEN 'in' THEN it.transaction_code
            WHEN 'out' THEN ot.transaction_code
            ELSE 'STOK-AWAL' END";

        return StockMovement::query()
            ->with(['sparePart', 'user'])
            ->leftJoin('incoming_transactions as it', function ($j) {
                $j->on('it.id', '=', 'stock_movements.reference_id')->where('stock_movements.transaction_type', '=', 'in');
            })
            ->leftJoin('outgoing_transactions as ot', function ($j) {
                $j->on('ot.id', '=', 'stock_movements.reference_id')->where('stock_movements.transaction_type', '=', 'out');
            })
            ->select('stock_movements.*')
            ->selectRaw($codeSql.' as reference_code')
            ->when($f['from'] ?? null, fn ($b, $v) => $b->whereDate('stock_movements.movement_date', '>=', $v))
            ->when($f['to'] ?? null, fn ($b, $v) => $b->whereDate('stock_movements.movement_date', '<=', $v))
            ->when($f['type'] ?? null, fn ($b, $v) => $b->where('stock_movements.transaction_type', $v))
            ->when($f['code'] ?? null, fn ($b, $v) => $b->whereHas('sparePart', fn ($s) => $s->search($v)))
            ->orderByDesc('stock_movements.movement_date')
            ->orderByDesc('stock_movements.id');
    }
}
