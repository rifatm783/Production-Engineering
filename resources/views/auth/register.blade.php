@extends('layouts.auth')
@section('title', 'Registrasi Operator')

@section('panel')
    <h1 style="font-size:26px">Alur aktivasi akun Operator</h1>
    <ol class="auth-steps">
        <li><span class="no">01</span><span><b>Isi formulir pendaftaran</b><br><span style="font-size:13px">Akun tersimpan dengan status <i>Pending</i>.</span></span></li>
        <li><span class="no">02</span><span><b>Ditinjau Admin/Supervisor</b><br><span style="font-size:13px">Pendaftaran disetujui atau ditolak.</span></span></li>
        <li><span class="no">03</span><span><b>Masuk ke sistem</b><br><span style="font-size:13px">Hanya akun berstatus <i>Aktif</i> yang dapat login.</span></span></li>
    </ol>
@endsection

@section('content')
    <form class="auth-form" style="max-width:440px" method="POST" action="{{ route('register') }}" novalidate>
        @csrf
        <h2>Registrasi Operator</h2>
        <p class="text-muted mt-1 mb-4" style="font-size:13.5px">Kolom bertanda <span class="req">*</span> wajib diisi.</p>

        <div class="mb-3">
            <label class="form-label" for="name">Nama lengkap <span class="req">*</span></label>
            <input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name') }}" maxlength="100" required>
            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="row g-3 mb-3">
            <div class="col-sm-6">
                <label class="form-label" for="username">Username <span class="req">*</span></label>
                <input class="form-control @error('username') is-invalid @enderror" id="username" name="username" value="{{ old('username') }}" maxlength="50" autocomplete="username" required>
                @error('username')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-sm-6">
                <label class="form-label" for="email">Email</label>
                <input class="form-control @error('email') is-invalid @enderror" id="email" name="email" type="email" value="{{ old('email') }}" placeholder="opsional">
                @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
        <div class="row g-3">
            <div class="col-sm-6">
                <label class="form-label" for="password">Kata sandi <span class="req">*</span></label>
                <input class="form-control @error('password') is-invalid @enderror" id="password" name="password" type="password" autocomplete="new-password" required>
                @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-sm-6">
                <label class="form-label" for="password_confirmation">Ulangi kata sandi <span class="req">*</span></label>
                <input class="form-control" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
            </div>
        </div>
        <div class="form-text mb-4">Minimal 8 karakter, kombinasi huruf dan angka.</div>
        <button class="btn btn-primary" type="submit">Kirim pendaftaran</button>
        <p class="mt-4 mb-0 text-muted" style="font-size:13.5px">Sudah punya akun? <a href="{{ route('login') }}">Masuk</a></p>
    </form>
@endsection
