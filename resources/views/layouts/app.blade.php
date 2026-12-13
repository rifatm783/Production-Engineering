<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') – {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @stack('head')
</head>
<body>
@php
    $icons = [
        'dash' => 'M4 4h7v7H4zM13 4h7v4h-7zM13 10h7v10h-7zM4 13h7v7H4z',
        'master' => 'M4 7l8-4 8 4-8 4-8-4zM4 7v10l8 4 8-4V7M12 11v10',
        'in' => 'M12 4v11M7 10l5 5 5-5M5 20h14',
        'out' => 'M12 15V4M7 9l5-5 5 5M5 20h14',
        'mon' => 'M3 12h4l3-7 4 14 3-7h4',
        'ss' => 'M6 3h12v18H6zM9 7h6M9 12h6M9 16h3',
        'notif' => 'M6 16v-5a6 6 0 0 1 12 0v5l2 2H4zM10 21h4',
        'proc' => 'M3 6h2l2 10h11l2-7H7M9 20a1 1 0 1 0 0-2 1 1 0 0 0 0 2zM17 20a1 1 0 1 0 0-2 1 1 0 0 0 0 2z',
        'hist' => 'M12 7v5l3 2M12 21a9 9 0 1 1 0-18 9 9 0 0 1 0 18z',
        'rep' => 'M7 3h7l5 5v13H7zM14 3v5h5M10 13h6M10 17h6',
        'acc' => 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21v-1a6 6 0 0 1 12 0v1M16 4a4 4 0 0 1 0 7M22 21v-1a6 6 0 0 0-4-5.6',
        'audit' => 'M9 4h6l1 2h3v15H5V6h3zM9 12l2 2 4-4',
        'opname' => 'M4 5h16v14H4zM8 9h8M8 13h5M15 15l2 2 3-4',
        'file' => 'M4 4h6l2 3h8v13H4zM12 11v6M9 14l3-3 3 3',
        'die' => 'M4 6h16v4H4zM6 10v8h12v-8M9 14h6M12 2v4',
        'prof' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM5 21a7 7 0 0 1 14 0',
    ];
    $menu = [
        'Utama' => [
            ['dash', 'Dashboard', 'dashboard', 'dashboard'],
        ],
        'Inventori' => [
            ['master', 'Master Spare Part', 'spare-parts.index', 'spare-parts.*'],
            ['in', 'Barang Masuk', 'incoming.index', 'incoming.*'],
            ['out', 'Barang Keluar', 'outgoing.index', 'outgoing.*'],
            ['opname', 'Stock Opname', 'opname.index', 'opname.*'],
            ['mon', 'Monitoring Persediaan', 'monitoring.index', 'monitoring.*'],
        ],
        'Pengendalian' => [
            ['ss', 'Safety Stock & ROP', 'parameters.index', 'parameters.*'],
            ['notif', 'Notifikasi Reorder', 'notifications.index', 'notifications.*'],
            ['proc', 'Pengadaan (PR/PO)', 'procurements.index', 'procurements.*'],
            ['die', 'Preventive Die', 'dies.index', 'dies.*'],
        ],
        'Data' => [
            ['hist', 'Riwayat Transaksi', 'history.index', 'history.*'],
            ['rep', 'Laporan', 'reports.index', 'reports.*'],
            ['file', 'Berkas Unggahan', 'uploads.index', 'uploads.*'],
        ],
    ];
    $account = [['prof', 'Profil Saya', 'profile.edit', 'profile.*']];
    if (auth()->user()->isAdmin()) {
        array_unshift($account, ['acc', 'Manajemen Akun', 'accounts.index', 'accounts.*'], ['audit', 'Audit Trail', 'audit.index', 'audit.*']);
    }
    $menu['Akun'] = $account;
@endphp
<div class="app">
    <nav class="side" aria-label="Menu utama">
        <div class="d-flex align-items-start gap-2">
            <a class="brand flex-grow-1" href="{{ route('dashboard') }}">
                <span class="brand-mark">PE</span>
                <span><b>{{ config('app.name') }}</b></span>
            </a>
            <button class="side-toggle d-lg-none" type="button" data-bs-toggle="collapse" data-bs-target="#sideMenu" aria-controls="sideMenu" aria-expanded="false" aria-label="Buka menu">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                @if ($reorderCount > 0)<span class="side-count ms-1">{{ $reorderCount }}</span>@endif
            </button>
        </div>
        <div class="collapse d-lg-flex flex-column side-menu" id="sideMenu">
        @foreach ($menu as $group => $items)
            <div class="nav-head">{{ $group }}</div>
            @foreach ($items as [$icon, $label, $route, $pattern])
                <a href="{{ route($route) }}" class="side-link {{ request()->routeIs($pattern) ? 'active' : '' }}" @if(request()->routeIs($pattern)) aria-current="page" @endif>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icons[$icon] }}"/></svg>
                    <span>{{ $label }}</span>
                    @if ($icon === 'notif' && $reorderCount > 0)
                        <span class="side-count" title="{{ $reorderCount }} spare part perlu ditindaklanjuti">{{ $reorderCount }}</span>
                    @endif
                </a>
            @endforeach
        @endforeach
        <div class="side-me">
            <b>{{ auth()->user()->name }}</b>
            {{ auth()->user()->roleLabel() }} ·
            <form method="POST" action="{{ route('logout') }}" class="d-inline">
                @csrf
                <button type="submit">Keluar</button>
            </form>
        </div>
        </div>
    </nav>

    <div class="main">
        <header class="topbar">
            <form method="GET" action="{{ route('monitoring.index') }}" role="search">
                <input class="form-control" type="search" name="q" value="{{ request()->routeIs('monitoring.*') ? request('q') : '' }}" placeholder="Cari unique code, part code, atau nama…" aria-label="Cari spare part">
            </form>
            <div class="topbar-right">
                <span>{{ now()->locale('id')->translatedFormat('l, d F Y') }}</span>
                <span>{{ auth()->user()->name }} · {{ auth()->user()->roleLabel() }}</span>
            </div>
        </header>

        <main class="content">
            @include('partials.flash')
            @yield('content')
        </main>
    </div>
</div>
{{-- Dialog (modal) diletakkan langsung di <body> agar tidak tertutup tabel/scroll --}}
@stack('modals')
<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
@stack('scripts')
</body>
</html>
