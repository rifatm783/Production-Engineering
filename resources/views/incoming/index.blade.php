@extends('layouts.app')
@section('title', 'Barang Masuk')
@use('App\Support\Format')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb">Inventori</div>
        <h1>Barang Masuk</h1>
        <p class="page-sub">Catat penerimaan spare part. Saldo stok bertambah otomatis setelah transaksi disimpan.</p>
    </div>
</div>

<div class="row g-3 align-items-start">
    <div class="col-xl-5">
        <form class="card" method="POST" action="{{ route('incoming.store') }}" novalidate>
            @csrf
            <div class="card-header"><h2>Transaksi baru</h2><span class="text-muted" style="font-size:12px">Nomor dibuat otomatis</span></div>
            <div class="card-body d-flex flex-column gap-3">
                @if ($procurement)
                    <input type="hidden" name="procurement_id" value="{{ $procurement->id }}">
                    <div class="note note-ok">Penerimaan pengadaan <b>{{ $procurement->po_number ? 'PO '.$procurement->po_number : ($procurement->pr_number ? 'PR '.$procurement->pr_number : '#'.$procurement->id) }}</b>
                        untuk {{ $procurement->sparePart->unique_code }}. Setelah disimpan, status pengadaan menjadi <b>Received</b>.
                        @if ($procurementLeadTime) Lead time dihitung dari tanggal {{ $procurement->pr_date ? 'PR' : 'PO' }} ({{ Format::date($procurement->leadTimeStart()) }}) sampai hari ini: {{ $procurementLeadTime }} hari kerja.@endif</div>
                @endif
                <div>@include('partials.part-select', ['preselect' => $procurement?->spare_part_id])</div>
                <div class="row g-3">
                    <div class="col-sm-6">
                        <label class="form-label" for="transaction_date">Tanggal diterima <span class="req">*</span></label>
                        <input class="form-control @error('transaction_date') is-invalid @enderror" id="transaction_date" name="transaction_date" type="date" max="{{ now()->toDateString() }}" value="{{ old('transaction_date', now()->toDateString()) }}" required>
                        @error('transaction_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="quantity">Kuantitas <span class="req">*</span></label>
                        <input class="form-control text-end @error('quantity') is-invalid @enderror" id="quantity" name="quantity" type="number" min="1" step="1" value="{{ old('quantity', $procurement?->quantity) }}" required>
                        @error('quantity')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="lead_time_days">Lead time (hari kerja)</label>
                        <input class="form-control text-end @error('lead_time_days') is-invalid @enderror" id="lead_time_days" name="lead_time_days" type="number" min="1" step="1" value="{{ old('lead_time_days', $procurementLeadTime) }}">
                        @error('lead_time_days')<div class="invalid-feedback">{{ $message }}</div>@else<div class="form-text">Dipakai untuk menghitung Lavg dan Lmax.</div>@enderror
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="document_reference">No. dokumen / PR</label>
                        <input class="form-control mono @error('document_reference') is-invalid @enderror" id="document_reference" name="document_reference" value="{{ old('document_reference', $procurement?->po_number ?? $procurement?->pr_number) }}" maxlength="100">
                        @error('document_reference')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div>
                    <label class="form-label" for="notes">Keterangan</label>
                    <textarea class="form-control @error('notes') is-invalid @enderror" id="notes" name="notes" rows="2" maxlength="1000" placeholder="Opsional">{{ old('notes') }}</textarea>
                    @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="note d-flex justify-content-between gap-2 flex-wrap" data-preview hidden><span>Stok setelah disimpan</span><b class="num"></b></div>
            </div>
            <div class="card-footer d-flex justify-content-end gap-2">
                <button class="btn btn-outline-secondary" type="reset">Kosongkan</button>
                <button class="btn btn-primary" type="submit">Simpan barang masuk</button>
            </div>
        </form>
    </div>

    <div class="col-xl-7">
        <section class="card">
            <div class="card-header">
                <h2>Barang masuk tercatat</h2>
                <form method="GET" class="d-flex gap-2"><input class="form-control" type="search" name="q" value="{{ request('q') }}" placeholder="Cari kode atau nama" aria-label="Cari barang masuk" style="width:220px"></form>
            </div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Tanggal</th><th>No. transaksi</th><th>Unique code</th><th>Nama</th><th class="num">Qty</th><th class="num">Lead time</th><th>Dokumen</th><th>Dicatat oleh</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($transactions as $t)
                        <tr class="{{ $t->isCancelled() ? 'row-cancelled' : '' }}">
                            <td>{{ Format::date($t->transaction_date) }}</td>
                            <td class="mono strike">{{ $t->transaction_code }}</td>
                            <td class="mono">{{ $t->sparePart->unique_code }}</td>
                            <td>{{ $t->sparePart->part_name }}</td>
                            <td class="num">{{ $t->quantity }}</td>
                            <td class="num">{{ $t->lead_time_days ? $t->lead_time_days.' hk' : '—' }}</td>
                            <td class="mono text-muted">{{ $t->document_reference ?? '—' }}</td>
                            <td>{{ $t->user->name }}</td>
                            <td>@if ($t->isCancelled())<x-status-badge status="cancelled" title="{{ $t->cancel_reason }} — {{ $t->canceller?->name }}, {{ \App\Support\Format::datetime($t->cancelled_at) }}" />@else<span class="text-muted">Berlaku</span>@endif</td>
                            <td class="num">@include('partials.cancel-modal', ['t' => $t, 'route' => 'incoming.cancel'])</td>
                        </tr>
                    @empty
                        <tr class="empty-row"><td colspan="10">Belum ada barang masuk.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @include('partials.pager', ['paginator' => $transactions, 'label' => 'transaksi'])
        </section>
    </div>
</div>
@endsection

@push('scripts')
    @include('partials.part-select-script', ['sign' => 1])
@endpush
