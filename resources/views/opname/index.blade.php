@extends('layouts.app')
@section('title', 'Stock Opname')
@use('App\Support\Format')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb">Inventori</div>
        <h1>Stock Opname</h1>
        <p class="page-sub">Bandingkan stok sistem dengan hasil hitung fisik. Selisih dicatat sebagai <b>penyesuaian</b> di kartu stok, tidak dihitung sebagai pemakaian, sehingga tidak memengaruhi perhitungan SS/ROP.</p>
    </div>
    <a class="btn btn-outline-secondary" href="{{ route('reports.index', ['type' => 'opname', 'from' => now()->startOfYear()->toDateString(), 'to' => now()->toDateString()]) }}">Laporan opname</a>
</div>

<div class="row g-3 mb-3 row-cols-1 row-cols-md-3">
    <div class="col"><div class="card kpi"><div class="kpi-label">Catatan opname</div><div class="kpi-value">{{ Format::num($summary['total']) }}</div><div class="kpi-note">jumlah part × kali dihitung</div></div></div>
    <div class="col"><div class="card kpi kpi-green"><div class="kpi-label">Sesuai dengan sistem</div><div class="kpi-value">{{ Format::num($summary['match']) }}</div><div class="kpi-note">stok fisik = stok sistem</div></div></div>
    <div class="col"><div class="card kpi"><div class="kpi-label">Akurasi catatan persediaan</div><div class="kpi-value">{{ $summary['accuracy'] !== null ? Format::num($summary['accuracy'], 1).' %' : '—' }}</div><div class="kpi-note">sesuai ÷ dihitung × 100%</div></div></div>
</div>

