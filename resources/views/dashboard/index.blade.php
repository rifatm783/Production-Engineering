@extends('layouts.app')
@section('title', 'Dashboard')

@use('App\Support\Format')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb">Beranda</div>
        <h1>Dashboard</h1>
        <p class="page-sub">Kondisi stok berdasarkan Safety Stock dan ROP, criticality, serta pengadaan yang masih berjalan.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a class="btn btn-outline-secondary" href="{{ route('outgoing.index') }}">Catat barang keluar</a>
        <a class="btn btn-primary" href="{{ route('incoming.index') }}">Catat barang masuk</a>
    </div>
</div>

@php
    $kpi = [
        ['', 'Total spare part', $stats['types'], 'spare part aktif', ''],
        ['safe', 'Stok aman', $stats['safe'], 'stok > ROP', 'kpi-green'],
        ['reorder', 'Warning', $stats['reorder'], 'SS < stok ≤ ROP', 'kpi-amber'],
        ['critical', 'Critical', $stats['critical'], '0 < stok ≤ Safety Stock', 'kpi-orange'],
        ['empty', 'Stock Out', $stats['empty'], 'stok = 0', 'kpi-red'],
    ];
@endphp
<div class="row g-3 mb-3 row-cols-2 row-cols-md-3 row-cols-xl-5">
    @foreach ($kpi as [$key, $label, $value, $note, $cls])
        <div class="col"><a class="text-decoration-none text-reset" href="{{ route('monitoring.index', array_filter(['status' => $key])) }}">
            <div class="card kpi kpi-hero {{ $cls }} h-100"><div class="kpi-label">{{ $label }}</div><div class="kpi-value">{{ Format::num($value) }}</div><div class="kpi-note">{{ $note }}</div></div>
        </a></div>
    @endforeach
</div>

<div class="row g-3 mb-3 row-cols-1 row-cols-md-2 row-cols-xl-4">
    <div class="col"><a class="text-decoration-none text-reset" href="{{ route('monitoring.index', ['crit' => 'A']) }}"><div class="card kpi h-100">
        <div class="kpi-label">Criticality <x-crit-badge value="A" /></div>
        <div class="kpi-value">{{ Format::num($stats['crit_a']) }} <span class="fs-6 fw-medium text-muted">spare part</span></div>
        <div class="kpi-note">{{ $stats['crit_a_alert'] }} sedang Stock Out/Critical/Warning · {{ Format::num($stats['crit_none']) }} belum dinilai</div></div></a></div>
    <div class="col"><a class="text-decoration-none text-reset" href="{{ route('procurements.index') }}"><div class="card kpi h-100">
        <div class="kpi-label">PR / PO belum selesai</div>
        <div class="kpi-value">{{ Format::num($stats['proc_open']) }}</div>
        <div class="kpi-note">PR {{ (int) ($stats['proc_by_status']['pr'] ?? 0) }} · PO {{ (int) ($stats['proc_by_status']['po'] ?? 0) }} · Delivery {{ (int) ($stats['proc_by_status']['delivery'] ?? 0) }}</div></div></a></div>
    <div class="col"><a class="text-decoration-none text-reset" href="{{ route('notifications.index', ['priority' => 1]) }}"><div class="card kpi kpi-red h-100">
        <div class="kpi-label">Alert prioritas P1</div>
        <div class="kpi-value">{{ Format::num($stats['alerts_p1']) }}</div>
        <div class="kpi-note">mendesak, belum Resolved</div></div></a></div>
    <div class="col"><div class="card kpi h-100">
        <div class="kpi-label">Nilai persediaan</div>
        <div class="kpi-value" style="font-size:1.35rem">{{ Format::rupiah($stats['value']) }}</div>
        <div class="kpi-note">{{ Format::num($stats['priced']) }} dari {{ Format::num($stats['types']) }} part sudah berharga · total {{ Format::num($stats['total_stock']) }} pcs</div></div></div>
