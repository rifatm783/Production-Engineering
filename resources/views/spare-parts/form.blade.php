@extends('layouts.app')
@section('title', $part->exists ? 'Edit Spare Part' : 'Tambah Spare Part')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb"><a href="{{ route('spare-parts.index') }}">Master Spare Part</a> / {{ $part->exists ? 'Edit' : 'Tambah' }}</div>
        <h1>{{ $part->exists ? 'Edit Spare Part '.$part->unique_code : 'Tambah Spare Part' }}</h1>
        <p class="page-sub">Kolom bertanda <span class="req">*</span> wajib diisi.</p>
    </div>
</div>

<div class="row g-3 align-items-start" style="max-width:1120px">
    <div class="col-lg-8">
        <form class="card" method="POST" action="{{ $part->exists ? route('spare-parts.update', $part) : route('spare-parts.store') }}" novalidate>
            @csrf
            @if ($part->exists) @method('PUT') @endif
            <div class="card-header"><h2>Identitas spare part</h2></div>
            <div class="card-body row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="unique_code">Unique code <span class="req">*</span></label>
                    <input class="form-control mono @error('unique_code') is-invalid @enderror" id="unique_code" name="unique_code" value="{{ old('unique_code', $part->unique_code) }}" maxlength="50" required>
                    @error('unique_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="part_code">Part code <span class="req">*</span></label>
                    <input class="form-control mono @error('part_code') is-invalid @enderror" id="part_code" name="part_code" value="{{ old('part_code', $part->part_code) }}" maxlength="100" required>
                    @error('part_code')<div class="invalid-feedback">{{ $message }}</div>@else<div class="form-text">Boleh sama untuk die number berbeda.</div>@enderror
                </div>
                <div class="col-12">
                    <label class="form-label" for="part_name">Nama spare part <span class="req">*</span></label>
                    <input class="form-control @error('part_name') is-invalid @enderror" id="part_name" name="part_name" value="{{ old('part_name', $part->part_name) }}" maxlength="150" required>
                    @error('part_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="die_number">Die number</label>
                    <input class="form-control mono @error('die_number') is-invalid @enderror" id="die_number" name="die_number" value="{{ old('die_number', $part->die_number) }}" maxlength="50">
                    @error('die_number')<div class="invalid-feedback">{{ $message }}</div>@else<div class="form-text">Contoh format: 20017 atau 20017/18</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="customer">Customer</label>
                    <input class="form-control @error('customer') is-invalid @enderror" id="customer" name="customer" value="{{ old('customer', $part->customer) }}" maxlength="50">
                    @error('customer')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="card-header border-top"><h2>Stok</h2></div>
            <div class="card-body row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="unit">Satuan <span class="req">*</span></label>
                    <input class="form-control @error('unit') is-invalid @enderror" id="unit" name="unit" value="{{ old('unit', $part->unit) }}" maxlength="20" list="unit-list" required>
                    <datalist id="unit-list"><option value="pcs"><option value="set"><option value="unit"></datalist>
                    @error('unit')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="initial_stock">Stok awal <span class="req">*</span></label>
                    <input class="form-control text-end @error('initial_stock') is-invalid @enderror" id="initial_stock" name="initial_stock" type="number" min="0" step="1"
                           value="{{ old('initial_stock', $part->initial_stock) }}" @readonly($locked) required>
                    @error('initial_stock')<div class="invalid-feedback">{{ $message }}</div>
                    @else<div class="form-text">{{ $locked ? 'Terkunci karena sudah ada transaksi.' : 'Hanya dapat diubah selama belum ada transaksi.' }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="status">Status</label>
                    <select class="form-select" id="status" name="status">
                        <option value="active" @selected(old('status', $part->status) === 'active')>Aktif</option>
                        <option value="inactive" @selected(old('status', $part->status) === 'inactive')>Nonaktif</option>
                    </select>
                </div>
                @if ($part->exists)
                    <div class="col-12"><div class="note">Stok saat ini: <b>{{ $part->current_stock }} {{ $part->unit }}</b> (berubah otomatis dari transaksi).</div></div>
                @endif
            </div>
            <div class="card-header border-top"><h2>Pengadaan &amp; criticality</h2><span class="text-muted" style="font-size:12px">Opsional, dapat diisi kapan saja</span></div>
            <div class="card-body row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="supplier">Supplier</label>
                    <input class="form-control @error('supplier') is-invalid @enderror" id="supplier" name="supplier" value="{{ old('supplier', $part->supplier) }}" maxlength="100" list="supplier-list" placeholder="Nama supplier utama">
                    <datalist id="supplier-list">@foreach ($suppliers ?? [] as $s)<option value="{{ $s }}">@endforeach</datalist>
                    @error('supplier')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="standard_lead_time">Lead time standar</label>
                    <div class="input-group">
                        <input class="form-control text-end @error('standard_lead_time') is-invalid @enderror" id="standard_lead_time" name="standard_lead_time" type="number" min="1" max="365" step="1" value="{{ old('standard_lead_time', $part->standard_lead_time) }}" placeholder="Belum diisi">
                        <span class="input-group-text">hari kerja</span>
                        @error('standard_lead_time')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="form-text">Dari PR sampai barang diterima. Dipakai SS/ROP bila data lead time aktual belum cukup (status Perlu Review).</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="unit_price">Harga satuan</label>
                    <div class="input-group">
                        <span class="input-group-text">Rp</span>
                        <input class="form-control text-end @error('unit_price') is-invalid @enderror" id="unit_price" name="unit_price" type="number" min="0" step="0.01"
                               value="{{ old('unit_price', $part->unit_price !== null ? rtrim(rtrim((string) $part->unit_price, '0'), '.') : '') }}" placeholder="Belum diisi">
                        @error('unit_price')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="form-text">Harga per {{ $part->unit ?: 'satuan' }}.@if ($part->price_updated_at) Terakhir diubah {{ \App\Support\Format::datetime($part->price_updated_at) }}.@endif</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="criticality">Criticality level</label>
                    <select class="form-select @error('criticality') is-invalid @enderror" id="criticality" name="criticality">
                        <option value="">Belum ditentukan</option>
                        @foreach (\App\Models\SparePart::CRITICALITY_DESCRIPTIONS as $k => $desc)
                            <option value="{{ $k }}" @selected(old('criticality', $part->criticality) === $k)>{{ $k }} · {{ $desc }}</option>
                        @endforeach
                    </select>
                    @error('criticality')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">@if ($part->exists)Disarankan memakai <a href="{{ route('assessments.create', $part) }}">Criticality Assessment</a> (5 parameter).@else Setelah disimpan, dapat dinilai dengan Criticality Assessment (5 parameter).@endif</div>
                </div>
            </div>
            <div class="card-footer d-flex justify-content-between gap-2 flex-wrap">
                <div>
                    @if ($part->exists && ! $locked)
                        <button class="btn btn-outline-danger" type="submit" form="delete-form">Hapus spare part</button>
                    @endif
                </div>
                <div class="d-flex gap-2">
                    <a class="btn btn-outline-secondary" href="{{ route('spare-parts.index') }}">Batal</a>
                    <button class="btn btn-primary" type="submit">Simpan spare part</button>
                </div>
            </div>
        </form>
        @if ($part->exists && ! $locked)
            <form id="delete-form" method="POST" action="{{ route('spare-parts.destroy', $part) }}" onsubmit="return confirm({{ Js::from('Hapus permanen spare part '.$part->unique_code.'? Tindakan ini tidak dapat dibatalkan.') }})">
                @csrf @method('DELETE')
            </form>
        @endif
    </div>
    <div class="col-lg-4">
        <aside class="card">
            <div class="card-header"><h2>Aturan pengisian</h2></div>
            <div class="card-body" style="font-size:13px">
                <ul class="mb-0 ps-3 d-flex flex-column gap-2">
                    <li><b>Unique code</b> harus unik di seluruh sistem. Kode yang sudah terdaftar akan ditolak.</li>
                    <li><b>Stok awal</b> dicatat sebagai pergerakan pertama di kartu stok.</li>
                    <li><b>Stok saat ini</b> tidak diisi di sini. Nilainya berubah otomatis dari barang masuk dan barang keluar.</li>
                    <li><b>Supplier</b>, <b>lead time standar</b>, <b>harga</b>, dan <b>criticality</b> boleh dikosongkan dan diisi belakangan. Untuk mengisi banyak part sekaligus, pakai <a href="{{ route('spare-parts.import') }}">Import Excel</a>.</li>
                    <li>Setiap penyimpanan tercatat di audit trail: siapa, kapan, dan data sebelum/sesudah.</li>
                </ul>
            </div>
        </aside>
    </div>
</div>
@endsection
