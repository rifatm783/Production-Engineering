{{-- Tombol + dialog pembatalan transaksi (Admin/Supervisor). Variabel: $t, $route --}}
@if (! $t->isCancelled() && auth()->user()->isAdmin())
    <button class="btn btn-sm btn-outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#cancel-{{ $t->id }}">Batalkan</button>
    @push('modals')
    <div class="modal fade text-start" id="cancel-{{ $t->id }}" tabindex="-1" aria-labelledby="cancel-title-{{ $t->id }}" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" method="POST" action="{{ route($route, $t) }}">
                @csrf
                <div class="modal-header">
                    <h2 class="modal-title fs-6" id="cancel-title-{{ $t->id }}">Batalkan {{ $t->transaction_code }}</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body" style="white-space:normal">
                    <p class="mb-3" style="font-size:13px">{{ $t->sparePart->unique_code }} · {{ $t->quantity }} {{ $t->sparePart->unit }} · {{ \App\Support\Format::date($t->transaction_date) }}.
                        Stok akan dikembalikan dan transaksi ditandai <b>Dibatalkan</b> (tidak dihapus). Setelah itu, catat ulang transaksi yang benar.</p>
                    <label class="form-label" for="reason-{{ $t->id }}">Alasan pembatalan <span class="req">*</span></label>
                    <textarea class="form-control" id="reason-{{ $t->id }}" name="reason" rows="3" minlength="5" maxlength="500" required placeholder="Contoh: salah input kuantitas, seharusnya 2"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Kembali</button>
                    <button type="submit" class="btn btn-outline-danger">Batalkan transaksi</button>
                </div>
            </form>
        </div>
    </div>
    @endpush
@endif