</div>

<section class="card mb-3 {{ $dieAlerts->contains(fn ($d) => $d->status() === \App\Models\DieMaster::ST_OVERDUE) ? 'card-alert-red' : ($dieAlerts->isNotEmpty() ? 'card-alert-orange' : '') }}">
    <div class="card-header">
        <h2>Die yang harus preventive</h2>
        <a href="{{ route('dies.index') }}" style="font-size:13px">{{ $dieAlerts->count() }} dari {{ $dieCount }} die aktif · semua die</a>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Die no.</th><th>Customer / produk</th><th class="num">Running / Target</th><th class="num">Sisa shot</th><th>Status</th><th>Sparepart</th></tr></thead>
            <tbody>
            @forelse ($dieAlerts->take(10) as $d)
                <tr>
                    <td class="mono"><a href="{{ route('dies.show', $d) }}">{{ $d->die_number }}</a></td>
                    <td class="name-wrap" style="font-size:12.5px">{{ $d->customer ?? '—' }}<div class="text-muted">{{ $d->product_name ?? '' }}</div></td>
                    <td class="num"><b>{{ Format::num($d->running_shot) }}</b> / {{ Format::num($d->target()) }}</td>
                    <td class="num">@if ($d->remaining() !== null)<span @class(['text-danger fw-semibold' => $d->remaining() < 0])>{{ $d->remaining() < 0 ? '−' : '' }}{{ Format::num(abs($d->remaining())) }}</span>@else — @endif</td>
                    <td><x-die-badge :die="$d" />@if ($d->maintenance_date_in)<div class="text-muted" style="font-size:12px">masuk {{ Format::date($d->maintenance_date_in) }}</div>@endif</td>
                    <td><a class="text-decoration-none" href="{{ route('dies.show', $d) }}#sparepart"><x-die-spare-badge :die="$d" /></a></td>
                </tr>
            @empty
                <tr class="empty-row"><td colspan="6">@if ($dieCount === 0)Belum ada data die. Isi lewat menu <b>Preventive Die</b>.@else Tidak ada die yang waktunya preventive.@endif</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer text-muted" style="font-size:12.5px">Waktunya preventive: Running ≥ Target − toleransi. Lewat batas: Running &gt; Target + toleransi. Target = After + Std Shot. Sparepart tersedia = semua sparepart die stoknya ≥ 1.</div>
</section>

