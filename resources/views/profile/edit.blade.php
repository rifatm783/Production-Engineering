@extends('layouts.app')
@section('title', 'Profil Saya')
@use('App\Support\Format')

@section('content')
<div class="page-head"><div><div class="crumb">Akun</div><h1>Profil Saya</h1></div></div>

<div class="row g-3 align-items-start" style="max-width:1120px">
    <div class="col-lg-4">
        <section class="card">
            <div class="card-body d-flex gap-3 align-items-center border-bottom">
                <span class="d-flex align-items-center justify-content-center rounded-circle fw-semibold" style="width:52px;height:52px;background:#E4ECF8;color:var(--pe-blue);font-size:18px">{{ $user->initials() }}</span>
                <div><div class="fw-semibold" style="font-size:16px">{{ $user->name }}</div><div class="text-muted" style="font-size:13px">{{ $user->roleLabel() }}</div></div>
            </div>
            <div class="card-body">
                <dl class="kv">
                    <dt>Username</dt><dd class="mono">{{ $user->username }}</dd>
                    <dt>Email</dt><dd>{{ $user->email ?? '—' }}</dd>
                    <dt>Status</dt><dd><x-status-badge :status="$user->status" /></dd>
                    <dt>Bergabung</dt><dd>{{ Format::date($user->created_at) }}</dd>
                </dl>
            </div>
        </section>
    </div>
    <div class="col-lg-8 d-flex flex-column gap-3">
        <form class="card" method="POST" action="{{ route('profile.update') }}" novalidate>
            @csrf @method('PUT')
            <div class="card-header"><h2>Data akun</h2></div>
            <div class="card-body row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="name">Nama lengkap <span class="req">*</span></label>
                    <input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $user->name) }}" maxlength="100" required>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="email">Email</label>
                    <input class="form-control @error('email') is-invalid @enderror" id="email" name="email" type="email" value="{{ old('email', $user->email) }}" placeholder="opsional">
                    @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="username">Username</label>
                    <input class="form-control mono" id="username" value="{{ $user->username }}" readonly>
                    <div class="form-text">Username tidak dapat diubah.</div>
                </div>
            </div>
            <div class="card-footer d-flex justify-content-end"><button class="btn btn-primary" type="submit">Simpan perubahan</button></div>
        </form>

        <form class="card" method="POST" action="{{ route('profile.password') }}" novalidate>
            @csrf @method('PUT')
            <div class="card-header"><h2>Ubah kata sandi</h2></div>
            <div class="card-body row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="current_password">Kata sandi saat ini</label>
                    <input class="form-control @error('current_password') is-invalid @enderror" id="current_password" name="current_password" type="password" autocomplete="current-password" required>
                    @error('current_password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="password">Kata sandi baru</label>
                    <input class="form-control @error('password') is-invalid @enderror" id="password" name="password" type="password" autocomplete="new-password" required>
                    @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="password_confirmation">Ulangi kata sandi baru</label>
                    <input class="form-control" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                </div>
            </div>
            <div class="card-footer d-flex justify-content-end"><button class="btn btn-outline-secondary" type="submit">Perbarui kata sandi</button></div>
        </form>

        <section class="card">
            <div class="card-header"><h2>Aktivitas terakhir saya</h2><span class="text-muted" style="font-size:12.5px">dari audit trail</span></div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Waktu</th><th>Aktivitas</th><th>Keterangan</th></tr></thead>
                    <tbody>
                    @forelse ($logs as $log)
                        <tr><td class="text-muted">{{ Format::datetime($log->created_at) }}</td><td class="mono">{{ $log->activity }}</td><td class="wrap">{{ $log->description }}</td></tr>
                    @empty
                        <tr class="empty-row"><td colspan="3">Belum ada aktivitas.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
@endsection
