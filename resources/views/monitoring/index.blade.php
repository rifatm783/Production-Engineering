@extends('layouts.app')
@section('title', 'Monitoring Persediaan')
@use('App\Support\Format')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb">Inventori</div>
        <h1>Monitoring Persediaan</h1>
        <p class="page-sub">Stok tersedia dibandingkan dengan Safety Stock dan Reorder Point hasil perhitungan terakhir.</p>
    </div>
    <a class="btn btn-outline-secondary" href="{{ route('reports.export', ['format' => 'excel', 'type' => 'stock']) }}">Export Excel</a>
</div>

<section class="card mb-3">
    <div class="card-body row g-3" style="font-size:13px">
        <div class="col-sm-6 col-xl-3"><x-status-badge status="empty" /><div class="text-muted mt-1">Stok = 0. Diperiksa paling awal, berlaku walau SS/ROP belum tersedia.</div></div>
        <div class="col-sm-6 col-xl-3"><x-status-badge status="reorder" /><div class="text-muted mt-1">0 &lt; stok ≤ ROP. Saatnya membuat PR.</div></div>
        <div class="col-sm-6 col-xl-3"><x-status-badge status="safe" /><div class="text-muted mt-1">Stok &gt; ROP.</div></div>
        <div class="col-sm-6 col-xl-3"><x-status-badge status="insufficient" /><div class="text-muted mt-1">Stok &gt; 0, tetapi ROP belum dapat dihitung.</div></div>
    </div>
</section>

<section class="card">
    @php
        $tabs = ['' => ['Semua', $counts['all']], 'empty' => ['Stok kosong', $counts['empty']], 'reorder' => ['Perlu reorder', $counts['reorder']],
                 'safe' => ['Aman', $counts['safe']], 'insufficient' => ['Data belum mencukupi', $counts['insufficient']]];
    @endphp
    <nav class="tabs" aria-label="Filter status">
        @foreach ($tabs as $key => [$label, $n])
            <a href="{{ request()->fullUrlWithQuery(['status' => $key ?: null, 'page' => null]) }}" class="{{ (string) $status === (string) $key ? 'active' : '' }}">{{ $label }} <span class="n">{{ $n }}</span></a>
        @endforeach
    </nav>
    <form class="filters" method="GET">
        @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
        <div class="grow"><label class="form-label" for="q">Cari</label><input class="form-control" id="q" name="q" type="search" value="{{ request('q') }}" placeholder="Unique code, part code, atau nama"></div>
        <div>
            <label class="form-label" for="die">Die number</label>
            <select class="form-select" id="die" name="die"><option value="">Semua die</option>
                @foreach ($dies as $d)<option value="{{ $d }}" @selected(request('die') === $d)>{{ $d }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="form-label" for="sort">Urutkan</label>
            <select class="form-select" id="sort" name="sort">
                <option value="">Paling kritis dulu</option>
                <option value="code" @selected(request('sort') === 'code')>Unique code</option>
            </select>
        </div>
        <div class="actions"><button class="btn btn-primary" type="submit">Terapkan</button></div>
    </form>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Unique code</th><th>Part code</th><th>Nama spare part</th><th>Die no.</th><th class="num">Stok</th><th class="num">Safety stock</th><th class="num">ROP</th><th>Status</th></tr></thead>
            <tbody>
            @forelse ($parts as $p)
                <tr>
                    <td class="mono">{{ $p->unique_code }}</td>
                    <td class="mono">{{ $p->part_code }}</td>
                    <td>{{ $p->part_name }}</td>
                    <td class="mono">{{ $p->die_number ?? '—' }}</td>
                    <td class="num fw-semibold">{{ $p->current_stock }}</td>
                    <td class="num">{{ Format::num($p->safety_stock, 2) }}</td>
                    <td class="num">{{ Format::num($p->reorder_point, 2) }}</td>
                    <td><x-status-badge :status="$p->stock_status" /></td>
                </tr>
            @empty
                <tr class="empty-row"><td colspan="8">Tidak ada spare part yang sesuai filter.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @include('partials.pager', ['paginator' => $parts, 'label' => 'spare part'])
    <div class="card-footer">Nilai SS/ROP terakhir diperbarui: {{ Format::datetime($lastCalculated, 'belum pernah dihitung') }}</div>
</section>
@endsection
