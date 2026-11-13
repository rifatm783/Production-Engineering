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
                    <dt>Lavg / Lmax</dt><dd>Rata-rata / terlama lead time dari barang masuk yang mencatat lead time (hari kerja)</dd>
                    <dt>Syarat data</dt><dd>Minimal {{ $config['min_demand_events'] }} transaksi keluar dan {{ $config['min_lead_time_samples'] }} data lead time dalam periode</dd>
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
                <div class="note">{{ $summary['calculated'] }} dari {{ $summary['total'] }} spare part aktif sudah memiliki SS/ROP.</div>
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
                <option value="">Semua</option>
                <option value="calculated" @selected($filter === 'calculated')>Terhitung</option>
                <option value="insufficient" @selected($filter === 'insufficient')>Data belum mencukupi</option>
            </select>
            <input class="form-control" type="search" name="q" value="{{ request('q') }}" placeholder="Cari kode atau nama" aria-label="Cari spare part" style="width:220px">
        </form>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Unique code</th><th>Nama</th><th class="num">Davg</th><th class="num">Dmax</th><th class="num">Lavg</th><th class="num">Lmax</th><th class="num">n keluar</th><th class="num">n lead time</th><th class="num">SS</th><th class="num">ROP</th><th>Status</th><th></th></tr></thead>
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
                    <td class="num fw-semibold">{{ Format::num($ip?->safety_stock, 2) }}</td>
                    <td class="num fw-semibold">{{ Format::num($ip?->reorder_point, 2) }}</td>
                    <td>
                        @if ($ip)
                            <x-status-badge :status="$ip->calculation_status" />
                        @else
                            <x-status-badge status="insufficient" label="Belum dihitung" />
                        @endif
                    </td>
                    <td class="num"><a class="btn btn-sm btn-outline-secondary" href="{{ request()->fullUrlWithQuery(['part' => $p->id]) }}#rincian">Rincian</a></td>
                </tr>
            @empty
                <tr class="empty-row"><td colspan="12">Belum ada spare part aktif.</td></tr>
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
            <span class="text-muted" style="font-size:12.5px">{{ $ip ? 'Periode '.Format::date($ip->period_start).' s.d. '.Format::date($ip->period_end) : '' }}</span></div>
        <div class="card-body">
            @if (! $ip)
                <div class="note">Spare part ini belum pernah dihitung. Tekan <b>Hitung ulang semua</b>.</div>
            @elseif (! $ip->isCalculated())
                <div class="note note-warn">
                    <b>Data belum mencukupi untuk perhitungan.</b>
                    Tercatat {{ $ip->demand_data_points }} transaksi keluar (minimal {{ $config['min_demand_events'] }})
                    dan {{ $ip->lead_time_data_points }} data lead time (minimal {{ $config['min_lead_time_samples'] }}) pada periode ini.
                    SS dan ROP sengaja tidak diisi agar tidak menampilkan angka yang tidak dapat dipertanggungjawabkan.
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
                        {{ $selected->current_stock <= (float) $ip->reorder_point ? '≤' : '>' }} ROP {{ Format::num($ip->reorder_point, 2) }}:
                        <x-status-badge :status="$selected->stockStatus()" />
                    </div>
                </div>
            @endif
        </div>
    </section>
@endif
@endsection
