<?php

namespace App\Services;

use App\Models\IncomingTransaction;
use App\Models\Procurement;
use Illuminate\Support\Carbon;

class ProcurementService
{
    public function __construct(private InventoryCalculator $calculator) {}

    /**
     * Lead time aktual (hari kerja) dari tanggal PR (atau PO) sampai barang
     * diterima: hari kerja setelah tanggal PR s.d. tanggal terima.
     */
    public function leadTime(Procurement $p, Carbon $received): ?int
    {
        $start = $p->leadTimeStart();
        if (! $start || $received->lt($start)) {
            return null;
        }

        return max(1, $this->calculator->countWorkdays($start->copy()->addDay(), $received->copy()));
    }

    public function markReceived(Procurement $p, IncomingTransaction $trx): void
    {
        $p->update([
            'status' => Procurement::ST_RECEIVED,
            'received_date' => $trx->transaction_date,
            'incoming_transaction_id' => $trx->id,
        ]);
        ActivityLogger::log('procurement.received', "Pengadaan {$this->ref($p)} {$p->sparePart->unique_code} diterima lewat {$trx->transaction_code}.", $p->sparePart);
    }

    public function ref(Procurement $p): string
    {
        return $p->po_number ? 'PO '.$p->po_number : ($p->pr_number ? 'PR '.$p->pr_number : '#'.$p->id);
    }
}
