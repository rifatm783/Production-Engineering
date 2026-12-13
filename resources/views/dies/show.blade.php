@extends('layouts.app')
@section('title', 'Die '.$die->die_number)
@use('App\Support\Format')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb"><a href="{{ route('dies.index') }}">Preventive Die</a></div>
        <h1>Die <span class="mono">{{ $die->die_number }}</span> <x-die-badge :die="$die" /></h1>
        <p class="page-sub">{{ $die->customer ?? '—' }} · {{ $die->product_name ?? '—' }} @if ($die->product_number)<span class="mono">({{ $die->product_number }})</span>@endif @if ($die->location) · Lokasi {{ $die->location }}@endif</p>
    </div>
    @if (auth()->user()->isAdmin())
        <a class="btn btn-outline-secondary" href="{{ route('dies.edit', $die) }}">Edit die</a>
    @endif
</div>

@if ($errors->any())<div class="alert alert-danger" role="alert">Belum disimpan: {{ $errors->first() }}</div>@endif

<div class="row g-3 mb-3 row-cols-2 row-cols-md-3 row-cols-xl-6">
    <div class="col"><div class="card kpi h-100"><div class="kpi-label">Std Shot</div><div class="kpi-value">{{ Format::num($die->std_shot) }}</div><div class="kpi-note">±{{ $die->tolerance_percent }}% = ±{{ Format::num($die->toleranceShot()) }} shot</div></div></div>
    <div class="col"><div class="card kpi h-100"><div class="kpi-label">After</div><div class="kpi-value">{{ Format::num($die->after_shot) }}</div><div class="kpi-note">preventive terakhir {{ Format::date($die->last_preventive_on) }}</div></div></div>
    <div class="col"><div class="card kpi h-100"><div class="kpi-label">Running</div><div class="kpi-value">{{ Format::num($die->running_shot) }}</div><div class="kpi-note">dicatat {{ Format::date($die->running_recorded_on) }}</div></div></div>
    <div class="col"><div class="card kpi h-100"><div class="kpi-label">Target</div><div class="kpi-value">{{ Format::num($die->target()) }}</div><div class="kpi-note">After + Std Shot</div></div></div>
    <div class="col"><div @class(['card kpi h-100', 'kpi-red' => ($die->remaining() ?? 1) < 0])><div class="kpi-label">Sisa shot</div><div class="kpi-value">@if ($die->remaining() !== null){{ $die->remaining() < 0 ? '−' : '' }}{{ Format::num(abs($die->remaining())) }}@else — @endif</div><div class="kpi-note">Target − Running</div></div></div>
    <div class="col"><div class="card kpi h-100"><div class="kpi-label">Pemakaian</div><div class="kpi-value">{{ $die->usagePercent() !== null ? Format::num($die->usagePercent(), 0).'%' : '—' }}</div><div class="kpi-note">(Running − After) / Std Shot</div></div></div>
</div>

