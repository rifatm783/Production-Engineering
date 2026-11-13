@extends('layouts.app')
@section('title', 'Import Spare Part')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb"><a href="{{ route('spare-parts.index') }}">Master Spare Part</a> / Import</div>
        <h1>Import Master Data dari Excel</h1>
        <p class="page-sub">Untuk menambah spare part baru dan memperbarui data part yang sudah ada (dicocokkan lewat Unique Code). Stok part yang sudah ada tidak diubah lewat import. Gunakan Stock Opname untuk menyesuaikan stok.</p>
    </div>
</div>

@if ($plan)
    @php $hasErr = count($plan['errors']) > 0; @endphp
    <section class="card mb-3" style="max-width:1120px">
        <div class="card-header"><h2>Pratinjau: {{ $plan['file'] }}</h2><span class="text-muted" style="font-size:12.5px">Belum ada data yang disimpan</span></div>
        <div class="card-body">
            <div class="row g-3 mb-3 row-cols-2 row-cols-md-4">
                <div class="col"><div class="card kpi"><div class="kpi-label">Spare part baru</div><div class="kpi-value">{{ count($plan['new']) }}</div></div></div>
                <div class="col"><div class="card kpi"><div class="kpi-label">Diperbarui</div><div class="kpi-value">{{ count($plan['update']) }}</div></div></div>
                <div class="col"><div class="card kpi"><div class="kpi-label">Tidak berubah</div><div class="kpi-value">{{ $plan['same'] }}</div></div></div>
                <div class="col"><div class="card kpi {{ $hasErr ? 'kpi-red' : '' }}"><div class="kpi-label">Kesalahan</div><div class="kpi-value">{{ count($plan['errors']) }}</div></div></div>
            </div>

            @if ($hasErr)
                <div class="note note-err mb-3"><b>Perbaiki kesalahan berikut, lalu unggah ulang. Import tidak dapat dilanjutkan.</b>
                    <ul class="mb-0 mt-2 ps-3" style="max-height:240px;overflow:auto">@foreach ($plan['errors'] as $e)<li>{{ $e }}</li>@endforeach</ul>
                </div>
            @endif

            @if ($plan['update'])
                <h3 class="eyebrow mt-2 mb-2">Perubahan data ({{ count($plan['update']) }})</h3>
                <div class="table-responsive border rounded mb-3" style="max-height:320px">
                    <table class="table">
                        <thead><tr><th>Unique code</th><th>Kolom</th><th>Sebelum</th><th>Sesudah</th></tr></thead>
                        <tbody>
                        @foreach ($plan['update'] as $u)
                            @foreach ($u['changes'] as $field => [$old, $new])
                                <tr><td class="mono">{{ $loop->first ? $u['unique_code'] : '' }}</td><td>{{ $fields[$field] }}</td>@php
                                    $fmt = fn ($v) => $field === 'unit_price' ? \App\Support\Format::rupiah($v) : ($v ?? '—');
                                @endphp
                                <td class="text-muted"><s>{{ $fmt($old) }}</s></td><td class="fw-medium">{{ $fmt($new) }}</td></tr>
                            @endforeach
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($plan['new'])
                <h3 class="eyebrow mt-2 mb-2">Spare part baru ({{ count($plan['new']) }})</h3>
                <div class="table-responsive border rounded" style="max-height:320px">
                    <table class="table">
                        <thead><tr><th>Unique code</th><th>Part code</th><th>Nama</th><th>Die no.</th><th class="num">Stok awal</th><th class="num">Harga</th><th>Crit.</th><th>Supplier</th><th class="num">LT std</th></tr></thead>
                        <tbody>
                        @foreach ($plan['new'] as $n)
                            <tr><td class="mono">{{ $n['unique_code'] }}</td><td class="mono">{{ $n['part_code'] }}</td><td>{{ $n['part_name'] }}</td><td class="mono">{{ $n['die_number'] ?? '—' }}</td><td class="num">{{ $n['initial_stock'] }}</td><td class="num">{{ \App\Support\Format::rupiah($n['unit_price'] ?? null) }}</td><td>{{ $n['criticality'] ?? '—' }}</td><td>{{ $n['supplier'] ?? '—' }}</td><td class="num">{{ $n['standard_lead_time'] ?? '—' }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        <div class="card-footer d-flex justify-content-end gap-2">
            <form method="POST" action="{{ route('spare-parts.import.cancel') }}">@csrf<button class="btn btn-outline-secondary" type="submit">Batalkan</button></form>
            @unless ($hasErr)
                @if ($plan['new'] || $plan['update'])
                    <form method="POST" action="{{ route('spare-parts.import.confirm') }}">@csrf<button class="btn btn-primary" type="submit">Simpan {{ count($plan['new']) }} baru &amp; {{ count($plan['update']) }} perubahan</button></form>
                @endif
            @endunless
        </div>
    </section>
@endif

<div class="row g-3 align-items-start" style="max-width:1120px">
    <div class="col-lg-7">
        <form class="card" method="POST" action="{{ route('spare-parts.import.store') }}" enctype="multipart/form-data">
            @csrf
            <div class="card-header"><h2>Unggah file</h2></div>
            <div class="card-body">
                <label class="form-label" for="file">File Excel (.xlsx) <span class="req">*</span></label>
                <input class="form-control @error('file') is-invalid @enderror" type="file" id="file" name="file" accept=".xlsx,.xls" required>
                @error('file')<div class="invalid-feedback">{{ $message }}</div>@else<div class="form-text">Maksimal 5 MB. Setelah diunggah, hasilnya ditampilkan dulu sebagai pratinjau.</div>@enderror
                <div class="d-flex gap-3 flex-wrap mt-3" style="font-size:13px">
                    <a href="{{ route('spare-parts.import.template') }}">Unduh template kosong</a>
                    <a href="{{ route('spare-parts.import.template', ['isi' => 1]) }}">Unduh data master saat ini (untuk direvisi)</a>
                    <a href="{{ route('uploads.index', ['category' => 'master_import']) }}">File import sebelumnya</a>
                </div>
            </div>
            <div class="card-footer d-flex justify-content-end gap-2">
                <a class="btn btn-outline-secondary" href="{{ route('spare-parts.index') }}">Kembali</a>
                <button class="btn btn-primary" type="submit">Unggah &amp; pratinjau</button>
            </div>
        </form>
    </div>
    <div class="col-lg-5">
        <aside class="card">
            <div class="card-header"><h2>Format kolom</h2></div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Kolom</th><th>Keterangan</th></tr></thead>
                    <tbody>
                        <tr><td>{{ $headers[0] }}</td><td>Wajib, kunci pencocokan</td></tr>
                        <tr><td>{{ $headers[1] }}</td><td>Wajib</td></tr>
                        <tr><td>{{ $headers[2] }}</td><td>Wajib</td></tr>
                        <tr><td>{{ $headers[3] }}</td><td>Opsional, teks</td></tr>
                        <tr><td>{{ $headers[4] }}</td><td>Opsional</td></tr>
                        <tr><td>{{ $headers[5] }}</td><td>Kosong = pcs</td></tr>
                        <tr><td>{{ $headers[6] }}</td><td>Hanya untuk part baru</td></tr>
                        <tr><td>{{ $headers[7] }}</td><td>Opsional, angka (contoh 125000). Kosong = tidak diubah</td></tr>
                        <tr><td>{{ $headers[8] }}</td><td>Opsional: A, B, atau C. Kosong = tidak diubah</td></tr>
                        <tr><td>{{ $headers[9] }}</td><td>Opsional, teks. Kosong = tidak diubah</td></tr>
                        <tr><td>{{ $headers[10] }}</td><td>Opsional, 1–365 hari kerja. Kosong = tidak diubah</td></tr>
                    </tbody>
                </table>
            </div>
        </aside>
    </div>
</div>
@endsection
