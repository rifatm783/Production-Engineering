@extends('layouts.app')
@section('title', 'Import Spare Part')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb"><a href="{{ route('spare-parts.index') }}">Master Spare Part</a> / Import</div>
        <h1>Import Master Data dari Excel</h1>
        <p class="page-sub">Bila ada satu baris yang bermasalah, tidak ada data yang disimpan. Perbaiki file sesuai daftar kesalahan, lalu unggah ulang.</p>
    </div>
</div>

<div class="row g-3 align-items-start" style="max-width:1120px">
    <div class="col-lg-7">
        <form class="card" method="POST" action="{{ route('spare-parts.import.store') }}" enctype="multipart/form-data">
            @csrf
            <div class="card-header"><h2>Unggah file</h2><a href="{{ route('spare-parts.import.template') }}" style="font-size:13px">Unduh template</a></div>
            <div class="card-body">
                <label class="form-label" for="file">File Excel (.xlsx) <span class="req">*</span></label>
                <input class="form-control @error('file') is-invalid @enderror" type="file" id="file" name="file" accept=".xlsx,.xls" required>
                @error('file')<div class="invalid-feedback">{{ $message }}</div>@else<div class="form-text">Maksimal 5 MB. Baris pertama harus berisi judul kolom sesuai template.</div>@enderror

                @if (session('import_errors'))
                    <div class="note note-err mt-3">
                        <b>{{ count(session('import_errors')) }} kesalahan ditemukan. Tidak ada data yang disimpan.</b>
                        <ul class="mb-0 mt-2 ps-3" style="max-height:260px;overflow:auto">
                            @foreach (session('import_errors') as $err)<li>{{ $err }}</li>@endforeach
                        </ul>
                    </div>
                @endif
            </div>
            <div class="card-footer d-flex justify-content-end gap-2">
                <a class="btn btn-outline-secondary" href="{{ route('spare-parts.index') }}">Batal</a>
                <button class="btn btn-primary" type="submit">Import</button>
            </div>
        </form>
    </div>
    <div class="col-lg-5">
        <aside class="card">
            <div class="card-header"><h2>Format kolom</h2></div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Kolom</th><th>Keterangan</th></tr></thead>
                    <tbody>
                        <tr><td>{{ $headers[0] }}</td><td>Wajib, unik</td></tr>
                        <tr><td>{{ $headers[1] }}</td><td>Wajib</td></tr>
                        <tr><td>{{ $headers[2] }}</td><td>Wajib</td></tr>
                        <tr><td>{{ $headers[3] }}</td><td>Opsional, teks</td></tr>
                        <tr><td>{{ $headers[4] }}</td><td>Opsional</td></tr>
                        <tr><td>{{ $headers[5] }}</td><td>Kosong = pcs</td></tr>
                        <tr><td>{{ $headers[6] }}</td><td>Bilangan bulat ≥ 0</td></tr>
                    </tbody>
                </table>
            </div>
        </aside>
    </div>
</div>
@endsection
