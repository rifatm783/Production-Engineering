@extends('layouts.app')
@section('title', 'Notifikasi Reorder')
@use('App\Support\Format')
@use('App\Models\SparePart')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb">Pengendalian</div>
        <h1>Notifikasi Reorder</h1>
        <p class="page-sub">Alert muncul otomatis saat stok Stock Out (0), Critical (≤ Safety Stock), atau Warning (≤ ROP). Prioritas menggabungkan status stok dengan Criticality A/B/C. Tindak lanjuti dengan Acknowledged, perbarui status pengadaan, lalu Resolved.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a class="btn btn-outline-secondary" href="{{ route('reports.export', ['format' => 'excel', 'type' => 'empty']) }}">Export Stock Out</a>
        <a class="btn btn-outline-secondary" href="{{ route('reports.export', ['format' => 'excel', 'type' => 'below_rop']) }}">Export Warning &amp; Critical</a>
        <a class="btn btn-outline-secondary" href="{{ route('procurements.index') }}">Daftar pengadaan</a>
    </div>
</div>

@if ($errors->any())<div class="alert alert-danger" role="alert">Belum disimpan: {{ $errors->first() }}</div>@endif

<div class="row g-3 mb-3 row-cols-2 row-cols-md-3 row-cols-xl-6">
    @foreach ([1, 2, 3] as $p)
        <div class="col"><a class="text-decoration-none text-reset" href="{{ route('notifications.index', ['priority' => $p]) }}"><div class="card kpi h-100"><div class="kpi-label"><span class="badge-st prio-{{ $p }}">{{ SparePart::PRIORITY_LABELS[$p] }}</span></div><div class="kpi-value">{{ (int) ($prioCounts[$p] ?? 0) }}</div><div class="kpi-note">alert terbuka</div></div></a></div>
    @endforeach
    <div class="col"><div class="card kpi h-100"><div class="kpi-label">Baru</div><div class="kpi-value">{{ $counts['new'] }}</div><div class="kpi-note">belum di-acknowledge</div></div></div>
    <div class="col"><div class="card kpi h-100"><div class="kpi-label">Acknowledged</div><div class="kpi-value">{{ $counts['acknowledged'] }}</div><div class="kpi-note">sedang ditindaklanjuti</div></div></div>
    <div class="col"><div class="card kpi h-100"><div class="kpi-label">Prioritas</div><div class="kpi-note mt-1" style="font-size:11.5px;line-height:1.5">A: Stock Out/Critical = P1, Warning = P2<br>B: Stock Out = P1, Critical = P2, Warning = P3<br>C/–: Stock Out = P2, lainnya P3</div></div></div>
</div>

