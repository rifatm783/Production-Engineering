@extends('layouts.app')
@section('title', $part->unique_code)
@use('App\Support\Format')
@use('App\Models\StockMovement')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb"><a href="{{ route('spare-parts.index') }}">Master Spare Part</a> / Rincian</div>
        <h1>{{ $part->unique_code }} · {{ $part->part_name }}</h1>
        <p class="page-sub">Part code <span class="mono">{{ $part->part_code }}</span> · Die {{ $part->die_number ?? '—' }} · Customer {{ $part->customer ?? '—' }}
            · Supplier {{ $part->supplier ?? '—' }} · Lead time standar {{ $part->standard_lead_time ? $part->standard_lead_time.' hari kerja' : '—' }}
            @unless ($part->isActive()) · <span class="badge-st st-inactive">Nonaktif</span>@endunless</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a class="btn btn-outline-secondary" href="{{ route('spare-parts.edit', $part->id) }}">Edit</a>
        <a class="btn btn-outline-secondary" href="{{ route('assessments.create', $part->id) }}">Criticality Assessment</a>
        <a class="btn btn-outline-secondary" href="{{ route('opname.index', ['part' => $part->id]) }}">Opname</a>
        <a class="btn btn-outline-secondary" href="{{ route('outgoing.index', ['part' => $part->id]) }}">Catat keluar</a>
        <a class="btn btn-primary" href="{{ route('incoming.index', ['part' => $part->id]) }}">Catat masuk</a>
    </div>
</div>

<div class="row g-3 mb-3 row-cols-2 row-cols-md-3 row-cols-xl-6">
    <div class="col"><div class="card kpi h-100"><div class="kpi-label">Criticality</div><div class="kpi-value"><x-crit-badge :value="$part->criticality" style="font-size:1.3rem;padding:2px 12px" /></div><div class="kpi-note">{{ $assessment ? 'skor '.$assessment->total_score.'/25 · '.Format::date($assessment->created_at) : ($part->criticality ? 'diisi langsung, belum dinilai' : 'belum ditentukan') }}</div></div></div>
    <div class="col"><div class="card kpi h-100"><div class="kpi-label">Pengadaan</div><div class="kpi-value" style="font-size:1.1rem;padding-top:6px"><x-procurement-badge :procurement="$procurement" /></div><div class="kpi-note">@if ($procurement){{ $procurement->po_number ? 'PO '.$procurement->po_number : ($procurement->pr_number ? 'PR '.$procurement->pr_number : '') }} @if ($procurement->quantity) · {{ $procurement->quantity }} {{ $part->unit }}@endif @else <a href="{{ route('procurements.index', ['part' => $part->id]) }}">Buat PR</a>@endif</div></div></div>
    <div class="col"><div class="card kpi"><div class="kpi-label">Stok saat ini</div><div class="kpi-value">{{ Format::num($part->current_stock) }} <span class="fs-6 fw-medium text-muted">{{ $part->unit }}</span></div><div class="kpi-note"><x-status-badge :status="$part->stock_status" /></div></div></div>
    <div class="col"><div class="card kpi"><div class="kpi-label">Reorder point</div><div class="kpi-value">{{ $part->reorder_point !== null ? Format::num($part->reorder_point, 2) : '—' }}</div><div class="kpi-note">pesan ulang bila stok ≤ ROP</div></div></div>
    <div class="col"><div class="card kpi"><div class="kpi-label">Safety stock</div><div class="kpi-value">{{ $part->safety_stock !== null ? Format::num($part->safety_stock, 2) : '—' }}</div><div class="kpi-note"><x-review-badge :status="$param?->review_status" /></div></div></div>
    <div class="col"><div class="card kpi"><div class="kpi-label">Harga satuan</div><div class="kpi-value" style="font-size:1.35rem">{{ Format::rupiah($part->unit_price) }}</div><div class="kpi-note">{{ $part->unit_price !== null ? 'nilai stok '.Format::rupiah($part->current_stock * (float) $part->unit_price) : 'belum diisi · ubah lewat Edit' }}</div></div></div>
</div>

@if ($part->calculation_status !== 'calculated')
    <div class="note note-warn mb-3">SS/ROP belum dapat dihitung (Belum Lengkap): tercatat {{ $totals['out_events'] }} kali barang keluar dan {{ $totals['lead_times'] }} data lead time aktual.
        Minimal {{ config('inventory.min_demand_events') }} kali keluar dan {{ config('inventory.min_lead_time_samples') }} data lead time (atau isi lead time standar di master) dalam periode perhitungan.</div>
