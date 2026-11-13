@extends('layouts.app')
@section('title', 'Safety Stock & ROP')
@use('App\Support\Format')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb">Pengendalian</div>
        <h1>Perhitungan Safety Stock dan Reorder Point</h1>
        <p class="page-sub">Dihitung dari data historis barang keluar (pemakaian) dan lead time barang masuk. Spare part dengan data kurang tidak diberi angka SS/ROP.</p>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-xl-7">
        <section class="card h-100">
            <div class="card-header"><h2>Rumus yang digunakan</h2></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6"><div class="eyebrow">Safety stock</div><div class="formula">SS = (Dmax × Lmax) − (Davg × Lavg)</div></div>
                    <div class="col-md-6"><div class="eyebrow">Reorder point</div><div class="formula">ROP = (Davg × Lavg) + SS</div></div>
                </div>
                <dl class="kv mt-3 pt-3 border-top">
                    <dt>Davg</dt><dd>Total pemakaian periode ÷ jumlah hari kerja periode (pcs/hari kerja)</dd>
                    <dt>Dmax</dt><dd>
                        @switch($config['demand_bucket'])
                            @case('day') Pemakaian harian tertinggi (pcs/hari) @break
                            @case('week') Pemakaian minggu tertinggi ÷ hari kerja minggu tersebut (pcs/hari kerja) @break
                            @default Pemakaian bulan tertinggi ÷ hari kerja bulan tersebut (pcs/hari kerja)
                        @endswitch
                    </dd>
                    <dt>Lavg / Lmax</dt><dd>Rata-rata / terlama lead time dari barang masuk yang mencatat lead time (hari kerja). Bila data aktual kurang, dipakai lead time standar master (Lavg = Lmax) dengan status Perlu Review.</dd>
                    <dt>Satuan</dt><dd>D dalam pcs/hari kerja × L dalam hari kerja = pcs. Pemakaian dan lead time memakai kalender hari kerja yang sama, sehingga SS dan ROP dalam satuan barang.</dd>
                    <dt>Syarat data</dt><dd>Periode minimal {{ $config['min_period_workdays'] }} hari kerja, minimal {{ $config['min_demand_events'] }} transaksi keluar, dan {{ $config['min_lead_time_samples'] }} data lead time (atau lead time standar)</dd>
                    <dt>Status hasil</dt><dd><x-review-badge status="incomplete" /> syarat data belum terpenuhi · <x-review-badge status="review" /> terhitung, menunggu verifikasi Admin · <x-review-badge status="verified" /> sudah diperiksa Admin</dd>
                    <dt>Hari kerja</dt><dd>{{ collect($config['workdays'])->map(fn ($d) => ['', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'][$d])->join(', ') }}</dd>
                </dl>
            </div>
        </section>
    </div>
    <div class="col-xl-5">
        <form class="card h-100" method="POST" action="{{ route('parameters.calculate') }}" novalidate>
            @csrf
            <div class="card-header"><h2>Hitung ulang</h2></div>
            <div class="card-body d-flex flex-column gap-3">
                <div class="row g-3">
                    <div class="col-6">
                        <label class="form-label" for="from">Periode dari</label>
                        <input class="form-control @error('from') is-invalid @enderror" id="from" name="from" type="date" value="{{ old('from', Format::date($defaultFrom, 'Y-m-d')) }}" required>
                        @error('from')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="to">sampai</label>
                        <input class="form-control @error('to') is-invalid @enderror" id="to" name="to" type="date" max="{{ now()->toDateString() }}" value="{{ old('to', Format::date($defaultTo, 'Y-m-d')) }}" required>
                        @error('to')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="note">{{ $summary['calculated'] }} dari {{ $summary['total'] }} spare part aktif sudah memiliki SS/ROP: {{ $summary['review'] }} Perlu Review, {{ $summary['verified'] }} Terverifikasi.</div>
                <div class="text-muted" style="font-size:12.5px">Terakhir dihitung: {{ Format::datetime($latest?->calculated_at, 'belum pernah') }}</div>
            </div>
            <div class="card-footer d-flex justify-content-end">
                <button class="btn btn-primary" type="submit">Hitung ulang semua</button>
            </div>
        </form>
    </div>
</div>

<section class="card mb-3">
    <div class="card-header">
        <h2>Hasil per spare part</h2>
        <form method="GET" class="d-flex gap-2 flex-wrap">
            <select class="form-select" name="status" aria-label="Filter status perhitungan" style="width:auto" onchange="this.form.submit()">
                <option value="">Semua status</option>
                @foreach (\App\Models\InventoryParameter::REVIEW_LABELS as $k => $label)<option value="{{ $k }}" @selected($filter === $k)>{{ $label }}</option>@endforeach
            </select>
            <input class="form-control" type="search" name="q" value="{{ request('q') }}" placeholder="Cari kode atau nama" aria-label="Cari spare part" style="width:220px">
        </form>
        @if (auth()->user()->isAdmin() && $summary['review'] > 0)
            <form method="POST" action="{{ route('parameters.verify-all') }}" onsubmit="return confirm('Verifikasi semua hasil Perlu Review yang memakai lead time aktual?')">
                @csrf<button class="btn btn-outline-success" type="submit">Verifikasi semua (lead time aktual)</button>
            </form>
        @endif
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Unique code</th><th>Nama</th><th class="num">Davg</th><th class="num">Dmax</th><th class="num">Lavg</th><th class="num">Lmax</th><th class="num">n keluar</th><th class="num">n lead time</th><th>Sumber LT</th><th class="num">SS</th><th class="num">ROP</th><th>Status hasil</th><th></th></tr></thead>
            <tbody>
            @forelse ($parts as $p)
                @php $ip = $p->inventoryParameter; @endphp
                <tr class="{{ $selected && $selected->id === $p->id ? 'row-selected' : '' }}">
                    <td class="mono"><a href="{{ route('spare-parts.show', $p->id) }}">{{ $p->unique_code }}</a></td>
                    <td>{{ $p->part_name }}</td>
                    <td class="num">{{ Format::num($ip?->average_daily_demand, 4) }}</td>
                    <td class="num">{{ Format::num($ip?->maximum_daily_demand, 4) }}</td>
                    <td class="num">{{ Format::num($ip?->average_lead_time, 2) }}</td>
                    <td class="num">{{ Format::num($ip?->maximum_lead_time, 2) }}</td>
                    <td class="num">{{ $ip?->demand_data_points ?? '—' }}</td>
                    <td class="num">{{ $ip?->lead_time_data_points ?? '—' }}</td>
                    <td>{{ ['actual' => 'Aktual', 'standard' => 'Standar'][$ip?->lead_time_source] ?? '—' }}</td>
                    <td class="num fw-semibold">{{ Format::num($ip?->safety_stock, 2) }}</td>
                    <td class="num fw-semibold">{{ Format::num($ip?->reorder_point, 2) }}</td>
                    <td><x-review-badge :status="$ip?->review_status" /></td>
                    <td class="num"><a class="btn btn-sm btn-outline-secondary" href="{{ request()->fullUrlWithQuery(['part' => $p->id]) }}#rincian">Rincian</a></td>
                </tr>
            @empty
                <tr class="empty-row"><td colspan="13">Belum ada spare part aktif.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @include('partials.pager', ['paginator' => $parts, 'label' => 'spare part'])
</section>

@if ($selected)
    @php $ip = $selected->inventoryParameter; @endphp
    <section class="card" id="rincian">
        <div class="card-header"><h2>Rincian perhitungan · {{ $selected->unique_code }} {{ $selected->part_name }}</h2>
            <span class="d-flex align-items-center gap-2" style="font-size:12.5px"><span class="text-muted">{{ $ip ? 'Periode '.Format::date($ip->period_start).' s.d. '.Format::date($ip->period_end) : '' }}</span> <x-review-badge :status="$ip?->review_status" /></span></div>
        <div class="card-body">
            @if ($ip && $ip->validation_notes)
                <ul class="validation-list mb-3">
                    @foreach ($ip->validation_notes as [$type, $text])
                        <li class="v-{{ $type }}">{{ $text }}</li>
                    @endforeach
                </ul>
            @endif
            @if ($ip && $ip->review_status === 'verified')
                <div class="note note-ok mb-3">Terverifikasi oleh {{ $ip->verifier?->name ?? '—' }} pada {{ Format::datetime($ip->verified_at) }}.</div>
            @elseif ($ip && $ip->review_status === 'review')
                <div class="note note-warn mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span>Hasil ini <b>Perlu Review</b>: periksa data pemakaian dan lead time di bawah sebelum dipakai sebagai acuan pemesanan.</span>
                    @if (auth()->user()->isAdmin())
                        <form method="POST" action="{{ route('parameters.verify', $selected) }}">@csrf<button class="btn btn-sm btn-success" type="submit">Verifikasi hasil ini</button></form>
                    @endif
                </div>
            @endif
            @if (! $ip)
                <div class="note">Spare part ini belum pernah dihitung. Tekan <b>Hitung ulang semua</b>.</div>
            @elseif (! $ip->isCalculated())
                <div class="note note-warn">
                    <b>Belum Lengkap.</b> Syarat data di atas belum terpenuhi sehingga SS dan ROP sengaja tidak diisi
                    agar tidak menampilkan angka yang tidak dapat dipertanggungjawabkan.
                </div>
            @else
                @php
                    $dmax = (float) $ip->maximum_daily_demand; $lmax = (float) $ip->maximum_lead_time;
                    $davg = (float) $ip->average_daily_demand; $lavg = (float) $ip->average_lead_time;
                @endphp
                <div class="row g-3">
                    <div class="col-lg-4">
                        <dl class="kv">
                            <dt>Davg</dt><dd>{{ Format::num($davg, 4) }} pcs/hari kerja</dd>
                            <dt>Dmax</dt><dd>{{ Format::num($dmax, 4) }} pcs/hari kerja</dd>
                            <dt>Lavg</dt><dd>{{ Format::num($lavg, 2) }} hari kerja</dd>
                            <dt>Lmax</dt><dd>{{ Format::num($lmax, 2) }} hari kerja</dd>
                            <dt>Sumber LT</dt><dd>{{ $ip->lead_time_source === 'standard' ? 'Lead time standar master' : 'Data penerimaan aktual' }}</dd>
                        </dl>
                    </div>
                    <div class="col-lg-5">
                        <div class="calc-box">
                            SS = ({{ Format::num($dmax, 4) }} × {{ Format::num($lmax, 2) }}) − ({{ Format::num($davg, 4) }} × {{ Format::num($lavg, 2) }})<br>
                            &nbsp;&nbsp;&nbsp;= {{ Format::num($dmax * $lmax, 2) }} − {{ Format::num($davg * $lavg, 2) }} = <b>{{ Format::num($ip->safety_stock, 2) }} pcs</b><br>
                            ROP = {{ Format::num($davg * $lavg, 2) }} + {{ Format::num($ip->safety_stock, 2) }} = <b>{{ Format::num($ip->reorder_point, 2) }} pcs</b>
                        </div>
                    </div>
                    <div class="col-lg-3" style="font-size:13px">
                        Stok saat ini <b>{{ $selected->current_stock }} {{ $selected->unit }}</b>
                        dibanding SS {{ Format::num($ip->safety_stock, 2) }} dan ROP {{ Format::num($ip->reorder_point, 2) }}:
                        <x-status-badge :status="$selected->stockStatus()" />
                        <div class="text-muted mt-2" style="font-size:12px">Critical bila stok ≤ SS, Warning bila SS &lt; stok ≤ ROP.</div>
                    </div>
                </div>
            @endif
        </div>
    </section>
@endif
@endsection
