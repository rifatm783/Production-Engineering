@extends('layouts.app')
@section('title', 'Manajemen Akun')
@use('App\Support\Format')
@use('App\Models\User')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb">Akun · khusus Admin/Supervisor</div>
        <h1>Manajemen Akun</h1>
        <p class="page-sub">Tinjau pendaftaran Operator. Akun yang belum disetujui tidak dapat login. Menu ini tidak tampil untuk Operator.</p>
    </div>
</div>

<section class="card mb-3">
    <nav class="tabs" aria-label="Status akun">
        @foreach (User::STATUS_LABELS as $key => $label)
            <a href="{{ route('accounts.index', ['status' => $key]) }}" class="{{ $status === $key ? 'active' : '' }}">{{ $label }} <span class="n">{{ $counts[$key] ?? 0 }}</span></a>
        @endforeach
    </nav>
    @error('notes')<div class="note note-err m-3">{{ $message }}</div>@enderror
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Nama</th><th>Username</th><th>Email</th><th>Role</th><th>Tanggal registrasi</th><th>Status</th>@if ($status === 'pending')<th class="num">Aksi</th>@endif</tr></thead>
            <tbody>
            @forelse ($users as $u)
                <tr>
                    <td class="fw-medium">{{ $u->name }}</td>
                    <td class="mono">{{ $u->username }}</td>
                    <td class="text-muted">{{ $u->email ?? '—' }}</td>
                    <td>{{ $u->roleLabel() }}</td>
                    <td>{{ Format::datetime($u->created_at) }}</td>
                    <td><x-status-badge :status="$u->status" /></td>
                    @if ($status === 'pending')
                        <td class="num">
                            <div class="d-inline-flex gap-1">
                                <form method="POST" action="{{ route('accounts.approve', $u) }}" onsubmit="return confirm({{ Js::from('Setujui akun '.$u->username.'?') }})">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-success" type="submit">Setujui</button>
                                </form>
                                <button class="btn btn-sm btn-outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#reject-{{ $u->id }}">Tolak</button>
                            </div>
                            <div class="modal fade text-start" id="reject-{{ $u->id }}" tabindex="-1" aria-labelledby="reject-title-{{ $u->id }}" aria-hidden="true">
                                <div class="modal-dialog">
                                    <form class="modal-content" method="POST" action="{{ route('accounts.reject', $u) }}">
                                        @csrf
                                        <div class="modal-header"><h2 class="modal-title fs-6" id="reject-title-{{ $u->id }}">Tolak pendaftaran {{ $u->username }}</h2>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
                                        <div class="modal-body" style="white-space:normal">
                                            <label class="form-label" for="notes-{{ $u->id }}">Alasan penolakan <span class="req">*</span></label>
                                            <textarea class="form-control" id="notes-{{ $u->id }}" name="notes" rows="3" maxlength="500" required></textarea>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                                            <button type="submit" class="btn btn-outline-danger">Tolak pendaftaran</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </td>
                    @endif
                </tr>
            @empty
                <tr class="empty-row"><td colspan="7">Tidak ada akun dengan status ini.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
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
