<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') – {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<div class="auth">
    <section class="auth-panel">
        <div class="d-flex align-items-center gap-3">
            <span class="brand-mark" style="width:40px;height:40px;font-size:14px">PE</span>
            <div>
                <div class="fw-semibold text-white" style="font-size:15px">{{ config('app.name') }}</div>
                <div style="font-size:12.5px;color:var(--pe-side-muted)">PT ITO Seisakusho Armada · Dept. Maintenance</div>
            </div>
        </div>
        <div style="max-width:460px">
            @yield('panel')
        </div>
        <div style="font-size:12px;color:var(--pe-side-muted)">Sistem Informasi Persediaan Spare Part Dies · Versi 1.0</div>
    </section>
    <main class="auth-main">
        @yield('content')
    </main>
</div>
</body>
</html>
