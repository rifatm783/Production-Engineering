<?php

namespace App\Services;

use App\Models\IncomingTransaction;
use App\Models\OutgoingTransaction;
use App\Models\SparePart;
use App\Models\StockMovement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya tempat yang boleh mengubah saldo stok (current_stock).
 *
 * Setiap perubahan berjalan di dalam database transaction dan baris
 * spare part dikunci (SELECT ... FOR UPDATE), sehingga dua pengguna yang
 * mencatat transaksi bersamaan tidak membuat saldo salah.
 */
class StockService
{
    public function createSparePart(array $data, ?string $initialDate = null): SparePart
    {
        return DB::transaction(function () use ($data, $initialDate) {
            $part = new SparePart($data);
            $part->current_stock = (int) $data['initial_stock'];
            $part->save();

            StockMovement::create([
                'spare_part_id' => $part->id,
                'transaction_type' => StockMovement::TYPE_INITIAL,
                'reference_id' => null,
                'movement_date' => $initialDate ?? now()->toDateString(),
                'quantity' => $part->initial_stock,
                'stock_before' => 0,
                'stock_after' => $part->initial_stock,
                'user_id' => Auth::id(),
            ]);

            ActivityLogger::log('spare_part.create', "Menambah spare part {$part->unique_code} ({$part->part_name}) dengan stok awal {$part->initial_stock}.", $part, ['after' => $part->only($part->getFillable())]);

            return $part;
        });
    }

    public function updateSparePart(SparePart $part, array $data): SparePart
    {
        return DB::transaction(function () use ($part, $data) {
            $part = SparePart::whereKey($part->id)->lockForUpdate()->firstOrFail();
            $before = $part->only($part->getFillable());

            $initialChanged = (int) $data['initial_stock'] !== $part->initial_stock;
            if ($initialChanged && $part->hasTransactions()) {
                throw ValidationException::withMessages([
                    'initial_stock' => 'Stok awal tidak dapat diubah karena spare part ini sudah memiliki transaksi.',
                ]);
            }

            $part->fill($data);
            if ($initialChanged) {
                $part->current_stock = $part->initial_stock;
                StockMovement::where('spare_part_id', $part->id)
                    ->where('transaction_type', StockMovement::TYPE_INITIAL)
                    ->update([
                        'quantity' => $part->initial_stock,
                        'stock_after' => $part->initial_stock,
                        'user_id' => Auth::id(),
                    ]);
            }
            $part->save();

            $changes = ActivityLogger::diff($before, $part->only($part->getFillable()));
            if ($changes) {
                ActivityLogger::log('spare_part.update', "Mengubah data spare part {$part->unique_code}.", $part, $changes);
            }

            return $part;
        });
    }

    public function recordIncoming(array $data): IncomingTransaction
    {
        return DB::transaction(function () use ($data) {
            $part = $this->lockActivePart((int) $data['spare_part_id']);
            $date = Carbon::parse($data['transaction_date']);
            $qty = (int) $data['quantity'];

            $trx = IncomingTransaction::create([
                'transaction_code' => $this->nextCode('BM', IncomingTransaction::class, $date),
                'spare_part_id' => $part->id,
                'transaction_date' => $date->toDateString(),
                'lead_time_days' => $data['lead_time_days'] ?? null,
                'quantity' => $qty,
                'document_reference' => $data['document_reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'user_id' => Auth::id(),
            ]);

            $movement = $this->move($part, StockMovement::TYPE_IN, $trx->id, $date, $qty, $part->current_stock + $qty);

            ActivityLogger::log('incoming.create', "Mencatat barang masuk {$trx->transaction_code}: {$part->unique_code} +{$qty} (stok {$movement->stock_before} → {$movement->stock_after}).", $trx);

            return $trx;
        }, 3);
    }

    public function recordOutgoing(array $data): OutgoingTransaction
    {
        return DB::transaction(function () use ($data) {
            $part = $this->lockActivePart((int) $data['spare_part_id']);
            $date = Carbon::parse($data['transaction_date']);
            $qty = (int) $data['quantity'];

            if ($qty > $part->current_stock) {
                throw ValidationException::withMessages([
                    'quantity' => "Jumlah keluar melebihi stok tersedia ({$part->current_stock} {$part->unit}).",
                ]);
            }

            $trx = OutgoingTransaction::create([
                'transaction_code' => $this->nextCode('BK', OutgoingTransaction::class, $date),
                'spare_part_id' => $part->id,
                'transaction_date' => $date->toDateString(),
                'quantity' => $qty,
                'die_number' => $data['die_number'] ?? $part->die_number,
                'pic_name' => $data['pic_name'] ?? null,
                'document_reference' => $data['document_reference'] ?? null,
                'usage_description' => $data['usage_description'] ?? null,
                'user_id' => Auth::id(),
            ]);

            $movement = $this->move($part, StockMovement::TYPE_OUT, $trx->id, $date, $qty, $part->current_stock - $qty);

            ActivityLogger::log('outgoing.create', "Mencatat barang keluar {$trx->transaction_code}: {$part->unique_code} -{$qty} (stok {$movement->stock_before} → {$movement->stock_after}).", $trx);

            return $trx;
        }, 3);
    }

    private function lockActivePart(int $id): SparePart
    {
        $part = SparePart::whereKey($id)->lockForUpdate()->first();

        if (! $part) {
            throw ValidationException::withMessages(['spare_part_id' => 'Spare part tidak terdaftar.']);
        }
        if (! $part->isActive()) {
            throw ValidationException::withMessages(['spare_part_id' => 'Spare part ini berstatus nonaktif sehingga tidak dapat ditransaksikan.']);
        }

        return $part;
    }

    private function move(SparePart $part, string $type, int $referenceId, Carbon $date, int $qty, int $after): StockMovement
    {
        $before = $part->current_stock;
        $part->current_stock = $after;
        $part->save();

        return StockMovement::create([
            'spare_part_id' => $part->id,
            'transaction_type' => $type,
            'reference_id' => $referenceId,
            'movement_date' => $date->toDateString(),
            'quantity' => $qty,
            'stock_before' => $before,
            'stock_after' => $after,
            'user_id' => Auth::id(),
        ]);
    }

    /** Nomor transaksi berurutan per tanggal: BM-20261112-0001. */
    private function nextCode(string $prefix, string $model, Carbon $date): string
    {
        $base = $prefix.'-'.$date->format('Ymd').'-';

        $last = $model::query()
            ->where('transaction_code', 'like', $base.'%')
            ->lockForUpdate()
            ->orderByDesc('transaction_code')
            ->value('transaction_code');

        $next = $last ? ((int) substr($last, -4)) + 1 : 1;

        return $base.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
