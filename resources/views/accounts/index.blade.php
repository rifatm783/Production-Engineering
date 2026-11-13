@extends('layouts.app')
@section('title', 'Manajemen Akun')
@use('App\Support\Format')
@use('App\Models\User')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb">Akun · khusus Admin/Supervisor</div>
        <h1>Manajemen Akun</h1>
        <p class="page-sub">Setujui, tolak, nonaktifkan, reset kata sandi, atau hapus akun Operator. Menu ini tidak tampil untuk Operator.</p>
    </div>
</div>

@if (session('temp_password'))
    <div class="note note-warn mb-3" role="alert">
        <b>Kata sandi sementara untuk {{ session('temp_password.username') }}:</b>
        <span class="mono fs-5 ms-2 user-select-all">{{ session('temp_password.password') }}</span>
        <div class="mt-1" style="font-size:13px">Catat dan berikan langsung kepada operator. Kata sandi ini hanya ditampilkan sekali; operator wajib menggantinya saat login.</div>
    </div>
@endif

<section class="card mb-3">
    <nav class="tabs" aria-label="Status akun">
        @foreach (User::STATUS_LABELS as $key => $label)
            <a href="{{ route('accounts.index', ['status' => $key]) }}" class="{{ $status === $key ? 'active' : '' }}">{{ $label }} <span class="n">{{ $counts[$key] ?? 0 }}</span></a>
        @endforeach
    </nav>
    @error('notes')<div class="note note-err m-3">{{ $message }}</div>@enderror
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Nama</th><th>Username</th><th>Email</th><th>Role</th><th>Tanggal registrasi</th><th>Status</th><th class="num">Aksi</th></tr></thead>
            <tbody>
            @forelse ($users as $u)
                <tr>
                    <td class="fw-medium">{{ $u->name }}</td>
                    <td class="mono">{{ $u->username }}</td>
                    <td class="text-muted">{{ $u->email ?? '—' }}</td>
                    <td>{{ $u->roleLabel() }}</td>
                    <td>{{ Format::datetime($u->created_at) }}</td>
                    <td><x-status-badge :status="$u->status" /></td>
                    <td class="num">
                        <div class="d-inline-flex gap-1 flex-wrap justify-content-end">
                            @if ($u->status === 'pending')
                                <form method="POST" action="{{ route('accounts.approve', $u) }}" onsubmit="return confirm({{ Js::from('Setujui akun '.$u->username.'?') }})">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-success" type="submit">Setujui</button>
                                </form>
                                <button class="btn btn-sm btn-outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#reason-{{ $u->id }}" data-action="{{ route('accounts.reject', $u) }}" data-title="Tolak pendaftaran {{ $u->username }}" data-label="Alasan penolakan" data-submit="Tolak pendaftaran">Tolak</button>
                            @elseif ($u->status === 'active')
                                <button class="btn btn-sm btn-outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#reason-{{ $u->id }}" data-action="{{ route('accounts.deactivate', $u) }}" data-title="Nonaktifkan akun {{ $u->username }}" data-label="Alasan menonaktifkan" data-submit="Nonaktifkan akun">Nonaktifkan</button>
                            @elseif ($u->status === 'inactive')
                                <form method="POST" action="{{ route('accounts.activate', $u) }}" onsubmit="return confirm({{ Js::from('Aktifkan kembali akun '.$u->username.'?') }})">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-success" type="submit">Aktifkan</button>
                                </form>
                            @endif
                            @if (in_array($u->status, ['active', 'inactive'], true))
                                <form method="POST" action="{{ route('accounts.reset-password', $u) }}" onsubmit="return confirm({{ Js::from('Reset kata sandi '.$u->username.'? Kata sandi lama tidak berlaku lagi dan akun akan keluar dari semua perangkat.') }})">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-secondary" type="submit">Reset sandi</button>
                                </form>
                            @endif
                            @if ($u->status !== 'active')
                                @if ($hasHistory[$u->id] ?? false)
                                    <button class="btn btn-sm btn-outline-secondary" type="button" disabled title="Sudah punya riwayat transaksi, tidak dapat dihapus">Hapus</button>
                                @else
                                    <form method="POST" action="{{ route('accounts.destroy', $u) }}" onsubmit="return confirm({{ Js::from('Hapus PERMANEN akun '.$u->username.'? Tindakan ini tidak dapat dibatalkan.') }})">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger" type="submit">Hapus</button>
                                    </form>
                                @endif
                            @endif
                        </div>
                        @if (in_array($u->status, ['pending', 'active'], true))
                            @push('modals')
                            <div class="modal fade text-start" id="reason-{{ $u->id }}" tabindex="-1" aria-hidden="true" aria-labelledby="reason-title-{{ $u->id }}">
                                <div class="modal-dialog">
                                    <form class="modal-content" method="POST" action="{{ $u->status === 'pending' ? route('accounts.reject', $u) : route('accounts.deactivate', $u) }}">
                                        @csrf
                                        <div class="modal-header"><h2 class="modal-title fs-6" id="reason-title-{{ $u->id }}">{{ $u->status === 'pending' ? 'Tolak pendaftaran' : 'Nonaktifkan akun' }} {{ $u->username }}</h2>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
                                        <div class="modal-body" style="white-space:normal">
                                            @if ($u->status === 'active')<p style="font-size:13px">Akun langsung keluar dari sistem dan tidak dapat login. Riwayat transaksinya tetap tersimpan, dan akun dapat diaktifkan kembali kapan saja.</p>@endif
                                            <label class="form-label" for="notes-{{ $u->id }}">Alasan <span class="req">*</span></label>
                                            <textarea class="form-control" id="notes-{{ $u->id }}" name="notes" rows="3" maxlength="500" required></textarea>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                                            <button type="submit" class="btn btn-outline-danger">{{ $u->status === 'pending' ? 'Tolak pendaftaran' : 'Nonaktifkan akun' }}</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                            @endpush
                        @endif
                    </td>
                </tr>
            @empty
                <tr class="empty-row"><td colspan="7">Tidak ada akun dengan status ini.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer">Akun yang sudah punya riwayat transaksi tidak dapat dihapus permanen; gunakan <b>Nonaktifkan</b>. Akun janggal yang belum pernah mencatat data dapat <b>dihapus</b>.</div>
    @include('partials.pager', ['paginator' => $users, 'label' => 'akun'])
</section>

<section class="card">
    <div class="card-header"><h2>Riwayat persetujuan</h2></div>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Tanggal keputusan</th><th>Akun</th><th>Keputusan</th><th>Diputuskan oleh</th><th>Catatan</th></tr></thead>
            <tbody>
            @forelse ($approvals as $a)
                <tr>
                    <td>{{ Format::datetime($a->approval_date) }}</td>
                    <td>{{ $a->user->name }} <span class="mono text-muted">({{ $a->user->username }})</span></td>
                    <td><x-status-badge :status="$a->approval_status" /></td>
                    <td>{{ $a->approver->name }}</td>
                    <td class="wrap text-muted">{{ $a->notes ?? '—' }}</td>
                </tr>
            @empty
                <tr class="empty-row"><td colspan="5">Belum ada riwayat persetujuan.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @include('partials.pager', ['paginator' => $approvals, 'label' => 'keputusan'])
</section>
@endsection
