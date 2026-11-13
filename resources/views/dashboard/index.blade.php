@extends('layouts.app')
@section('title', 'Dashboard')

@use('App\Support\Format')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb">Beranda</div>
        <h1>Dashboard</h1>
        <p class="page-sub">Fokus pada spare part yang stoknya habis dan yang hampir habis, agar segera dibuatkan permintaan pembelian.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a class="btn btn-outline-secondary" href="{{ route('outgoing.index') }}">Catat barang keluar</a>
        <a class="btn btn-primary" href="{{ route('incoming.index') }}">Catat barang masuk</a>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-6">
        <a class="text-decoration-none text-reset" href="{{ route('monitoring.index', ['status' => 'empty']) }}">
            <div class="card kpi kpi-red kpi-hero h-100">
                <div class="kpi-label">Stok kosong</div>
                <div class="kpi-value">{{ Format::num($stats['empty']) }} <span class="fs-6 fw-medium text-muted">spare part</span></div>
                <div class="kpi-note">stok = 0 · dari {{ Format::num($stats['types']) }} spare part aktif @if ($critical['empty'] > 0) · <b class="text-danger">{{ $critical['empty'] }} kritis tinggi</b>@endif</div>
            </div>
        </a>
    </div>
    <div class="col-md-6">
        <a class="text-decoration-none text-reset" href="{{ route('monitoring.index', ['status' => 'low']) }}">
            <div class="card kpi kpi-orange kpi-hero h-100">
                <div class="kpi-label">Hampir habis</div>
                <div class="kpi-value">{{ Format::num($stats['low']) }} <span class="fs-6 fw-medium text-muted">spare part</span></div>
                <div class="kpi-note">stok tinggal 1{{ $lowThreshold > 1 ? '–'.$lowThreshold : '' }} · peringatan sebelum habis @if ($critical['low'] > 0) · <b class="text-danger">{{ $critical['low'] }} kritis tinggi</b>@endif</div>
            </div>
        </a>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-xl-7">
        <section class="card h-100 card-alert-red">
            <div class="card-header"><h2>Stok kosong</h2><a href="{{ route('monitoring.index', ['status' => 'empty']) }}" style="font-size:13px">Lihat semua {{ Format::num($stats['empty']) }}</a></div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Unique code</th><th>Nama spare part</th><th>Kritis</th><th>Keluar terakhir</th><th class="num">Aksi</th></tr></thead>
                    <tbody>
                    @forelse ($emptyParts as $p)
                        <tr>
                            <td class="mono"><a href="{{ route('spare-parts.show', $p->id) }}">{{ $p->unique_code }}</a></td>
                            <td class="name-wrap">{{ $p->part_name }}</td>
                            <td><x-crit-badge :value="$p->criticality" /></td>
                            <td class="text-muted">{{ $p->last_out ? Format::date($p->last_out) : 'Belum pernah' }}</td>
                            <td class="num"><a class="btn btn-sm btn-outline-secondary" href="{{ route('incoming.index', ['part' => $p->id]) }}">Catat masuk</a></td>
                        </tr>
                    @empty
                        <tr class="empty-row"><td colspan="5">Tidak ada spare part dengan stok kosong.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer text-muted" style="font-size:12.5px">Diurutkan dari tingkat kritis tertinggi, lalu yang paling baru dipakai: part kritis yang sering keluar lalu habis paling mendesak dipesan.</div>
        </section>
    </div>
    <div class="col-xl-5">
        <section class="card h-100 card-alert-orange">
            <div class="card-header"><h2>Hampir habis</h2><a href="{{ route('monitoring.index', ['status' => 'low']) }}" style="font-size:13px">Lihat semua {{ Format::num($stats['low']) }}</a></div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Unique code</th><th>Nama spare part</th><th>Kritis</th><th class="num">Sisa stok</th></tr></thead>
                    <tbody>
                    @forelse ($lowParts as $p)
                        <tr>
                            <td class="mono"><a href="{{ route('spare-parts.show', $p->id) }}">{{ $p->unique_code }}</a></td>
                            <td class="wrap" style="min-width:140px">{{ $p->part_name }}</td>
                            <td><x-crit-badge :value="$p->criticality" /></td>
                            <td class="num fw-semibold text-warning-emphasis">{{ $p->current_stock }} {{ $p->unit }}</td>
                        </tr>
                    @empty
                        <tr class="empty-row"><td colspan="4">Tidak ada spare part yang hampir habis.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer text-muted" style="font-size:12.5px">Peringatan muncul bila stok tinggal {{ $lowThreshold }} atau kurang (belum 0).@if (auth()->user()->isAdmin()) Batas dapat diubah di <a href="{{ route('monitoring.index') }}">Monitoring</a>.@endif</div>
        </section>
    </div>
</div>

