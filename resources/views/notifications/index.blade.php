@extends('layouts.app')
@section('title', 'Notifikasi Reorder')
@use('App\Support\Format')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb">Pengendalian</div>
        <h1>Notifikasi Reorder</h1>
        <p class="page-sub">Muncul otomatis saat stok habis, hampir habis (stok ≤ {{ $lowThreshold }}), atau sudah ≤ Reorder Point. Hilang dengan sendirinya setelah barang masuk membuat stok kembali di atas ROP.</p>
    </div>
    <a class="btn btn-outline-secondary" href="{{ route('reports.export', ['format' => 'excel', 'type' => 'below_rop']) }}">Export daftar di bawah ROP</a>
</div>

@php $total = $counts['empty'] + $counts['low'] + $counts['reorder']; @endphp
@if ($total > 0)
    <div class="note note-warn mb-3"><b>{{ $total }} spare part</b> perlu ditindaklanjuti: {{ $counts['empty'] }} stok kosong, {{ $counts['low'] }} hampir habis (stok ≤ {{ $lowThreshold }}), dan {{ $counts['reorder'] }} sudah mencapai reorder point.</div>
@else
    <div class="note note-ok mb-3">Tidak ada spare part yang perlu dipesan saat ini.</div>
@endif

<section class="card">
    <nav class="tabs" aria-label="Filter notifikasi">
        <a href="{{ route('notifications.index', array_filter(['q' => request('q'), 'crit' => request('crit')])) }}" class="{{ ! $filter ? 'active' : '' }}">Semua <span class="n">{{ $total }}</span></a>
        <a href="{{ route('notifications.index', array_filter(['status' => 'empty', 'q' => request('q'), 'crit' => request('crit')])) }}" class="{{ $filter === 'empty' ? 'active' : '' }}">Stok kosong <span class="n">{{ $counts['empty'] }}</span></a>
        <a href="{{ route('notifications.index', array_filter(['status' => 'low', 'q' => request('q'), 'crit' => request('crit')])) }}" class="{{ $filter === 'low' ? 'active' : '' }}">Hampir habis <span class="n">{{ $counts['low'] }}</span></a>
        <a href="{{ route('notifications.index', array_filter(['status' => 'reorder', 'q' => request('q'), 'crit' => request('crit')])) }}" class="{{ $filter === 'reorder' ? 'active' : '' }}">Perlu reorder <span class="n">{{ $counts['reorder'] }}</span></a>
    </nav>
    <form class="filters" method="GET">
        @if ($filter)<input type="hidden" name="status" value="{{ $filter }}">@endif
        <div class="grow"><label class="form-label" for="q">Cari</label><input class="form-control" id="q" name="q" type="search" value="{{ request('q') }}" maxlength="100" placeholder="Unique code, part code, atau nama"></div>
        <div>
            <label class="form-label" for="crit">Tingkat kritis</label>
            <select class="form-select" id="crit" name="crit">
                <option value="">Semua</option>
                @foreach (\App\Models\SparePart::CRITICALITY_LABELS as $k => $label)<option value="{{ $k }}" @selected(request('crit') === $k)>{{ $label }}</option>@endforeach
                <option value="none" @selected(request('crit') === 'none')>Belum ditentukan</option>
            </select>
        </div>
        <div class="actions"><button class="btn btn-primary" type="submit">Cari</button><a class="btn btn-outline-secondary" href="{{ route('notifications.index', array_filter(['status' => $filter])) }}">Reset</a></div>
    </form>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Status pemesanan</th><th>Kritis</th><th>Unique code</th><th>Part code</th><th>Nama spare part</th><th class="num">Stok saat ini</th><th class="num">ROP</th><th class="num">Harga satuan</th><th class="num">Aksi</th></tr></thead>
            <tbody>
            @forelse ($parts as $p)
                <tr>
                    <td><x-status-badge :status="$p->stock_status" /></td>
                    <td><x-crit-badge :value="$p->criticality" /></td>
                    <td class="mono"><a href="{{ route('spare-parts.show', $p->id) }}">{{ $p->unique_code }}</a></td>
                    <td class="mono code-wrap">{{ $p->part_code }}</td>
                    <td class="name-wrap">{{ $p->part_name }}</td>
                    <td class="num fw-semibold">{{ $p->current_stock }}</td>
                    <td class="num">{{ Format::num($p->reorder_point, 2) }}</td>
                    <td class="num">{{ Format::rupiah($p->unit_price) }}</td>
                    <td class="num">
                        <div class="d-inline-flex gap-1">
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('incoming.index', ['part' => $p->id]) }}">Catat masuk</a>
                        </div>
                    </td>
                </tr>
            @empty
                <tr class="empty-row"><td colspan="9">Tidak ada notifikasi.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @include('partials.pager', ['paginator' => $parts, 'label' => 'spare part'])
</section>
<p class="text-muted mt-3" style="font-size:12.5px">Spare part berstok 0 tetap tercantum walaupun ROP-nya belum dapat dihitung (data belum mencukupi).</p>
@endsection