@if ($die->is_active)
<div class="row g-3 mb-3">
    <div class="col-lg-4">
        <form class="card h-100" method="POST" action="{{ route('dies.shot', $die) }}" novalidate>
            @csrf
            <div class="card-header"><h2>Update running shot</h2></div>
            <div class="card-body d-flex flex-column gap-3">
                <div><label class="form-label" for="running_shot">Running shot <span class="req">*</span></label><input class="form-control text-end" id="running_shot" name="running_shot" type="number" min="{{ $die->running_shot }}" value="{{ old('running_shot') }}" placeholder="≥ {{ $die->running_shot }}" required></div>
                <div><label class="form-label" for="recorded_on">Tanggal <span class="req">*</span></label><input class="form-control" id="recorded_on" name="recorded_on" type="date" max="{{ now()->toDateString() }}" value="{{ old('recorded_on', now()->toDateString()) }}" required></div>
                <div><label class="form-label" for="shot_notes">Catatan</label><input class="form-control" id="shot_notes" name="notes" maxlength="500"></div>
            </div>
            <div class="card-footer d-flex justify-content-end"><button class="btn btn-primary" type="submit">Simpan shot</button></div>
        </form>
    </div>
    <div class="col-lg-4">
        @if ($die->maintenance_date_in === null)
        <form class="card h-100" method="POST" action="{{ route('dies.maintenance', $die) }}" novalidate>
            @csrf
            <div class="card-header"><h2>Masuk maintenance</h2></div>
            <div class="card-body d-flex flex-column gap-3">
                <div><label class="form-label" for="maintenance_date_in">Date in <span class="req">*</span></label><input class="form-control" id="maintenance_date_in" name="maintenance_date_in" type="date" max="{{ now()->toDateString() }}" value="{{ old('maintenance_date_in', now()->toDateString()) }}" required></div>
                <div><label class="form-label" for="maintenance_target_date">Target selesai</label><input class="form-control" id="maintenance_target_date" name="maintenance_target_date" type="date" value="{{ old('maintenance_target_date') }}"></div>
                <div><label class="form-label" for="mtc_notes">Catatan</label><input class="form-control" id="mtc_notes" name="notes" maxlength="500"></div>
            </div>
            <div class="card-footer d-flex justify-content-end"><button class="btn btn-outline-primary" type="submit">Catat masuk maintenance</button></div>
        </form>
        @else
        <section class="card h-100"><div class="card-header"><h2>Sedang maintenance</h2></div>
            <div class="card-body" style="font-size:13.5px">Masuk {{ Format::date($die->maintenance_date_in) }} · target selesai {{ Format::date($die->maintenance_target_date) }}.<div class="text-muted mt-2">Setelah selesai, catat lewat <b>Preventive selesai</b>.</div></div>
        </section>
        @endif
    </div>
    <div class="col-lg-4">
        <form class="card h-100" method="POST" action="{{ route('dies.preventive', $die) }}" novalidate>
            @csrf
            <div class="card-header"><h2>Preventive selesai</h2></div>
            <div class="card-body d-flex flex-column gap-3">
                <div><label class="form-label" for="shot">Shot saat preventive <span class="req">*</span></label><input class="form-control text-end" id="shot" name="shot" type="number" min="{{ $die->after_shot ?? 0 }}" value="{{ old('shot', $die->running_shot) }}" required><div class="form-text">Menjadi <b>After</b> baru. Target berikutnya = shot ini + {{ Format::num($die->std_shot) }}.</div></div>
                <div><label class="form-label" for="completed_on">Tanggal selesai <span class="req">*</span></label><input class="form-control" id="completed_on" name="completed_on" type="date" max="{{ now()->toDateString() }}" value="{{ old('completed_on', now()->toDateString()) }}" required></div>
                <div><label class="form-label" for="prev_notes">Catatan</label><input class="form-control" id="prev_notes" name="notes" maxlength="500" placeholder="mis. sparepart yang diganti"></div>
            </div>
            <div class="card-footer d-flex justify-content-end"><button class="btn btn-success" type="submit">Simpan preventive</button></div>
        </form>
    </div>
</div>
@endif

<section class="card mb-3" id="sparepart">
    <div class="card-header"><h2>Sparepart die ini</h2><x-die-spare-badge :die="$die" /></div>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Unique code</th><th>Part code</th><th>Nama spare part</th><th class="num">Stok</th><th class="num">Harga satuan</th><th>Status stok</th><th class="num">Aksi</th></tr></thead>
            <tbody>
            @forelse ($parts as $p)
                <tr>
                    <td class="mono"><a href="{{ route('spare-parts.show', $p->id) }}">{{ $p->unique_code }}</a></td>
                    <td class="mono code-wrap">{{ $p->part_code }}</td>
                    <td class="name-wrap">{{ $p->part_name }}</td>
                    <td class="num fw-semibold">{{ $p->current_stock }} {{ $p->unit }}</td>
                    <td class="num">{{ Format::rupiah($p->unit_price) }}</td>
                    <td><x-status-badge :status="$p->stock_status" /></td>
                    <td class="num">@if ($p->current_stock < 1)<a class="btn btn-sm btn-outline-secondary" href="{{ route('procurements.index', ['q' => $p->unique_code]) }}">Cek PR/PO</a>@endif</td>
                </tr>
            @empty
                <tr class="empty-row"><td colspan="7">Tidak ada spare part aktif dengan Die no. <span class="mono">{{ $die->die_number }}</span> di master spare part.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer text-muted" style="font-size:12.5px">Diambil dari master spare part (kolom Die no.). Sparepart dianggap <b>tersedia</b> bila semua item stoknya ≥ 1.</div>
</section>

<section class="card">
    <div class="card-header"><h2>Riwayat shot &amp; preventive</h2><span class="text-muted" style="font-size:12.5px">30 terakhir</span></div>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Tanggal</th><th>Kegiatan</th><th class="num">Running</th><th class="num">After</th><th>Catatan</th><th>Oleh</th></tr></thead>
            <tbody>
            @forelse ($logs as $l)
                <tr>
                    <td>{{ Format::date($l->recorded_on) }}</td>
                    <td>{{ $l->typeLabel() }}</td>
                    <td class="num">@if ($l->previous_running !== null && $l->previous_running !== $l->running_shot)<span class="text-muted">{{ Format::num($l->previous_running) }} →</span> @endif{{ Format::num($l->running_shot) }}</td>
                    <td class="num">{{ Format::num($l->after_shot) }}</td>
                    <td style="font-size:12.5px">{{ $l->notes ?? '—' }}</td>
                    <td style="font-size:12.5px">{{ $l->user?->name ?? '—' }}</td>
                </tr>
            @empty
                <tr class="empty-row"><td colspan="6">Belum ada riwayat.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
