@extends('layouts.app')
@section('title', 'Berkas Unggahan')
@use('App\Support\Format')
@use('App\Models\Upload')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb">Data</div>
        <h1>Berkas Unggahan</h1>
        <p class="page-sub">Semua file yang pernah diunggah ke aplikasi tersimpan di sini: import master spare part, upload stock opname, import data awal, dan dokumen pendukung. Klik nama file untuk melihat isinya, siapa pengunggahnya, dan hasil pemrosesannya.</p>
    </div>
</div>

<div class="row g-3 mb-3 row-cols-2 row-cols-md-4">
    @foreach (Upload::CATEGORY_LABELS as $key => $label)
        <div class="col"><a class="card kpi d-block text-decoration-none h-100" href="{{ route('uploads.index', ['category' => $key]) }}">
            <div class="kpi-label">{{ $label }}</div>
            <div class="kpi-value">{{ Format::num($counts[$key] ?? 0) }}</div>
            <div class="kpi-note">file</div>
        </a></div>
    @endforeach
</div>

<form class="card mb-3" method="POST" action="{{ route('uploads.store') }}" enctype="multipart/form-data">
    @csrf
    <div class="card-header"><h2>Unggah dokumen pendukung</h2><span class="text-muted" style="font-size:12px">Tidak mengubah data stok</span></div>
    <div class="card-body">
        <div class="row g-3 align-items-start">
            <div class="col-md-5">
                <label class="form-label" for="file">File <span class="req">*</span></label>
                <input class="form-control @error('file') is-invalid @enderror" id="file" name="file" type="file" accept=".xlsx,.xls,.csv,.pdf,.doc,.docx,.png,.jpg,.jpeg" required>
                @error('file')<div class="invalid-feedback">{{ $message }}</div>@else<div class="form-text">Excel, CSV, PDF, Word, atau gambar. Maks. 10 MB.</div>@enderror
            </div>
            <div class="col-md-5">
                <label class="form-label" for="notes">Keterangan</label>
                <input class="form-control @error('notes') is-invalid @enderror" id="notes" name="notes" maxlength="500" value="{{ old('notes') }}" placeholder="Contoh: Data stok final dari PPIC, November 2026">
                @error('notes')<div class="invalid-feedback">{{ $message }}</div>@else<div class="form-text">Total arsip saat ini: {{ Format::num($totalSize / 1048576, 1) }} MB</div>@enderror
            </div>
            <div class="col-md-2"><label class="form-label d-none d-md-block">&nbsp;</label><button class="btn btn-primary w-100" type="submit">Unggah</button></div>
        </div>
    </div>
</form>

<section class="card">
    <form class="filters" method="GET">
        <div class="grow"><label class="form-label" for="q">Cari</label><input class="form-control" id="q" name="q" type="search" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="Nama file, kode opname, atau keterangan"></div>
        <div>
            <label class="form-label" for="category">Jenis</label>
            <select class="form-select" id="category" name="category"><option value="">Semua jenis</option>
                @foreach (Upload::CATEGORY_LABELS as $k => $label)<option value="{{ $k }}" @selected(($filters['category'] ?? '') === $k)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="form-label" for="status">Hasil</label>
            <select class="form-select" id="status" name="status"><option value="">Semua hasil</option>
                @foreach (Upload::STATUS_LABELS as $k => $label)<option value="{{ $k }}" @selected(($filters['status'] ?? '') === $k)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="form-label" for="user">Pengunggah</label>
            <select class="form-select" id="user" name="user"><option value="">Semua</option>
                @foreach ($users as $u)<option value="{{ $u->id }}" @selected((string) ($filters['user'] ?? '') === (string) $u->id)>{{ $u->name }}</option>@endforeach
            </select>
        </div>
        <div><label class="form-label" for="from">Dari tanggal</label><input class="form-control" id="from" name="from" type="date" value="{{ $filters['from'] ?? '' }}"></div>
        <div><label class="form-label" for="to">Sampai tanggal</label><input class="form-control" id="to" name="to" type="date" value="{{ $filters['to'] ?? '' }}"></div>
        <div class="actions"><button class="btn btn-primary" type="submit">Terapkan</button><a class="btn btn-outline-secondary" href="{{ route('uploads.index') }}">Reset</a></div>
    </form>
    @if ($errors->any() && ! $errors->has('file') && ! $errors->has('notes'))<div class="note note-err m-3">{{ $errors->first() }}</div>@endif
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Diunggah</th><th>Nama file / jenis</th><th>Hasil</th><th>Ringkasan</th><th>Pengunggah</th><th class="num">Ukuran</th><th class="num">Aksi</th></tr></thead>
            <tbody>
            @forelse ($files as $f)
                <tr>
                    <td class="text-muted">{{ Format::datetime($f->created_at) }}</td>
                    <td class="wrap"><a href="{{ route('uploads.show', $f) }}" class="fw-semibold">{{ $f->original_name }}</a><div class="text-muted" style="font-size:12px">{{ $f->categoryLabel() }}@if ($f->reference) · <span class="mono">{{ $f->reference }}</span>@endif</div></td>
                    <td>@include('uploads._status')</td>
                    <td class="wrap" style="font-size:12.5px;min-width:180px;max-width:240px">{{ \Illuminate\Support\Str::limit($f->summary ?? $f->notes ?? '—', 140) }}</td>
                    <td>{{ $f->user?->name ?? 'Sistem' }}</td>
                    <td class="num text-muted">{{ $f->sizeLabel() }}</td>
                    <td class="num">
                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('uploads.download', $f) }}">Unduh</a>
                    </td>
                </tr>
            @empty
                <tr class="empty-row"><td colspan="7">Belum ada file yang diunggah{{ array_filter($filters) ? ' pada filter ini' : '' }}.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @include('partials.pager', ['paginator' => $files, 'label' => 'file'])
</section>
@endsection
