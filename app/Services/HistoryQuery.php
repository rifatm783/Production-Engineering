<?php

namespace App\Services;

use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Builder;

/** Query kartu stok (stock_movements) lengkap dengan nomor transaksinya. */
class HistoryQuery
{
    public static function make(array $f): Builder
    {
        $codeSql = "CASE
            WHEN stock_movements.transaction_type IN ('in', 'cancel_in') THEN it.transaction_code
            WHEN stock_movements.transaction_type IN ('out', 'cancel_out') THEN ot.transaction_code
            WHEN stock_movements.transaction_type = 'adjustment' THEN sa.adjustment_code
            ELSE 'STOK-AWAL' END";

        return StockMovement::query()
            ->with(['sparePart', 'user'])
            ->leftJoin('incoming_transactions as it', function ($j) {
                $j->on('it.id', '=', 'stock_movements.reference_id')->whereIn('stock_movements.transaction_type', ['in', 'cancel_in']);
            })
            ->leftJoin('outgoing_transactions as ot', function ($j) {
                $j->on('ot.id', '=', 'stock_movements.reference_id')->whereIn('stock_movements.transaction_type', ['out', 'cancel_out']);
            })
            ->leftJoin('stock_adjustments as sa', function ($j) {
                $j->on('sa.id', '=', 'stock_movements.reference_id')->where('stock_movements.transaction_type', '=', 'adjustment');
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
