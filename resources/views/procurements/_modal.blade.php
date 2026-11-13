{{-- Dialog pengadaan untuk satu spare part. Variabel: $part (SparePart atau baris dengan spare_part_id), $proc (Procurement|null), $suggest (int|null) --}}
@php $mid = 'proc-'.$part->id.'-'.($proc?->id ?? 'new'); @endphp
<button class="btn btn-sm {{ $proc && $proc->isOpen() ? 'btn-outline-primary' : 'btn-primary' }}" type="button" data-bs-toggle="modal" data-bs-target="#{{ $mid }}">{{ $proc && $proc->isOpen() ? 'Update pengadaan' : 'Buat PR' }}</button>
@push('modals')
<div class="modal fade text-start" id="{{ $mid }}" tabindex="-1" aria-labelledby="{{ $mid }}-t" aria-hidden="true">
    <div class="modal-dialog">
        @if ($proc && $proc->isOpen())
            <form class="modal-content" method="POST" action="{{ route('procurements.update', $proc) }}" novalidate>
                @csrf @method('PUT')
                <div class="modal-header">
                    <h2 class="modal-title fs-6" id="{{ $mid }}-t">Pengadaan {{ $part->unique_code }} · status {{ $proc->statusLabel() }}</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body row g-3" style="white-space:normal">
                    <div class="col-12">
                        <label class="form-label" for="{{ $mid }}-st">Status baru</label>
                        <select class="form-select" id="{{ $mid }}-st" name="status">
                            @foreach (['pr' => 'PR', 'po' => 'PO', 'delivery' => 'Delivery (dalam pengiriman)', 'cancelled' => 'Dibatalkan'] as $k => $l)
                                <option value="{{ $k }}" @selected($proc->status === $k)>{{ $l }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6"><label class="form-label" for="{{ $mid }}-prn">No. PR</label><input class="form-control mono" id="{{ $mid }}-prn" name="pr_number" maxlength="50" value="{{ $proc->pr_number }}"></div>
                    <div class="col-6"><label class="form-label" for="{{ $mid }}-prd">Tanggal PR</label><input class="form-control" id="{{ $mid }}-prd" name="pr_date" type="date" max="{{ now()->toDateString() }}" value="{{ $proc->pr_date?->toDateString() }}"></div>
                    <div class="col-6"><label class="form-label" for="{{ $mid }}-pon">No. PO</label><input class="form-control mono" id="{{ $mid }}-pon" name="po_number" maxlength="50" value="{{ $proc->po_number }}"></div>
                    <div class="col-6"><label class="form-label" for="{{ $mid }}-pod">Tanggal PO</label><input class="form-control" id="{{ $mid }}-pod" name="po_date" type="date" max="{{ now()->toDateString() }}" value="{{ $proc->po_date?->toDateString() }}"></div>
                    <div class="col-6"><label class="form-label" for="{{ $mid }}-dd">Tanggal kirim / ETA</label><input class="form-control" id="{{ $mid }}-dd" name="delivery_date" type="date" value="{{ $proc->delivery_date?->toDateString() }}"></div>
                    <div class="col-6"><label class="form-label" for="{{ $mid }}-q">Kuantitas</label><input class="form-control text-end" id="{{ $mid }}-q" name="quantity" type="number" min="1" value="{{ $proc->quantity }}"></div>
                    <div class="col-12"><label class="form-label" for="{{ $mid }}-n">Catatan</label><input class="form-control" id="{{ $mid }}-n" name="notes" maxlength="500" value="{{ $proc->notes }}"></div>
                    <div class="col-12 note">Barang sudah datang? Pilih <a href="{{ route('incoming.index', ['procurement' => $proc->id]) }}"><b>Terima barang</b></a> untuk mencatat barang masuk; status otomatis menjadi <b>Received</b> dan lead time aktual tercatat.</div>
                </div>
                <div class="modal-footer">
                    <a class="btn btn-outline-success me-auto" href="{{ route('incoming.index', ['procurement' => $proc->id]) }}">Terima barang</a>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Kembali</button>
                    <button type="submit" class="btn btn-primary">Simpan status</button>
                </div>
            </form>
        @else
            <form class="modal-content" method="POST" action="{{ route('procurements.store') }}" novalidate>
                @csrf
                <input type="hidden" name="spare_part_id" value="{{ $part->spare_part_id ?? $part->id }}">
                <div class="modal-header">
                    <h2 class="modal-title fs-6" id="{{ $mid }}-t">Buat PR · {{ $part->unique_code }}</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body row g-3" style="white-space:normal">
                    <div class="col-6"><label class="form-label" for="{{ $mid }}-prn">No. PR</label><input class="form-control mono" id="{{ $mid }}-prn" name="pr_number" maxlength="50" placeholder="Opsional"></div>
                    <div class="col-6"><label class="form-label" for="{{ $mid }}-prd">Tanggal PR <span class="req">*</span></label><input class="form-control" id="{{ $mid }}-prd" name="pr_date" type="date" max="{{ now()->toDateString() }}" value="{{ now()->toDateString() }}" required></div>
                    <div class="col-6"><label class="form-label" for="{{ $mid }}-q">Kuantitas <span class="req">*</span></label><input class="form-control text-end" id="{{ $mid }}-q" name="quantity" type="number" min="1" value="{{ $suggest ?? '' }}" required>
                        @if ($suggest)<div class="form-text">Saran: ROP − stok, dibulatkan ke atas.</div>@endif</div>
                    <div class="col-6"><label class="form-label" for="{{ $mid }}-s">Supplier</label><input class="form-control" id="{{ $mid }}-s" name="supplier" maxlength="100" value="{{ $part->supplier }}"></div>
                    <div class="col-12"><label class="form-label" for="{{ $mid }}-n">Catatan</label><input class="form-control" id="{{ $mid }}-n" name="notes" maxlength="500"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Kembali</button>
                    <button type="submit" class="btn btn-primary">Simpan PR</button>
                </div>
            </form>
        @endif
    </div>
</div>
@endpush
