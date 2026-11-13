@extends('layouts.app')
@section('title', 'Pengadaan')
@use('App\Support\Format')
@use('App\Models\Procurement')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb">Pengendalian</div>
        <h1>Pengadaan (PR / PO)</h1>
        <p class="page-sub">Lacak permintaan pembelian: PR → PO → Delivery → Received. Saat barang diterima, catat lewat <b>Terima barang</b> agar stok bertambah dan lead time aktual tercatat untuk perhitungan SS/ROP.</p>
    </div>
</div>

@if ($errors->any())<div class="alert alert-danger" role="alert">Belum disimpan: {{ $errors->first() }}</div>@endif

<div class="row g-3 align-items-start">
    <div class="col-xl-4">
        <form class="card" method="POST" action="{{ route('procurements.store') }}" novalidate>
            @csrf
            <div class="card-header"><h2>Buat PR</h2></div>
            <div class="card-body d-flex flex-column gap-3">
                <div>@include('partials.part-select', ['parts' => $parts])</div>
                <div class="row g-3">
                    <div class="col-6"><label class="form-label" for="pr_number">No. PR</label><input class="form-control mono" id="pr_number" name="pr_number" maxlength="50" value="{{ old('pr_number') }}" placeholder="Opsional"></div>
                    <div class="col-6"><label class="form-label" for="pr_date">Tanggal PR <span class="req">*</span></label><input class="form-control" id="pr_date" name="pr_date" type="date" max="{{ now()->toDateString() }}" value="{{ old('pr_date', now()->toDateString()) }}" required></div>
                    <div class="col-6"><label class="form-label" for="quantity">Kuantitas <span class="req">*</span></label><input class="form-control text-end" id="quantity" name="quantity" type="number" min="1" value="{{ old('quantity') }}" required></div>
                    <div class="col-6"><label class="form-label" for="supplier">Supplier</label><input class="form-control" id="supplier" name="supplier" maxlength="100" value="{{ old('supplier') }}" placeholder="Bawaan: supplier master"></div>
                </div>
                <div><label class="form-label" for="notes">Catatan</label><input class="form-control" id="notes" name="notes" maxlength="500" value="{{ old('notes') }}"></div>
            </div>
            <div class="card-footer d-flex justify-content-end"><button class="btn btn-primary" type="submit">Simpan PR</button></div>
        </form>
    </div>
    <div class="col-xl-8">
        <section class="card">
            <nav class="tabs" aria-label="Status pengadaan">
                <a href="{{ route('procurements.index') }}" class="{{ $status === 'open' ? 'active' : '' }}">Belum selesai <span class="n">{{ $openCount }}</span></a>
                @foreach (Procurement::STATUS_LABELS as $k => $l)
                    <a href="{{ route('procurements.index', ['status' => $k]) }}" class="{{ $status === $k ? 'active' : '' }}">{{ $l }} <span class="n">{{ (int) ($counts[$k] ?? 0) }}</span></a>
                @endforeach
                <a href="{{ route('procurements.index', ['status' => 'all']) }}" class="{{ $status === 'all' ? 'active' : '' }}">Semua</a>
            </nav>
            <form class="filters" method="GET">
                <input type="hidden" name="status" value="{{ $status }}">
                <div class="grow"><label class="form-label" for="q">Cari</label><input class="form-control" id="q" name="q" type="search" value="{{ request('q') }}" maxlength="100" placeholder="Kode part, nama, no. PR atau PO"></div>
                <div class="actions"><button class="btn btn-primary" type="submit">Cari</button></div>
            </form>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Spare part</th><th>Status</th><th>PR</th><th>PO</th><th>ETA / diterima</th><th class="num">Qty</th><th class="num">Aksi</th></tr></thead>
                    <tbody>
                    @forelse ($list as $p)
                        <tr>
                            <td class="name-wrap"><a class="mono" href="{{ route('spare-parts.show', $p->spare_part_id) }}">{{ $p->sparePart->unique_code }}</a><div style="font-size:12.5px">{{ $p->sparePart->part_name }}</div></td>
                            <td><x-procurement-badge :procurement="$p" /></td>
                            <td style="font-size:12.5px"><span class="mono">{{ $p->pr_number ?? '—' }}</span><div class="text-muted">{{ Format::date($p->pr_date) }}</div></td>
                            <td style="font-size:12.5px"><span class="mono">{{ $p->po_number ?? '—' }}</span><div class="text-muted">{{ Format::date($p->po_date) }}</div></td>
                            <td style="font-size:12.5px">{{ $p->received_date ? 'Diterima '.Format::date($p->received_date) : Format::date($p->delivery_date) }}
                                @if ($p->incomingTransaction)<div class="mono text-muted">{{ $p->incomingTransaction->transaction_code }}</div>@endif</td>
                            <td class="num">{{ $p->quantity ?? '—' }}</td>
                            <td class="num">
                                @if ($p->isOpen())
                                    <div class="d-inline-flex gap-1">
                                        @include('procurements._modal', ['part' => $p->sparePart, 'proc' => $p, 'suggest' => null])
                                        <a class="btn btn-sm btn-outline-success" href="{{ route('incoming.index', ['procurement' => $p->id]) }}">Terima</a>
                                    </div>
                                @else
                                    <span class="text-muted" style="font-size:12.5px">{{ $p->user?->name }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr class="empty-row"><td colspan="7">Belum ada pengadaan pada filter ini.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @include('partials.pager', ['paginator' => $list, 'label' => 'pengadaan'])
        </section>
    </div>
</div>
@endsection
