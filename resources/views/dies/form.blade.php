@extends('layouts.app')
@section('title', $die->exists ? 'Edit Die' : 'Tambah Die')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb"><a href="{{ route('dies.index') }}">Preventive Die</a></div>
        <h1>{{ $die->exists ? 'Edit die '.$die->die_number : 'Tambah die' }}</h1>
        <p class="page-sub">Isi sesuai papan <b>Monitoring Shot</b>: Std Shot, shot <b>After</b> (saat preventive terakhir), dan shot <b>Running</b> (angka sekarang). Target dihitung otomatis = After + Std Shot.</p>
    </div>
</div>

@if ($errors->any())<div class="alert alert-danger" role="alert">Belum disimpan: {{ $errors->first() }}</div>@endif

<form class="card" method="POST" action="{{ $die->exists ? route('dies.update', $die) : route('dies.store') }}" novalidate style="max-width:860px">
    @csrf
    @if ($die->exists) @method('PUT') @endif
    <div class="card-body row g-3">
        <div class="col-md-4">
            <label class="form-label" for="die_number">Die no. <span class="req">*</span></label>
            <input class="form-control mono @error('die_number') is-invalid @enderror" id="die_number" name="die_number" maxlength="50" value="{{ old('die_number', $die->die_number) }}" required>
            <div class="form-text">Harus sama dengan <i>Die no.</i> di master spare part agar status sparepart terbaca.</div>
        </div>
        <div class="col-md-4"><label class="form-label" for="customer">Customer</label><input class="form-control" id="customer" name="customer" maxlength="100" value="{{ old('customer', $die->customer) }}"></div>
        <div class="col-md-4"><label class="form-label" for="location">Lokasi</label><input class="form-control" id="location" name="location" maxlength="100" value="{{ old('location', $die->location) }}"></div>
        <div class="col-md-6"><label class="form-label" for="product_name">Nama part produk</label><input class="form-control" id="product_name" name="product_name" maxlength="150" value="{{ old('product_name', $die->product_name) }}" placeholder="mis. Brkt, Seat Track Lwr Outer"></div>
        <div class="col-md-6"><label class="form-label" for="product_number">Nomor part produk</label><input class="form-control mono" id="product_number" name="product_number" maxlength="100" value="{{ old('product_number', $die->product_number) }}"></div>

        <div class="col-md-3">
            <label class="form-label" for="std_shot">Std Shot <span class="req">*</span></label>
            <input class="form-control text-end @error('std_shot') is-invalid @enderror" id="std_shot" name="std_shot" type="number" min="1" value="{{ old('std_shot', $die->std_shot) }}" required>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="tolerance_percent">Toleransi (%) <span class="req">*</span></label>
            <input class="form-control text-end" id="tolerance_percent" name="tolerance_percent" type="number" min="0" max="50" value="{{ old('tolerance_percent', $die->tolerance_percent ?? 10) }}" required>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="after_shot">Shot After</label>
            <input class="form-control text-end @error('after_shot') is-invalid @enderror" id="after_shot" name="after_shot" type="number" min="0" value="{{ old('after_shot', $die->after_shot) }}">
            <div class="form-text">Kosongkan bila di papan tertulis "−".</div>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="running_shot">Shot Running <span class="req">*</span></label>
            <input class="form-control text-end @error('running_shot') is-invalid @enderror" id="running_shot" name="running_shot" type="number" min="0" value="{{ old('running_shot', $die->running_shot ?? 0) }}" required>
        </div>

        <div class="col-12"><label class="form-label" for="notes">Catatan</label><input class="form-control" id="notes" name="notes" maxlength="500" value="{{ old('notes', $die->notes) }}" placeholder="mis. sumber angka: papan Monitoring Shot, tanggal foto"></div>
        <div class="col-12">
            <input type="hidden" name="is_active" value="0">
            <div class="form-check"><input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" @checked(old('is_active', $die->is_active ?? true))><label class="form-check-label" for="is_active">Die aktif (tampil di monitoring dan dashboard)</label></div>
        </div>
    </div>
    <div class="card-footer d-flex justify-content-end gap-2">
        <a class="btn btn-outline-secondary" href="{{ $die->exists ? route('dies.show', $die) : route('dies.index') }}">Batal</a>
        <button class="btn btn-primary" type="submit">Simpan</button>
    </div>
</form>
@endsection
