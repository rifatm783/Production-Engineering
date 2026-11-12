@extends('layouts.app')
@section('title', 'Barang Keluar')
@use('App\Support\Format')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb">Inventori</div>
        <h1>Barang Keluar</h1>
        <p class="page-sub">Catat pengambilan spare part untuk perbaikan atau penggantian pada dies. Jumlah keluar tidak boleh melebihi stok tersedia.</p>
    </div>
</div>

<div class="row g-3 align-items-start">
    <div class="col-xl-5">
        <form class="card" method="POST" action="{{ route('outgoing.store') }}" novalidate>
            @csrf
            <div class="card-header"><h2>Transaksi baru</h2><span class="text-muted" style="font-size:12px">Nomor dibuat otomatis</span></div>
            <div class="card-body d-flex flex-column gap-3">
                <div>@include('partials.part-select')</div>
                <div class="row g-3">
                    <div class="col-sm-6">
                        <label class="form-label" for="transaction_date">Tanggal keluar <span class="req">*</span></label>
                        <input class="form-control @error('transaction_date') is-invalid @enderror" id="transaction_date" name="transaction_date" type="date" max="{{ now()->toDateString() }}" value="{{ old('transaction_date', now()->toDateString()) }}" required>
                        @error('transaction_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="quantity">Kuantitas <span class="req">*</span></label>
                        <input class="form-control text-end @error('quantity') is-invalid @enderror" id="quantity" name="quantity" type="number" min="1" step="1" value="{{ old('quantity') }}" required>
                        @error('quantity')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="die_number">Die number</label>
                        <input class="form-control mono @error('die_number') is-invalid @enderror" id="die_number" name="die_number" value="{{ old('die_number') }}" maxlength="50">
                        @error('die_number')<div class="invalid-feedback">{{ $message }}</div>@else<div class="form-text">Terisi dari master; ubah bila dipakai di die lain.</div>@enderror
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="pic_name">PIC pengambil</label>
                        <input class="form-control @error('pic_name') is-invalid @enderror" id="pic_name" name="pic_name" value="{{ old('pic_name') }}" maxlength="100">
                        @error('pic_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div>
                    <label class="form-label" for="document_reference">No. dokumen</label>
                    <input class="form-control mono @error('document_reference') is-invalid @enderror" id="document_reference" name="document_reference" value="{{ old('document_reference') }}" maxlength="100" placeholder="Opsional">
                    @error('document_reference')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label class="form-label" for="usage_description">Keterangan penggunaan</label>
                    <textarea class="form-control @error('usage_description') is-invalid @enderror" id="usage_description" name="usage_description" rows="2" maxlength="1000">{{ old('usage_description') }}</textarea>
                    @error('usage_description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="note d-flex justify-content-between gap-2 flex-wrap" data-preview hidden><span>Stok setelah disimpan</span><b class="num"></b></div>
            </div>
            <div class="card-footer d-flex justify-content-end gap-2">
                <button class="btn btn-outline-secondary" type="reset">Kosongkan</button>
                <button class="btn btn-primary" type="submit">Simpan barang keluar</button>
            </div>
        </form>
    </div>

    <div class="col-xl-7">
        <section class="card">
            <div class="card-header">
                <h2>Barang keluar tercatat</h2>
                <form method="GET" class="d-flex gap-2"><input class="form-control" type="search" name="q" value="{{ request('q') }}" placeholder="Cari kode atau nama" aria-label="Cari barang keluar" style="width:220px"></form>
            </div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Tanggal</th><th>No. transaksi</th><th>Unique code</th><th>Die no.</th><th class="num">Qty</th><th>PIC</th><th>Penggunaan</th><th>Dicatat oleh</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($transactions as $t)
                        <tr class="{{ $t->isCancelled() ? 'row-cancelled' : '' }}">
                            <td>{{ Format::date($t->transaction_date) }}</td>
                            <td class="mono strike">{{ $t->transaction_code }}</td>
                            <td class="mono">{{ $t->sparePart->unique_code }}</td>
                            <td class="mono">{{ $t->die_number ?? '—' }}</td>
                            <td class="num">{{ $t->quantity }}</td>
                            <td>{{ $t->pic_name ?? '—' }}</td>
                            <td class="wrap text-muted">{{ $t->usage_description ?? '—' }}</td>
                            <td>{{ $t->user->name }}</td>
                            <td>@if ($t->isCancelled())<x-status-badge status="cancelled" title="{{ $t->cancel_reason }} — {{ $t->canceller?->name }}, {{ \App\Support\Format::datetime($t->cancelled_at) }}" />@else<span class="text-muted">Berlaku</span>@endif</td>
                            <td class="num">@include('partials.cancel-modal', ['t' => $t, 'route' => 'outgoing.cancel'])</td>
                        </tr>
                    @empty
                        <tr class="empty-row"><td colspan="10">Belum ada barang keluar.</td></tr>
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
    @include('partials.part-select-script', ['sign' => -1])
@endpush