<div class="row g-3 mb-3">
    <div class="col-xl-4">
        <section class="card h-100">
            <div class="card-header"><h2>Distribusi kondisi stok</h2><span class="text-muted" style="font-size:12.5px">{{ Format::num($stats['types']) }} part aktif</span></div>
            <div class="card-body"><div class="chart-box" style="height:260px"><canvas id="chartDist" aria-label="Grafik distribusi kondisi stok" role="img"></canvas></div></div>
            <div class="card-footer text-muted" style="font-size:12.5px">Belum dapat dinilai: {{ Format::num($stats['insufficient']) }} part (stok ada, SS/ROP belum lengkap).</div>
        </section>
    </div>
    <div class="col-xl-8">
        <section class="card h-100">
            <div class="card-header"><h2>Critical &amp; Warning</h2><a href="{{ route('notifications.index') }}" style="font-size:13px">Notifikasi reorder</a></div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Prioritas</th><th>Unique code</th><th>Nama spare part</th><th>Crit.</th><th class="num">Stok / SS / ROP</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse ($atRisk as $p)
                        <tr>
                            <td><span class="badge-st prio-{{ $p->priority }}">{{ \App\Models\SparePart::PRIORITY_LABELS[$p->priority] }}</span></td>
                            <td class="mono"><a href="{{ route('spare-parts.show', $p->id) }}">{{ $p->unique_code }}</a></td>
                            <td class="name-wrap">{{ $p->part_name }}</td>
                            <td><x-crit-badge :value="$p->criticality" /></td>
                            <td class="num"><b>{{ $p->current_stock }}</b> / {{ Format::num($p->safety_stock, 1) }} / {{ Format::num($p->reorder_point, 1) }}</td>
                            <td><x-status-badge :status="$p->stock_status" /></td>
                        </tr>
                    @empty
                        <tr class="empty-row"><td colspan="6">Tidak ada spare part berstatus Critical atau Warning. Status ini memerlukan SS/ROP yang sudah terhitung.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-xl-7">
        <section class="card h-100 card-alert-red">
            <div class="card-header"><h2>Stock Out · pernah tersedia</h2><a href="{{ route('monitoring.index', ['status' => 'empty']) }}" style="font-size:13px">{{ Format::num($stats['empty_ever']) }} part</a></div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Unique code</th><th>Nama spare part</th><th>Crit.</th><th>Keluar terakhir</th><th class="num">Aksi</th></tr></thead>
                    <tbody>
                    @forelse ($emptyEver as $p)
                        <tr>
                            <td class="mono"><a href="{{ route('spare-parts.show', $p->id) }}">{{ $p->unique_code }}</a></td>
                            <td class="name-wrap">{{ $p->part_name }}</td>
                            <td><x-crit-badge :value="$p->criticality" /></td>
                            <td class="text-muted">{{ $p->last_out ? Format::date($p->last_out) : '—' }}</td>
                            <td class="num"><a class="btn btn-sm btn-outline-secondary" href="{{ route('incoming.index', ['part' => $p->id]) }}">Catat masuk</a></td>
                        </tr>
                    @empty
                        <tr class="empty-row"><td colspan="5">Tidak ada part yang habis setelah sebelumnya tersedia.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer text-muted" style="font-size:12.5px">Part yang dulu ada stoknya lalu habis karena dipakai. Urut Criticality A → C, lalu yang paling baru dipakai.</div>
        </section>
    </div>
    <div class="col-xl-5">
        <section class="card h-100">
            <div class="card-header"><h2>Stock Out · belum pernah ada stok</h2><span class="text-muted" style="font-size:13px">{{ Format::num($stats['empty_never']) }} part</span></div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Unique code</th><th>Nama spare part</th><th>Crit.</th></tr></thead>
                    <tbody>
                    @forelse ($emptyNever as $p)
                        <tr>
                            <td class="mono"><a href="{{ route('spare-parts.show', $p->id) }}">{{ $p->unique_code }}</a></td>
                            <td class="name-wrap">{{ $p->part_name }}</td>
                            <td><x-crit-badge :value="$p->criticality" /></td>
                        </tr>
                    @empty
                        <tr class="empty-row"><td colspan="3">Tidak ada.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer text-muted" style="font-size:12.5px">Terdaftar di master tetapi saldonya selalu 0 (belum pernah diterima). Periksa apakah masih dibutuhkan.</div>
        </section>
    </div>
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
        const dist = @json($chart['distribution']);
        new Chart(document.getElementById('chartDist'), {
            type: 'doughnut',
            data: { labels: dist.labels, datasets: [{ data: dist.values, backgroundColor: ['#2E8B57', '#D9971A', '#E0701A', '#7F1D1D', '#A9B1BD'], borderWidth: 1 }] },
            options: { responsive: true, maintainAspectRatio: false, cutout: '58%',
                plugins: { legend: { position: 'right', labels: { boxWidth: 12, font: { size: 12 } } },
                    tooltip: { callbacks: { label: (c) => c.label + ': ' + c.parsed + ' part' } } } },
        });
        new Chart(document.getElementById('chartOut'), { type: 'bar', data: { labels, datasets: [{ data: @json($chart['outgoing']), backgroundColor: '#D9971A', borderRadius: 2, maxBarThickness: 36 }] }, options: opts });
    })();
</script>
@endpush