<div class="row g-3 mb-3 align-items-start">
    <div class="col-xl-6">
        <form class="card h-100" method="POST" action="{{ route('opname.store') }}" novalidate>
            @csrf
            <div class="card-header"><h2>Opname satu part</h2></div>
            <div class="card-body d-flex flex-column gap-3">
                <div>@include('partials.part-select')</div>
                <div class="row g-3">
                    <div class="col-sm-6">
                        <label class="form-label" for="adjustment_date">Tanggal hitung <span class="req">*</span></label>
                        <input class="form-control @error('adjustment_date') is-invalid @enderror" id="adjustment_date" name="adjustment_date" type="date" max="{{ now()->toDateString() }}" value="{{ old('adjustment_date', now()->toDateString()) }}" required>
                        @error('adjustment_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="quantity">Stok fisik <span class="req">*</span></label>
                        <input class="form-control text-end @error('physical_stock') is-invalid @enderror" id="quantity" name="physical_stock" type="number" min="0" step="1" value="{{ old('physical_stock') }}" required>
                        @error('physical_stock')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div>
                    <label class="form-label" for="notes">Keterangan</label>
                    <input class="form-control" id="notes" name="notes" maxlength="500" value="{{ old('notes') }}" placeholder="Contoh: hitung fisik rak B-3">
                </div>
                <div class="note d-flex justify-content-between gap-2 flex-wrap" data-opname hidden><span>Selisih</span><b class="num"></b></div>
            </div>
            <div class="card-footer d-flex justify-content-end"><button class="btn btn-primary" type="submit">Simpan hasil opname</button></div>
        </form>
    </div>
    <div class="col-xl-6">
        <form class="card h-100" method="POST" action="{{ route('opname.import') }}" enctype="multipart/form-data">
            @csrf
            <div class="card-header"><h2>Opname banyak part (Excel)</h2></div>
            <div class="card-body d-flex flex-column gap-3">
                <ol class="mb-0 ps-3" style="font-size:13px">
                    <li><a href="{{ route('opname.template') }}">Unduh lembar kerja opname</a>. Isinya semua part aktif beserta stok sistem saat ini.</li>
                    <li>Isi kolom <b>Stok Fisik</b> untuk part yang dihitung. Baris yang kosong dilewati.</li>
                    <li>Unggah kembali file tersebut di sini. File yang pernah diunggah dapat dilihat di <a href="{{ route('uploads.index', ['category' => 'opname_import']) }}">Berkas Unggahan</a>.</li>
                </ol>
                <div class="row g-3">
                    <div class="col-sm-5">
                        <label class="form-label" for="opname_date">Tanggal hitung <span class="req">*</span></label>
                        <input class="form-control" id="opname_date" name="adjustment_date" type="date" max="{{ now()->toDateString() }}" value="{{ now()->toDateString() }}" required>
                    </div>
                    <div class="col-sm-7">
                        <label class="form-label" for="file">File lembar kerja <span class="req">*</span></label>
                        <input class="form-control @error('file') is-invalid @enderror" id="file" name="file" type="file" accept=".xlsx,.xls" required>
                        @error('file')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                @if (session('opname_errors'))
                    <div class="note note-err"><b>{{ count(session('opname_errors')) }} kesalahan. Tidak ada data yang disimpan.</b>
                        <ul class="mb-0 mt-2 ps-3" style="max-height:200px;overflow:auto">@foreach (session('opname_errors') as $e)<li>{{ $e }}</li>@endforeach</ul>
                    </div>
                @endif
            </div>
            <div class="card-footer d-flex justify-content-end"><button class="btn btn-primary" type="submit">Unggah hasil opname</button></div>
        </form>
    </div>
</div>


<section class="card">
    <div class="card-header">
        <h2>Riwayat opname</h2>
        <form method="GET" class="d-flex gap-2 flex-wrap">
            <select class="form-select" name="hasil" aria-label="Filter hasil" style="width:auto" onchange="this.form.submit()">
                <option value="">Semua hasil</option>
                <option value="selisih" @selected(request('hasil') === 'selisih')>Hanya selisih</option>
                <option value="sesuai" @selected(request('hasil') === 'sesuai')>Hanya sesuai</option>
            </select>
            <input class="form-control" type="search" name="q" value="{{ request('q') }}" placeholder="Cari kode / no. opname" aria-label="Cari opname" style="width:220px">
        </form>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>No. opname</th><th>Tanggal</th><th>Unique code</th><th>Nama</th><th class="num">Stok sistem</th><th class="num">Stok fisik</th><th class="num">Selisih</th><th>Hasil</th><th>Keterangan</th><th>Petugas</th></tr></thead>
            <tbody>
            @forelse ($adjustments as $a)
                <tr>
                    <td class="mono">{{ $a->adjustment_code }}</td>
                    <td>{{ Format::date($a->adjustment_date) }}</td>
                    <td class="mono">{{ $a->sparePart->unique_code }}</td>
                    <td>{{ $a->sparePart->part_name }}</td>
                    <td class="num">{{ $a->system_stock }}</td>
                    <td class="num">{{ $a->physical_stock }}</td>
                    <td class="num fw-semibold">{{ $a->difference > 0 ? '+' : '' }}{{ $a->difference }}</td>
                    <td><x-status-badge :status="$a->difference === 0 ? 'match' : 'diff'" /></td>
                    <td class="wrap text-muted">{{ $a->notes ?? '—' }}</td>
                    <td>{{ $a->user->name }}</td>
                </tr>
            @empty
                <tr class="empty-row"><td colspan="10">Belum ada stock opname.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @include('partials.pager', ['paginator' => $adjustments, 'label' => 'catatan opname'])
</section>
@endsection

@push('scripts')
<script>
(function () {
    const select = document.querySelector('[data-part-select]');
    const qty = document.getElementById('quantity');
    const box = document.querySelector('[data-opname]');
    const info = document.querySelector('[data-part-info]');
    if (!select) return;
    function update() {
        const o = select.selectedOptions[0];
        if (!o || !o.value) { info.hidden = true; box.hidden = true; return; }
        info.hidden = false;
        info.querySelector('[data-f=die]').textContent = o.dataset.die || '—';
        info.querySelector('[data-f=stock]').textContent = o.dataset.stock + ' ' + o.dataset.unit;
        info.querySelector('[data-f=rop]').textContent = o.dataset.rop ? o.dataset.rop + ' ' + o.dataset.unit : 'belum dihitung';
        info.querySelector('[data-f=status]').textContent = o.dataset.status;
        if (qty.value === '') { box.hidden = true; return; }
        const d = parseInt(qty.value, 10) - parseInt(o.dataset.stock, 10);
        box.hidden = false;
        box.querySelector('b').textContent = (d > 0 ? '+' : '') + d + ' ' + o.dataset.unit + (d === 0 ? ' (sesuai)' : '');
    }
    select.addEventListener('change', update); qty.addEventListener('input', update); update();
})();
</script>
@endpush
