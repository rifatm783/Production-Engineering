@extends('layouts.app')
@section('title', 'Laporan')
@use('App\Services\ReportBuilder')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb">Data</div>
        <h1>Laporan</h1>
        <p class="page-sub">Pilih jenis laporan, atur filter, lalu unduh dalam format Excel atau PDF. Isi laporan diambil langsung dari database saat diunduh.</p>
    </div>
</div>

<div class="row g-3 align-items-start">
    <div class="col-xl-3">
        <aside class="card">
            <div class="card-header"><h2>Jenis laporan</h2></div>
            <div class="list-group list-group-flush">
                @foreach (ReportBuilder::TYPES as $key => [$label, $desc])
                    <a href="{{ route('reports.index', ['type' => $key]) }}" class="list-group-item list-group-item-action {{ $type === $key ? 'active' : '' }}" @if($type === $key) aria-current="true" @endif>
                        <div class="fw-semibold" style="font-size:13.5px">{{ $label }}</div>
                        <small class="{{ $type === $key ? '' : 'text-muted' }}">{{ $desc }}</small>
                    </a>
                @endforeach
            </div>
        </aside>
    </div>

    <div class="col-xl-9">
        <section class="card">
            <div class="card-header">
                <h2>{{ $report['title'] }}</h2>
                <div class="d-flex gap-2 flex-wrap">
                    <a class="btn btn-outline-secondary" href="{{ route('reports.export', ['format' => 'excel'] + request()->query() + ['type' => $type]) }}">Export Excel</a>
                    <a class="btn btn-primary" href="{{ route('reports.export', ['format' => 'pdf'] + request()->query() + ['type' => $type]) }}">Export PDF</a>
                </div>
            </div>
            <form class="filters" method="GET">
                <input type="hidden" name="type" value="{{ $type }}">
                @if (ReportBuilder::usesPeriod($type))
                    <div><label class="form-label" for="from">Dari tanggal</label><input class="form-control" id="from" name="from" type="date" value="{{ $filters['from'] }}"></div>
                    <div><label class="form-label" for="to">Sampai tanggal</label><input class="form-control" id="to" name="to" type="date" value="{{ $filters['to'] }}"></div>
                @endif
                <div class="grow"><label class="form-label" for="q">Cari</label><input class="form-control" id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" placeholder="Kode atau nama spare part"></div>
                @if (! ReportBuilder::usesPeriod($type))
                    <div><label class="form-label" for="die">Die number</label><input class="form-control" id="die" name="die" value="{{ $filters['die'] ?? '' }}"></div>
                @endif
                <div class="actions"><button class="btn btn-outline-secondary" type="submit">Tampilkan</button></div>
            </form>
            @if ($errors->any())<div class="note note-err m-3">{{ $errors->first() }}</div>@endif
            <div class="table-responsive">
                <table class="table">
                    <thead><tr>@foreach ($report['columns'] as [$label, $align])<th class="{{ $align === 'r' ? 'num' : '' }}">{{ $label }}</th>@endforeach</tr></thead>
                    <tbody>
                    @forelse ($rows as $row)
                        <tr>@foreach ($row as $i => $cell)<td class="{{ $report['columns'][$i][1] === 'r' ? 'num' : '' }}">{{ $cell }}</td>@endforeach</tr>
                    @empty
                        <tr class="empty-row"><td colspan="{{ count($report['columns']) }}">Tidak ada data untuk filter ini.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @include('partials.pager', ['paginator' => $page, 'label' => 'baris (pratinjau; file unduhan berisi seluruh baris)'])
        </section>
    </div>
</div>
@endsection
