@extends('layouts.app')
@section('title', 'Preventive Die')
@use('App\Support\Format')
@use('App\Models\DieMaster')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb">Pengendalian</div>
        <h1>Preventive Die</h1>
        <p class="page-sub">Monitoring shot per die. <b>Target = After + Std Shot</b>. Die masuk <b>Waktunya preventive</b> mulai Target − toleransi (bawaan 10% Std Shot) dan <b>Lewat batas</b> setelah Target + toleransi. Kolom sparepart menunjukkan apakah semua sparepart die tersebut stoknya ≥ 1.</p>
    </div>
    @if (auth()->user()->isAdmin())
        <a class="btn btn-primary" href="{{ route('dies.create') }}">Tambah die</a>
    @endif
</div>

@if ($errors->any())<div class="alert alert-danger" role="alert">Belum disimpan: {{ $errors->first() }}</div>@endif

<section class="card">
    @php
        $tabs = ['' => ['Semua', $counts['all']]];
        foreach (DieMaster::STATUS_LABELS as $k => $l) { $tabs[$k] = [$l, $counts[$k]]; }
    @endphp
    <nav class="tabs" aria-label="Filter status die">
        @foreach ($tabs as $key => [$label, $n])
            <a href="{{ request()->fullUrlWithQuery(['status' => $key ?: null, 'page' => null]) }}" class="{{ (string) $status === (string) $key ? 'active' : '' }}">{{ $label }} <span class="n">{{ $n }}</span></a>
        @endforeach
    </nav>
    <form class="filters" method="GET">
        @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
        <div class="grow"><label class="form-label" for="q">Cari</label><input class="form-control" id="q" name="q" type="search" value="{{ request('q') }}" maxlength="100" placeholder="Die no., customer, nama/nomor part produk"></div>
        <div>
            <label class="form-label" for="aktif">Tampilkan</label>
            <select class="form-select" id="aktif" name="aktif">
                <option value="">Die aktif</option>
                <option value="semua" @selected(request('aktif') === 'semua')>Termasuk nonaktif</option>
            </select>
        </div>
        <div class="actions"><button class="btn btn-primary" type="submit">Terapkan</button></div>
    </form>
    <div class="table-responsive">
        <table class="table">
            <thead><tr>
                <th>Die no.</th><th>Customer / produk</th><th class="num">Std Shot</th><th class="num">After</th><th class="num">Running</th><th class="num">Target</th><th class="num">Sisa</th>
                <th>Status</th><th>Sparepart</th><th>Update running</th>
            </tr></thead>
            <tbody>
            @forelse ($dies as $d)
                <tr @class(['opacity-50' => ! $d->is_active])>
                    <td class="mono"><a href="{{ route('dies.show', $d) }}">{{ $d->die_number }}</a>@if (! $d->is_active)<div class="text-muted" style="font-size:12px">nonaktif</div>@endif</td>
                    <td class="name-wrap" style="font-size:12.5px">{{ $d->customer ?? '—' }}<div class="text-muted">{{ $d->product_name ?? '' }}</div></td>
                    <td class="num" style="font-size:12.5px">{{ Format::num($d->std_shot) }}<div class="text-muted">±{{ $d->tolerance_percent }}%</div></td>
                    <td class="num">{{ Format::num($d->after_shot) }}</td>
                    <td class="num fw-semibold">{{ Format::num($d->running_shot) }}<div class="text-muted fw-normal" style="font-size:12px">{{ Format::date($d->running_recorded_on) }}</div></td>
                    <td class="num">{{ Format::num($d->target()) }}</td>
                    <td class="num">@if ($d->remaining() !== null)<span @class(['text-danger fw-semibold' => $d->remaining() < 0])>{{ $d->remaining() < 0 ? '−' : '' }}{{ Format::num(abs($d->remaining())) }}</span>@else — @endif</td>
                    <td><x-die-badge :die="$d" /></td>
                    <td><a class="text-decoration-none" href="{{ route('dies.show', $d) }}#sparepart"><x-die-spare-badge :die="$d" /></a></td>
                    <td>
                        @if ($d->is_active)
                        <form class="d-flex gap-1" method="POST" action="{{ route('dies.shot', $d) }}">
                            @csrf
                            <input type="hidden" name="recorded_on" value="{{ now()->toDateString() }}">
                            <input class="form-control form-control-sm text-end" style="width:105px" name="running_shot" type="number" min="{{ $d->running_shot }}" placeholder="{{ $d->running_shot }}" aria-label="Running shot baru die {{ $d->die_number }}" required>
                            <button class="btn btn-sm btn-outline-primary" type="submit">Simpan</button>
                        </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr class="empty-row"><td colspan="10">Belum ada data die. @if (auth()->user()->isAdmin())Tambahkan lewat tombol <b>Tambah die</b> dan isi angka dari papan Monitoring Shot.@else Minta Admin/Supervisor menambahkan data die.@endif</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @include('partials.pager', ['paginator' => $dies, 'label' => 'die'])
    <div class="card-footer text-muted" style="font-size:12.5px">Sisa = Target − Running (negatif berarti sudah melewati Target). Running shot hanya bisa bertambah; koreksi angka yang salah input dilakukan Admin lewat <b>Edit</b> di halaman detail die.</div>
</section>
@endsection