@endif

<div class="row g-3 mb-3">
    <div class="col-lg-8">
        <section class="card h-100">
            <div class="card-header"><h2>Masuk & keluar per bulan</h2><span class="text-muted" style="font-size:12.5px">12 bulan terakhir · {{ $part->unit }}</span></div>
            <div class="card-body"><div class="chart-box"><canvas id="chartPart" aria-label="Grafik barang masuk dan keluar per bulan" role="img"></canvas></div></div>
        </section>
    </div>
    <div class="col-lg-4">
        <section class="card h-100">
            <div class="card-header"><h2>Ringkasan transaksi</h2></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>Stok awal</dt><dd>{{ Format::num($part->initial_stock) }} {{ $part->unit }}</dd>
                    <dt>Total masuk</dt><dd>{{ Format::num($totals['in']) }} {{ $part->unit }}</dd>
                    <dt>Total keluar</dt><dd>{{ Format::num($totals['out']) }} {{ $part->unit }} ({{ $totals['out_events'] }} kali)</dd>
                    <dt>Masuk terakhir</dt><dd>{{ $totals['last_in'] ? Format::date($totals['last_in']) : '—' }}</dd>
                    <dt>Keluar terakhir</dt><dd>{{ $totals['last_out'] ? Format::date($totals['last_out']) : '—' }}</dd>
                    <dt>Data lead time</dt><dd>{{ $totals['lead_times'] }} kali</dd>
                    @if ($param && $param->calculation_status === 'calculated')
                        <dt>Davg / Dmax</dt><dd>{{ Format::num($param->average_daily_demand, 4) }} / {{ Format::num($param->maximum_daily_demand, 4) }} per hari kerja</dd>
                        <dt>Lavg / Lmax</dt><dd>{{ Format::num($param->average_lead_time, 2) }} / {{ Format::num($param->maximum_lead_time, 2) }} hari kerja</dd>
                    @endif
                </dl>
                <a class="d-inline-block mt-3" style="font-size:13px" href="{{ route('parameters.index', ['q' => $part->unique_code, 'part' => $part->id]) }}#rincian">Lihat rincian perhitungan SS/ROP</a>
            </div>
        </section>
    </div>
</div>

<section class="card">
    <div class="card-header"><h2>Kartu stok terakhir</h2><a href="{{ route('history.index', ['code' => $part->unique_code]) }}" style="font-size:13px">Semua {{ $movementCount }} catatan</a></div>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>No. transaksi</th><th>Tanggal</th><th>Jenis</th><th class="num">Qty</th><th class="num">Stok sebelum</th><th class="num">Stok sesudah</th><th>Pengguna</th></tr></thead>
            <tbody>
            @forelse ($movements as $m)
                <tr>
                    <td class="mono">{{ $m->reference_code }}</td>
                    <td>{{ Format::date($m->movement_date) }}</td>
                    <td><x-status-badge :status="$m->transaction_type" /></td>
                    <td class="num fw-semibold">{{ $m->isDecrease() ? '−' : '+' }}{{ $m->quantity }}</td>
                    <td class="num">{{ $m->stock_before }}</td>
                    <td class="num">{{ $m->stock_after }}</td>
                    <td>{{ $m->user->name }}</td>
                </tr>
            @empty
                <tr class="empty-row"><td colspan="7">Belum ada pergerakan stok.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection

@push('scripts')
<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
<script>
    (function () {
        Chart.defaults.font.family = "'IBM Plex Sans', system-ui, sans-serif";
        Chart.defaults.color = '#5B6576';
        new Chart(document.getElementById('chartPart'), {
            type: 'bar',
            data: {
                labels: @json($chart['labels']),
                datasets: [
                    { label: 'Masuk', data: @json($chart['incoming']), backgroundColor: '#1E3A66', borderRadius: 2, maxBarThickness: 22 },
                    { label: 'Keluar', data: @json($chart['outgoing']), backgroundColor: '#D9971A', borderRadius: 2, maxBarThickness: 22 },
                ],
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom', labels: { boxWidth: 12 } } },
                scales: { x: { grid: { display: false } }, y: { beginAtZero: true, ticks: { precision: 0 } } },
            },
        });
    })();
</script>
@endpush
