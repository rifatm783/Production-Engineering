@extends('layouts.app')
@section('title', $file->original_name)
@use('App\Support\Format')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb"><a href="{{ route('uploads.index') }}">Berkas Unggahan</a> / {{ $file->categoryLabel() }}</div>
        <h1 class="text-break">{{ $file->original_name }}</h1>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a class="btn btn-primary" href="{{ route('uploads.download', $file) }}">Unduh file asli</a>
        @if (auth()->user()->isAdmin() && $file->category === \App\Models\Upload::CAT_DOCUMENT)
            <form method="POST" action="{{ route('uploads.destroy', $file) }}" onsubmit="return confirm('Hapus dokumen ini dari arsip?')">
                @csrf @method('DELETE')
                <button class="btn btn-outline-danger" type="submit">Hapus</button>
            </form>
        @endif
    </div>
</div>

<section class="card mb-3">
    <div class="card-header"><h2>Informasi file</h2></div>
    <div class="card-body">
        <dl class="kv">
            <dt>Jenis</dt><dd>{{ $file->categoryLabel() }}</dd>
            <dt>Hasil</dt><dd>@include('uploads._status', ['f' => $file])</dd>
            @if ($file->reference)<dt>Kode</dt><dd class="mono">{{ $file->reference }}</dd>@endif
            <dt>Ringkasan</dt><dd class="text-break">{{ $file->summary ?? '—' }}</dd>
            @if ($file->notes)<dt>Keterangan</dt><dd class="text-break">{{ $file->notes }}</dd>@endif
            <dt>Diunggah oleh</dt><dd>{{ $file->user?->name ?? 'Sistem' }}@if ($file->user) <span class="text-muted">({{ $file->user->username }})</span>@endif</dd>
            <dt>Waktu unggah</dt><dd>{{ Format::datetime($file->created_at) }}</dd>
            <dt>Ukuran</dt><dd>{{ $file->sizeLabel() }} · .{{ $file->extension }}</dd>
            <dt>Sidik file (SHA-256)</dt><dd class="mono text-break" style="font-size:12px">{{ $file->checksum ?? '—' }}</dd>
        </dl>
    </div>
</section>

<section class="card">
    <div class="card-header"><h2>Isi file</h2></div>
    @if ($preview && isset($preview['error']))
        <div class="note note-err m-3">{{ $preview['error'] }}</div>
    @elseif ($preview)
        @if (count($preview['sheets']) > 1)
            <nav class="tabs" aria-label="Lembar kerja">
                @foreach ($preview['sheets'] as $i => $name)
                    <a href="{{ route('uploads.show', [$file, 'sheet' => $i]) }}" class="{{ $preview['sheet'] === $i ? 'active' : '' }}">{{ $name }}</a>
                @endforeach
            </nav>
        @endif
        <div class="px-3 pt-3 text-muted" style="font-size:13px">
            {{ Format::num($preview['totalRows']) }} baris × {{ Format::num($preview['totalCols']) }} kolom.
            @if ($preview['truncatedRows'] || $preview['truncatedCols'])
                Ditampilkan sebagian (maks. 300 baris dan 30 kolom). Unduh file untuk melihat seluruhnya.
            @endif
        </div>
        <div class="table-responsive" style="max-height:70vh">
            <table class="table table-sm sheet-preview">
                <tbody>
                @foreach ($preview['rows'] as $r => $row)
                    <tr @class(['fw-semibold' => $r === 0])>
                        <th class="text-muted num" scope="row">{{ $r + 1 }}</th>
                        @foreach ($row as $cell)<td>{{ is_scalar($cell) ? $cell : '' }}</td>@endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @elseif ($file->extension === 'pdf')
        <iframe src="{{ route('uploads.raw', $file) }}" title="Pratinjau {{ $file->original_name }}" style="width:100%;height:75vh;border:0"></iframe>
    @elseif ($file->isInlineViewable())
        <div class="p-3 text-center"><img src="{{ route('uploads.raw', $file) }}" alt="{{ $file->original_name }}" style="max-width:100%;height:auto"></div>
    @else
        <div class="p-3 text-muted">Jenis file ini tidak dapat ditampilkan di browser. Gunakan tombol <b>Unduh file asli</b>.</div>
    @endif
</section>
@endsection