<div class="row g-3 mb-3 row-cols-2 row-cols-md-3 row-cols-xl-5">
    <div class="col"><a class="text-decoration-none text-reset" href="{{ route('monitoring.index', ['status' => 'reorder']) }}"><div class="card kpi kpi-amber h-100"><div class="kpi-label">Perlu reorder</div><div class="kpi-value">{{ $stats['reorder'] }}</div><div class="kpi-note">stok ≤ ROP</div></div></a></div>
    <div class="col"><a class="text-decoration-none text-reset" href="{{ route('monitoring.index', ['status' => 'safe']) }}"><div class="card kpi kpi-green h-100"><div class="kpi-label">Stok aman</div><div class="kpi-value">{{ $stats['safe'] }}</div><div class="kpi-note">stok &gt; ROP</div></div></a></div>
    <div class="col"><a class="text-decoration-none text-reset" href="{{ route('monitoring.index', ['status' => 'insufficient']) }}"><div class="card kpi kpi-gray h-100"><div class="kpi-label">Data belum mencukupi</div><div class="kpi-value">{{ $stats['insufficient'] }}</div><div class="kpi-note">SS/ROP belum dapat dihitung</div></div></a></div>
    <div class="col"><div class="card kpi h-100"><div class="kpi-label">Total stok</div><div class="kpi-value">{{ Format::num($stats['total_stock']) }} <span class="fs-6 fw-medium text-muted">pcs</span></div><div class="kpi-note">{{ Format::num($stats['types']) }} spare part aktif</div></div></div>
    <div class="col"><div class="card kpi h-100"><div class="kpi-label">Nilai persediaan</div><div class="kpi-value" style="font-size:1.35rem">{{ Format::rupiah($stats['value']) }}</div><div class="kpi-note">stok × harga · {{ Format::num($stats['priced']) }} dari {{ Format::num($stats['types']) }} part sudah berharga</div></div></div>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <section class="card h-100">
            <div class="card-header"><h2>Barang masuk per bulan</h2><span class="text-muted" style="font-size:12.5px">6 bulan terakhir · pcs</span></div>
            <div class="card-body"><div class="chart-box"><canvas id="chartIn" aria-label="Grafik barang masuk per bulan" role="img"></canvas></div></div>
        </section>
    </div>
    <div class="col-lg-6">
        <section class="card h-100">
            <div class="card-header"><h2>Barang keluar per bulan</h2><span class="text-muted" style="font-size:12.5px">6 bulan terakhir · pcs</span></div>
            <div class="card-body"><div class="chart-box"><canvas id="chartOut" aria-label="Grafik barang keluar per bulan" role="img"></canvas></div></div>
        </section>
    </div>
</div>

<div class="row g-3">
    <div class="col-xl-6">
        <section class="card h-100">
            <div class="card-header"><h2>Pemakaian terbanyak</h2><a href="{{ route('reports.index', ['type' => 'top_usage', 'from' => now()->subMonths(3)->toDateString(), 'to' => now()->toDateString()]) }}" style="font-size:13px">3 bulan terakhir · laporan lengkap</a></div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Unique code</th><th>Nama spare part</th><th class="num">Keluar</th><th class="num">Stok</th></tr></thead>
                    <tbody>
                    @forelse ($topUsage as $p)
                        <tr>
                            <td class="mono"><a href="{{ route('spare-parts.show', $p) }}">{{ $p->unique_code }}</a></td>
                            <td class="name-wrap">{{ $p->part_name }}</td>
                            <td class="num"><span class="fw-semibold">{{ Format::num($p->total_out) }} {{ $p->unit }}</span><div class="text-muted" style="font-size:12px">{{ $p->events }} kali</div></td>
                            <td class="num"><x-status-badge :status="$p->stock_status" :label="$p->current_stock.' '.$p->unit" /></td>
                        </tr>
                    @empty
                        <tr class="empty-row"><td colspan="4">Belum ada barang keluar dalam 3 bulan terakhir.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
    <div class="col-xl-6">
        <section class="card h-100">
            <div class="card-header"><h2>Transaksi terbaru</h2><a href="{{ route('history.index') }}" style="font-size:13px">Riwayat lengkap</a></div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Tanggal</th><th>No. transaksi</th><th>Spare part</th><th>Jenis</th><th class="num">Qty</th></tr></thead>
                    <tbody>
                    @forelse ($recent as $m)
                        <tr>
                            <td>{{ Format::date($m->movement_date) }}</td>
                            <td class="mono">{{ $m->reference_code }}</td>
                            <td class="mono"><a href="{{ route('spare-parts.show', $m->spare_part_id) }}">{{ $m->sparePart->unique_code }}</a></td>
                            <td><x-status-badge :status="$m->transaction_type" /></td>
                            <td class="num">{{ $m->isDecrease() ? '−' : '+' }}{{ $m->quantity }}</td>
                        </tr>
                    @empty
                        <tr class="empty-row"><td colspan="5">Belum ada transaksi.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
<script>
    (function () {
        const labels = @json($chart['labels']);
        Chart.defaults.font.family = "'IBM Plex Sans', system-ui, sans-serif";
        Chart.defaults.color = '#5B6576';
        const opts = {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false }, tooltip: { callbacks: { label: (c) => c.parsed.y + ' pcs' } } },
            scales: {
                x: { grid: { display: false } },
                y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#EDF0F4' } }
            }
        };
        new Chart(document.getElementById('chartIn'), { type: 'bar', data: { labels, datasets: [{ data: @json($chart['incoming']), backgroundColor: '#1E3A66', borderRadius: 2, maxBarThickness: 36 }] }, options: opts });
        new Chart(document.getElementById('chartOut'), { type: 'bar', data: { labels, datasets: [{ data: @json($chart['outgoing']), backgroundColor: '#D9971A', borderRadius: 2, maxBarThickness: 36 }] }, options: opts });
    })();
</script>
@endpush
