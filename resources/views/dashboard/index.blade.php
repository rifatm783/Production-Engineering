@extends('layouts.app')
@section('title', 'Dashboard')

@use('App\Support\Format')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb">Beranda</div>
        <h1>Dashboard</h1>
        <p class="page-sub">Kondisi persediaan saat ini, dihitung dari stok awal dan seluruh transaksi yang tercatat.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a class="btn btn-outline-secondary" href="{{ route('outgoing.index') }}">Catat barang keluar</a>
        <a class="btn btn-primary" href="{{ route('incoming.index') }}">Catat barang masuk</a>
    </div>
</div>

<div class="row g-3 mb-3 row-cols-2 row-cols-md-3 row-cols-xl-6">
    <div class="col"><div class="card kpi"><div class="kpi-label">Jenis spare part aktif</div><div class="kpi-value">{{ Format::num($stats['types']) }}</div><div class="kpi-note">terdaftar di master data</div></div></div>
    <div class="col"><div class="card kpi"><div class="kpi-label">Total stok</div><div class="kpi-value">{{ Format::num($stats['total_stock']) }} <span class="fs-6 fw-medium text-muted">pcs</span></div><div class="kpi-note">seluruh spare part aktif</div></div></div>
    <div class="col"><a class="text-decoration-none text-reset" href="{{ route('monitoring.index', ['status' => 'empty']) }}"><div class="card kpi kpi-red"><div class="kpi-label">Stok kosong</div><div class="kpi-value">{{ $stats['empty'] }}</div><div class="kpi-note">stok = 0</div></div></a></div>
    <div class="col"><a class="text-decoration-none text-reset" href="{{ route('monitoring.index', ['status' => 'reorder']) }}"><div class="card kpi kpi-amber"><div class="kpi-label">Perlu reorder</div><div class="kpi-value">{{ $stats['reorder'] }}</div><div class="kpi-note">0 &lt; stok ≤ ROP</div></div></a></div>
    <div class="col"><a class="text-decoration-none text-reset" href="{{ route('monitoring.index', ['status' => 'safe']) }}"><div class="card kpi kpi-green"><div class="kpi-label">Stok aman</div><div class="kpi-value">{{ $stats['safe'] }}</div><div class="kpi-note">stok &gt; ROP</div></div></a></div>
    <div class="col"><a class="text-decoration-none text-reset" href="{{ route('monitoring.index', ['status' => 'insufficient']) }}"><div class="card kpi kpi-gray"><div class="kpi-label">Data belum mencukupi</div><div class="kpi-value">{{ $stats['insufficient'] }}</div><div class="kpi-note">SS/ROP belum dapat dihitung</div></div></a></div>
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
            <div class="card-header"><h2>Perlu pemesanan</h2><a href="{{ route('notifications.index') }}" style="font-size:13px">Lihat semua</a></div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Unique code</th><th>Nama</th><th class="num">Stok</th><th class="num">ROP</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse ($needOrder as $p)
                        <tr>
                            <td class="mono">{{ $p->unique_code }}</td>
                            <td class="wrap" style="min-width:160px">{{ $p->part_name }}</td>
                            <td class="num fw-semibold">{{ $p->current_stock }}</td>
                            <td class="num">{{ Format::num($p->reorder_point, 2) }}</td>
                            <td><x-status-badge :status="$p->stock_status" /></td>
                        </tr>
                    @empty
                        <tr class="empty-row"><td colspan="5">Tidak ada spare part yang perlu dipesan.</td></tr>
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
                            <td class="mono">{{ $m->sparePart->unique_code }}</td>
                            <td><x-status-badge :status="$m->transaction_type" /></td>
                            <td class="num">{{ $m->transaction_type === 'out' ? '−' : '+' }}{{ $m->quantity }}</td>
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
