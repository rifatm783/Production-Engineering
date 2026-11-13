<?php

namespace App\Http\Controllers;

use App\Models\Procurement;
use App\Models\SparePart;
use App\Services\ActivityLogger;
use App\Services\ProcurementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Status pengadaan: Belum Request → PR → PO → Delivery → Received. */
class ProcurementController extends Controller
{
    public function __construct(private ProcurementService $service) {}

    public function index(Request $request): View
    {
        $status = $request->input('status', 'open');
        $list = Procurement::with(['sparePart', 'user', 'incomingTransaction'])
            ->when($status === 'open', fn ($q) => $q->whereIn('status', Procurement::OPEN_STATUSES))
            ->when(isset(Procurement::STATUS_LABELS[$status]), fn ($q) => $q->where('status', $status))
            ->when($request->input('q'), fn ($q, $v) => $q->where(fn ($w) => $w
                ->whereHas('sparePart', fn ($s) => $s->search($v))
                ->orWhere('pr_number', 'like', "%{$v}%")->orWhere('po_number', 'like', "%{$v}%")))
            ->latest('id')->paginate(15)->withQueryString();

        $counts = Procurement::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('procurements.index', [
            'list' => $list,
            'status' => $status,
            'counts' => $counts,
            'openCount' => collect(Procurement::OPEN_STATUSES)->sum(fn ($s) => $counts[$s] ?? 0),
            'parts' => SparePart::query()->withStockStatus()->active()->orderBy('unique_code')->get(),
        ]);
    }

    /** Membuat PR baru (status PR). */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'spare_part_id' => ['required', 'integer', Rule::exists('spare_parts', 'id')],
            'pr_number' => ['nullable', 'string', 'max:50'],
            'pr_date' => ['required', 'date', 'before_or_equal:today'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'supplier' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], ['pr_number' => 'nomor PR', 'pr_date' => 'tanggal PR', 'quantity' => 'kuantitas']);

        $part = SparePart::findOrFail($data['spare_part_id']);
        if ($part->procurements()->whereIn('status', Procurement::OPEN_STATUSES)->exists()) {
            return back()->with('error', "Spare part {$part->unique_code} masih memiliki pengadaan yang berjalan. Perbarui pengadaan tersebut.");
        }

        $p = Procurement::create($data + ['status' => Procurement::ST_PR, 'supplier' => $data['supplier'] ?? $part->supplier, 'user_id' => $request->user()->id]);
        ActivityLogger::log('procurement.create', "Membuat {$this->service->ref($p)} untuk {$part->unique_code} sebanyak {$p->quantity} {$part->unit}.", $part);

        return back()->with('success', "PR untuk {$part->unique_code} tercatat. Status pengadaan: PR.");
    }

    /** Memperbarui tahap pengadaan: PR → PO → Delivery, atau Dibatalkan. */
    public function update(Request $request, Procurement $procurement): RedirectResponse
    {
        abort_unless($procurement->isOpen(), 422, 'Pengadaan yang sudah diterima atau dibatalkan tidak dapat diubah.');

        $data = $request->validate([
            'status' => ['required', Rule::in([Procurement::ST_PR, Procurement::ST_PO, Procurement::ST_DELIVERY, Procurement::ST_CANCELLED])],
            'pr_number' => ['nullable', 'string', 'max:50'],
            'pr_date' => ['nullable', 'date', 'before_or_equal:today'],
            'po_number' => ['nullable', 'required_if:status,po,delivery', 'string', 'max:50'],
            'po_date' => ['nullable', 'required_if:status,po,delivery', 'date', 'before_or_equal:today'],
            'delivery_date' => ['nullable', 'required_if:status,delivery', 'date'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'supplier' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'po_number.required_if' => 'Nomor PO wajib diisi untuk status PO/Delivery.',
            'po_date.required_if' => 'Tanggal PO wajib diisi untuk status PO/Delivery.',
            'delivery_date.required_if' => 'Tanggal pengiriman/ETA wajib diisi untuk status Delivery.',
        ], ['pr_date' => 'tanggal PR', 'po_date' => 'tanggal PO', 'delivery_date' => 'tanggal pengiriman']);

        $prDate = $data['pr_date'] ?? $procurement->pr_date?->toDateString();
        if ($prDate && ! empty($data['po_date']) && $data['po_date'] < $prDate) {
            return back()->withErrors(['po_date' => 'Tanggal PO tidak boleh sebelum tanggal PR.'])->withInput();
        }

        $old = $procurement->statusLabel();
        $procurement->update(array_filter($data, fn ($v) => $v !== null) + ['status' => $data['status']]);
        ActivityLogger::log('procurement.update', "Pengadaan {$this->service->ref($procurement)} {$procurement->sparePart->unique_code}: {$old} → {$procurement->statusLabel()}.", $procurement->sparePart);

        return back()->with('success', "Status pengadaan {$procurement->sparePart->unique_code} menjadi {$procurement->statusLabel()}.");
    }
}
