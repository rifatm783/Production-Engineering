@extends('layouts.app')
@section('title', 'Audit Trail')
@use('App\Support\Format')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb">Akun · khusus Admin/Supervisor</div>
        <h1>Audit Trail</h1>
        <p class="page-sub">Catatan otomatis siapa melakukan apa dan kapan: login, perubahan master data, transaksi, perhitungan, persetujuan akun, dan unduhan laporan. Catatan tidak dapat diubah dari aplikasi.</p>
    </div>
</div>

<section class="card">
    <form class="filters" method="GET">
        <div>
            <label class="form-label" for="user">Pengguna</label>
            <select class="form-select" id="user" name="user"><option value="">Semua pengguna</option>
                @foreach ($users as $u)<option value="{{ $u->id }}" @selected((string) ($filters['user'] ?? '') === (string) $u->id)>{{ $u->name }} ({{ $u->username }})</option>@endforeach
            </select>
        </div>
        <div>
            <label class="form-label" for="activity">Kelompok aktivitas</label>
            <select class="form-select" id="activity" name="activity"><option value="">Semua</option>
                @foreach ($groups as $k => $label)<option value="{{ $k }}" @selected(($filters['activity'] ?? '') === $k)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div><label class="form-label" for="from">Dari tanggal</label><input class="form-control" id="from" name="from" type="date" value="{{ $filters['from'] ?? '' }}"></div>
        <div><label class="form-label" for="to">Sampai tanggal</label><input class="form-control" id="to" name="to" type="date" value="{{ $filters['to'] ?? '' }}"></div>
        <div class="actions"><button class="btn btn-primary" type="submit">Terapkan</button><a class="btn btn-outline-secondary" href="{{ route('audit.index') }}">Reset</a></div>
    </form>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Waktu</th><th>Pengguna</th><th>Aktivitas</th><th>Keterangan</th><th>Perubahan data</th><th>IP</th></tr></thead>
            <tbody>
            @forelse ($logs as $log)
                <tr>
                    <td class="text-muted">{{ Format::datetime($log->created_at) }}</td>
                    <td>{{ $log->user?->name ?? 'Sistem/Tamu' }}</td>
                    <td class="mono">{{ $log->activity }}</td>
                    <td class="wrap">{{ $log->description }}</td>
                    <td class="wrap" style="font-size:12px">
                        @if (isset($log->properties['before']) || isset($log->properties['after']))
                            @foreach (array_keys(($log->properties['after'] ?? []) + ($log->properties['before'] ?? [])) as $field)
                                <div><span class="text-muted">{{ $field }}:</span>
                                    @isset($log->properties['before'][$field]) <s>{{ is_scalar($log->properties['before'][$field]) ? $log->properties['before'][$field] : json_encode($log->properties['before'][$field]) }}</s> → @endisset
                                    {{ isset($log->properties['after'][$field]) && is_scalar($log->properties['after'][$field]) ? $log->properties['after'][$field] : '—' }}</div>
                            @endforeach
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td class="mono text-muted">{{ $log->ip_address ?? '—' }}</td>
                </tr>
            @empty
                <tr class="empty-row"><td colspan="6">Belum ada catatan aktivitas.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @include('partials.pager', ['paginator' => $logs, 'label' => 'catatan'])
</section>
@endsection
