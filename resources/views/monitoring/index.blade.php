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
        <div class="col-sm-6 col-xl"><x-status-badge status="empty" /><div class="text-muted mt-1">Stok = 0. Diperiksa paling awal, berlaku walau SS/ROP belum tersedia.</div></div>
        <div class="col-sm-6 col-xl"><x-status-badge status="low" /><div class="text-muted mt-1">0 &lt; stok ≤ {{ $lowThreshold }}. Peringatan dini sebelum habis, berlaku walau SS/ROP belum tersedia.</div></div>
        <div class="col-sm-6 col-xl"><x-status-badge status="reorder" /><div class="text-muted mt-1">Stok ≤ ROP. Saatnya membuat PR.</div></div>
        <div class="col-sm-6 col-xl"><x-status-badge status="safe" /><div class="text-muted mt-1">Stok &gt; ROP.</div></div>
        <div class="col-sm-6 col-xl"><x-status-badge status="insufficient" /><div class="text-muted mt-1">Stok cukup, tetapi ROP belum dapat dihitung.</div></div>
    </div>
    @if (auth()->user()->isAdmin())
        <form class="card-footer d-flex flex-wrap align-items-end gap-2" method="POST" action="{{ route('settings.low-stock') }}">
            @csrf
            <div>
                <label class="form-label mb-1" for="low_stock_threshold" style="font-size:13px">Batas stok <b>hampir habis</b></label>
                <div class="input-group input-group-sm" style="width:170px">
                    <span class="input-group-text">stok ≤</span>
                    <input class="form-control text-end @error('low_stock_threshold') is-invalid @enderror" id="low_stock_threshold" name="low_stock_threshold" type="number" min="0" max="1000" step="1" value="{{ old('low_stock_threshold', $lowThreshold) }}" required>
                </div>
            </div>
            <button class="btn btn-sm btn-outline-secondary" type="submit">Simpan batas</button>
            <span class="text-muted" style="font-size:12.5px">Contoh: 1 berarti part yang tinggal 1 diberi peringatan. Isi 0 untuk mematikan peringatan ini.</span>
            @error('low_stock_threshold')<div class="text-danger w-100" style="font-size:12.5px">{{ $message }}</div>@enderror
        </form>
    @endif
</section>

<section class="card">
    @php
        $tabs = ['' => ['Semua', $counts['all']], 'empty' => ['Stok kosong', $counts['empty']], 'low' => ['Hampir habis', $counts['low']], 'reorder' => ['Perlu reorder', $counts['reorder']],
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
            <label class="form-label" for="crit">Tingkat kritis</label>
            <select class="form-select" id="crit" name="crit">
                <option value="">Semua</option>
                @foreach (\App\Models\SparePart::CRITICALITY_LABELS as $k => $label)<option value="{{ $k }}" @selected(request('crit') === $k)>{{ $label }}</option>@endforeach
                <option value="none" @selected(request('crit') === 'none')>Belum ditentukan</option>
            </select>
        </div>
        <div>
            <label class="form-label" for="sort">Urutkan</label>
            <select class="form-select" id="sort" name="sort">
                <option value="">Paling mendesak dulu</option>
                <option value="crit" @selected(request('sort') === 'crit')>Tingkat kritis</option>
                <option value="code" @selected(request('sort') === 'code')>Unique code</option>
            </select>
        </div>
        <div class="actions"><button class="btn btn-primary" type="submit">Terapkan</button></div>
    </form>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Unique code</th><th>Part code</th><th>Nama spare part</th><th>Die no.</th><th>Kritis</th><th class="num">Stok</th><th class="num">Safety stock</th><th class="num">ROP</th><th>Status</th></tr></thead>
            <tbody>
            @forelse ($parts as $p)
                <tr>
                    <td class="mono"><a href="{{ route('spare-parts.show', $p->id) }}">{{ $p->unique_code }}</a></td>
                    <td class="mono code-wrap">{{ $p->part_code }}</td>
                    <td class="name-wrap">{{ $p->part_name }}</td>
                    <td class="mono">{{ $p->die_number ?? '—' }}</td>
                    <td><x-crit-badge :value="$p->criticality" /></td>
                    <td class="num fw-semibold">{{ $p->current_stock }}</td>
                    <td class="num">{{ Format::num($p->safety_stock, 2) }}</td>
                    <td class="num">{{ Format::num($p->reorder_point, 2) }}</td>
                    <td><x-status-badge :status="$p->stock_status" /></td>
                </tr>
            @empty
                <tr class="empty-row"><td colspan="9">Tidak ada spare part yang sesuai filter.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @include('partials.pager', ['paginator' => $parts, 'label' => 'spare part'])
    <div class="card-footer">Nilai SS/ROP terakhir diperbarui: {{ Format::datetime($lastCalculated, 'belum pernah dihitung') }}</div>
</section>
@endsection