<section class="card">
    <nav class="tabs" aria-label="Status alert">
        @foreach (['open' => 'Terbuka', 'new' => 'Baru', 'acknowledged' => 'Acknowledged', 'resolved' => 'Resolved'] as $k => $l)
            <a href="{{ route('notifications.index', array_filter(['state' => $k === 'open' ? null : $k, 'q' => request('q'), 'crit' => request('crit')])) }}" class="{{ $state === $k ? 'active' : '' }}">{{ $l }}@if ($k === 'new') <span class="n">{{ $counts['new'] }}</span>@elseif ($k === 'acknowledged') <span class="n">{{ $counts['acknowledged'] }}</span>@endif</a>
        @endforeach
    </nav>
    <form class="filters" method="GET">
        @if ($state !== 'open')<input type="hidden" name="state" value="{{ $state }}">@endif
        <div class="grow"><label class="form-label" for="q">Cari</label><input class="form-control" id="q" name="q" type="search" value="{{ request('q') }}" maxlength="100" placeholder="Unique code, part code, atau nama"></div>
        <div>
            <label class="form-label" for="status">Status stok</label>
            <select class="form-select" id="status" name="status"><option value="">Semua</option>
                @foreach (SparePart::ALERT_STATUSES as $s)<option value="{{ $s }}" @selected($level === $s)>{{ SparePart::STOCK_LABELS[$s] }} ({{ $counts[$s] }})</option>@endforeach
            </select>
        </div>
        <div>
            <label class="form-label" for="crit">Criticality</label>
            <select class="form-select" id="crit" name="crit"><option value="">Semua</option>
                @foreach (SparePart::CRITICALITY_LABELS as $k => $label)<option value="{{ $k }}" @selected(request('crit') === $k)>{{ $label }}</option>@endforeach
                <option value="none" @selected(request('crit') === 'none')>Belum ditentukan</option>
            </select>
        </div>
        <div>
            <label class="form-label" for="priority">Prioritas</label>
            <select class="form-select" id="priority" name="priority"><option value="">Semua</option>
                @foreach (SparePart::PRIORITY_LABELS as $k => $label)<option value="{{ $k }}" @selected((int) request('priority') === $k)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div class="actions"><button class="btn btn-primary" type="submit">Terapkan</button><a class="btn btn-outline-secondary" href="{{ route('notifications.index') }}">Reset</a></div>
    </form>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Prioritas</th><th>Status stok</th><th>Crit.</th><th>Spare part</th><th class="num">Stok / SS / ROP</th><th>Pengadaan</th><th>Alert</th><th class="num">Tindak lanjut</th></tr></thead>
            <tbody>
            @forelse ($rows as $a)
                @php $proc = $procurements[$a->spare_part_id] ?? null; $open = $a->isOpen(); @endphp
                <tr>
                    <td><span class="badge-st prio-{{ $a->priority }}">{{ SparePart::PRIORITY_LABELS[$a->priority] }}</span></td>
                    <td><x-status-badge :status="$a->level" /></td>
                    <td><x-crit-badge :value="$a->criticality" /></td>
                    <td class="name-wrap"><a class="mono" href="{{ route('spare-parts.show', $a->spare_part_id) }}">{{ $a->unique_code }}</a><div style="font-size:12.5px">{{ $a->part_name }}</div></td>
                    <td class="num"><b>{{ $a->current_stock }}</b> / {{ Format::num($a->safety_stock, 2) }} / {{ Format::num($a->reorder_point, 2) }}<div class="text-muted" style="font-size:11.5px">{{ $a->unit }}</div></td>
                    <td><x-procurement-badge :procurement="$proc && ($proc->isOpen() || ! $open) ? $proc : null" />
                        @if ($proc && $proc->isOpen())<div class="text-muted mono" style="font-size:11.5px">{{ $proc->po_number ?? $proc->pr_number }}</div>@endif</td>
                    <td style="font-size:12.5px">
                        <b>{{ $a->stateLabel() }}</b>
                        <div class="text-muted">sejak {{ Format::datetime($a->opened_at) }}</div>
                        @if ($a->acknowledged_at)<div class="text-muted">Ack: {{ $a->acknowledger?->name ?? '—' }}</div>@endif
                        @if ($a->resolved_at)<div class="text-muted">{{ $a->resolution === 'auto' ? 'Otomatis' : ($a->resolver?->name ?? '—') }}: {{ \Illuminate\Support\Str::limit($a->resolution_note, 60) }}</div>@endif
                    </td>
                    <td class="num">
                        @if ($open)
                            <div class="d-inline-flex gap-1 flex-wrap justify-content-end">
                                @unless ($a->acknowledged_at)
                                    <form method="POST" action="{{ route('alerts.acknowledge', $a) }}">@csrf<button class="btn btn-sm btn-outline-secondary" type="submit">Acknowledge</button></form>
                                @endunless
                                @php $suggest = $a->reorder_point !== null ? max(1, (int) ceil((float) $a->reorder_point - $a->current_stock)) : null; @endphp
                                @include('procurements._modal', ['part' => $a, 'proc' => $proc && $proc->isOpen() ? $proc : null, 'suggest' => $suggest])
                                <button class="btn btn-sm btn-outline-success" type="button" data-bs-toggle="modal" data-bs-target="#resolve-{{ $a->id }}">Resolve</button>
                            </div>
                            @push('modals')
                            <div class="modal fade text-start" id="resolve-{{ $a->id }}" tabindex="-1" aria-labelledby="resolve-t-{{ $a->id }}" aria-hidden="true">
                                <div class="modal-dialog">
                                    <form class="modal-content" method="POST" action="{{ route('alerts.resolve', $a) }}">
                                        @csrf
                                        <div class="modal-header"><h2 class="modal-title fs-6" id="resolve-t-{{ $a->id }}">Resolve alert {{ $a->unique_code }}</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
                                        <div class="modal-body" style="white-space:normal">
                                            <p style="font-size:13px">Alert {{ SparePart::STOCK_LABELS[$a->level] }} ditutup. Alert baru muncul lagi bila status stok berubah.</p>
                                            <label class="form-label" for="resolve-n-{{ $a->id }}">Tindak lanjut <span class="req">*</span></label>
                                            <textarea class="form-control" id="resolve-n-{{ $a->id }}" name="note" rows="3" minlength="5" maxlength="500" required placeholder="Contoh: PR 123 sudah dibuat, barang dijadwalkan datang 20 Nov"></textarea>
                                        </div>
                                        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Kembali</button><button type="submit" class="btn btn-success">Tandai Resolved</button></div>
                                    </form>
                                </div>
                            </div>
                            @endpush
                        @else
                            <span class="text-muted" style="font-size:12.5px">{{ Format::datetime($a->resolved_at) }}</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr class="empty-row"><td colspan="8">{{ $state === 'resolved' ? 'Belum ada alert yang selesai.' : 'Tidak ada alert pada filter ini.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @include('partials.pager', ['paginator' => $rows, 'label' => 'alert'])
</section>
@endsection
