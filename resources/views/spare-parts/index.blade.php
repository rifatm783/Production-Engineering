@extends('layouts.app')
@section('title', 'Master Data Spare Part')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb">Inventori</div>
        <h1>Master Data Spare Part</h1>
        <p class="page-sub">Daftar spare part dies beserta stok awal dan stok saat ini. Stok saat ini dihitung otomatis dari transaksi dan tidak dapat diedit langsung.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a class="btn btn-outline-secondary" href="{{ route('spare-parts.import') }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15V4M7 9l5-5 5 5M5 20h14"/></svg>Import Excel</a>
        <a class="btn btn-primary" href="{{ route('spare-parts.create') }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>Tambah spare part</a>
    </div>
</div>

<section class="card">
    <form class="filters" method="GET">
        <div class="grow"><label class="form-label" for="q">Cari</label><input class="form-control" id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" placeholder="Unique code, part code, atau nama spare part"></div>
        <div>
            <label class="form-label" for="die">Die number</label>
            <select class="form-select" id="die" name="die">
                <option value="">Semua die</option>
                @foreach ($dies as $d)<option value="{{ $d }}" @selected(($filters['die'] ?? '') === $d)>{{ $d }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="form-label" for="customer">Customer</label>
            <select class="form-select" id="customer" name="customer">
                <option value="">Semua customer</option>
                @foreach ($customers as $c)<option value="{{ $c }}" @selected(($filters['customer'] ?? '') === $c)>{{ $c }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="form-label" for="crit">Tingkat kritis</label>
            <select class="form-select" id="crit" name="crit">
                <option value="">Semua</option>
                @foreach (\App\Models\SparePart::CRITICALITY_LABELS as $k => $label)<option value="{{ $k }}" @selected(request('crit') === $k)>{{ $label }}</option>@endforeach
                <option value="none" @selected(request('crit') === 'none')>Belum ditentukan</option>
            </select>
        </div>
        <div>
            <label class="form-label" for="status">Status</label>
            <select class="form-select" id="status" name="status">
                <option value="active" @selected($filters['status'] === 'active')>Aktif</option>
                <option value="inactive" @selected($filters['status'] === 'inactive')>Nonaktif</option>
                <option value="all" @selected($filters['status'] === 'all')>Semua</option>
            </select>
        </div>
        <div class="actions"><button class="btn btn-primary" type="submit">Terapkan</button><a class="btn btn-outline-secondary" href="{{ route('spare-parts.index') }}">Reset</a></div>
    </form>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Unique code</th><th>Part code</th><th>Nama spare part</th><th>Die no.</th><th>Customer</th><th class="num">Stok saat ini</th><th class="num">Harga satuan</th><th>Kritis</th><th class="num">Aksi</th></tr></thead>
            <tbody>
            @forelse ($parts as $p)
                <tr>
                    <td class="mono"><a href="{{ route('spare-parts.show', $p->id) }}">{{ $p->unique_code }}</a></td>
                    <td class="mono code-wrap">{{ $p->part_code }}</td>
                    <td class="name-wrap">{{ $p->part_name }}@unless ($p->isActive()) <span class="badge-st st-inactive ms-1">Nonaktif</span>@endunless</td>
                    <td class="mono">{{ $p->die_number ?? '—' }}</td>
                    <td>{{ $p->customer ?? '—' }}</td>
                    <td class="num fw-semibold">{{ $p->current_stock }} <span class="fw-normal text-muted">{{ $p->unit }}</span></td>
                    <td class="num">{{ \App\Support\Format::rupiah($p->unit_price) }}</td>
                    <td><x-crit-badge :value="$p->criticality" /></td>
                    <td class="num">
                        <div class="d-inline-flex gap-1">
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('spare-parts.edit', $p) }}">Edit</a>
                            <form method="POST" action="{{ route('spare-parts.toggle', $p) }}" onsubmit="return confirm({{ Js::from(($p->isActive() ? 'Nonaktifkan' : 'Aktifkan kembali').' spare part '.$p->unique_code.'?') }})">
                                @csrf @method('PATCH')
                                <button class="btn btn-sm {{ $p->isActive() ? 'btn-outline-danger' : 'btn-outline-success' }}" type="submit">{{ $p->isActive() ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr class="empty-row"><td colspan="9">Belum ada data spare part yang sesuai filter.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @include('partials.pager', ['paginator' => $parts, 'label' => 'spare part'])
</section>

<div class="note mt-3">Spare part yang sudah memiliki transaksi tidak dapat dihapus permanen. Gunakan <b>Nonaktifkan</b>; riwayat transaksinya tetap tersimpan.</div>
@endsection
