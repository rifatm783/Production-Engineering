@extends('layouts.auth')
@section('title', 'Masuk')

@section('panel')
    <p class="mb-0">Pencatatan barang masuk dan keluar, saldo stok yang dapat ditelusuri, serta peringatan reorder berdasarkan Safety Stock dan Reorder Point.</p>
    <dl class="auth-facts">
        <div><dt>Catat</dt><dd>Masuk &amp; keluar</dd></div>
        <div><dt>Pantau</dt><dd>Stok aktual</dd></div>
        <div><dt>Kendalikan</dt><dd>SS &amp; ROP</dd></div>
    </dl>
@endsection

@section('content')
    <form class="auth-form" method="POST" action="{{ route('login') }}" novalidate>
        @csrf
        <h2>Masuk</h2>
        <p class="text-muted mt-1 mb-4" style="font-size:13.5px">Gunakan username dan kata sandi akun Anda.</p>

        @if (session('status'))
            <div class="note note-ok mb-3" role="status">{{ session('status') }}</div>
        @endif

        <div class="mb-3">
            <label class="form-label" for="username">Username</label>
            <input class="form-control @error('username') is-invalid @enderror" id="username" name="username" type="text"
                   value="{{ old('username') }}" autocomplete="username" required autofocus>
            @error('username')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="mb-3">
            <label class="form-label" for="password">Kata sandi</label>
            <input class="form-control @error('password') is-invalid @enderror" id="password" name="password" type="password" autocomplete="current-password" required>
            @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="form-check mb-4">
            <input class="form-check-input" type="checkbox" name="remember" id="remember" value="1">
            <label class="form-check-label" for="remember" style="font-size:13.5px">Ingat saya di perangkat ini</label>
        </div>
        <button class="btn btn-primary" type="submit">Masuk</button>

        <div class="note mt-4">Akun Operator baru dapat digunakan setelah disetujui oleh Admin/Supervisor. Lupa kata sandi? Minta Admin/Supervisor mereset kata sandi Anda.</div>
        <p class="mt-4 mb-0 text-muted" style="font-size:13.5px">Belum punya akun? <a href="{{ route('register') }}">Daftar sebagai Operator</a></p>
    </form>
@endsection
