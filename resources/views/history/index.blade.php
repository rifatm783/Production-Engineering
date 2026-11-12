@extends('layouts.app')
@section('title', 'Riwayat Transaksi')
@use('App\Support\Format')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb">Data</div>
        <h1>Riwayat Transaksi</h1>
        <p class="page-sub">Kartu stok seluruh spare part. Setiap baris menunjukkan saldo sebelum dan sesudah transaksi, sehingga stok hari ini dapat ditelusuri sampai stok awal.</p>
    </div>
    <a class="btn btn-outline-secondary" href="{{ route('reports.export', ['format' => 'excel', 'type' => 'history', 'from' => $filters['from'] ?? now()->subYear()->toDateString(), 'to' => $filters['to'] ?? now()->toDateString(), 'q' => $filters['code'] ?? null]) }}">Export Excel</a>
</div>

<section class="card">
    <form class="filters" method="GET">
        <div><label class="form-label" for="from">Dari tanggal</label><input class="form-control" id="from" name="from" type="date" value="{{ $filters['from'] ?? '' }}"></div>
        <div><label class="form-label" for="to">Sampai tanggal</label><input class="form-control" id="to" name="to" type="date" value="{{ $filters['to'] ?? '' }}"></div>
        <div class="grow"><label class="form-label" for="code">Kode spare part</label><input class="form-control" id="code" name="code" type="search" value="{{ $filters['code'] ?? '' }}" placeholder="Unique code, part code, atau nama"></div>
        <div>
            <label class="form-label" for="type">Jenis transaksi</label>
            <select class="form-select" id="type" name="type">
                <option value="">Semua</option>
                <option value="in" @selected(($filters['type'] ?? '') === 'in')>Barang masuk</option>
                <option value="out" @selected(($filters['type'] ?? '') === 'out')>Barang keluar</option>
                <option value="initial" @selected(($filters['type'] ?? '') === 'initial')>Stok awal</option>
                <option value="adjustment" @selected(($filters['type'] ?? '') === 'adjustment')>Penyesuaian opname</option>
                <option value="cancel_in" @selected(($filters['type'] ?? '') === 'cancel_in')>Batal masuk</option>
                <option value="cancel_out" @selected(($filters['type'] ?? '') === 'cancel_out')>Batal keluar</option>
            </select>
        </div>
        <div class="actions"><button class="btn btn-primary" type="submit">Terapkan</button><a class="btn btn-outline-secondary" href="{{ route('history.index') }}">Reset</a></div>
    </form>
    @if ($errors->any())<div class="note note-err m-3">{{ $errors->first() }}</div>@endif
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>No. transaksi</th><th>Tanggal</th><th>Unique code</th><th>Nama spare part</th><th>Jenis</th><th class="num">Qty</th><th class="num">Stok sebelum</th><th class="num">Stok sesudah</th><th>Pengguna</th><th>Dicatat pada</th></tr></thead>
            <tbody>
            @forelse ($movements as $m)
                <tr>
                    <td class="mono">{{ $m->reference_code }}</td>
                    <td>{{ Format::date($m->movement_date) }}</td>
                    <td class="mono">{{ $m->sparePart->unique_code }}</td>
                    <td>{{ $m->sparePart->part_name }}</td>
                    <td><x-status-badge :status="$m->transaction_type" /></td>
                    <td class="num fw-semibold">{{ $m->isDecrease() ? '−' : '+' }}{{ $m->quantity }}</td>
                    <td class="num">{{ $m->stock_before }}</td>
                    <td class="num">{{ $m->stock_after }}</td>
                    <td>{{ $m->user->name }}</td>
                    <td class="text-muted">{{ Format::datetime($m->created_at) }}</td>
                </tr>
            @empty
                <tr class="empty-row"><td colspan="10">Tidak ada transaksi pada filter ini.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @include('partials.pager', ['paginator' => $movements, 'label' => 'transaksi'])
</section>
@endsection
