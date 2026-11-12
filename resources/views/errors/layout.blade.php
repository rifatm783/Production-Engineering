<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('code') – {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body class="d-flex align-items-center justify-content-center" style="min-height:100vh;padding:24px">
    <main class="card" style="max-width:480px;width:100%">
        <div class="card-body p-4">
            <div class="mono text-muted">Kode {{ trim($__env->yieldContent('code')) }}</div>
            <h1 class="mt-2 mb-2" style="font-size:20px;font-weight:600">@yield('heading')</h1>
            <p class="text-muted mb-4">@yield('message')</p>
            <a class="btn btn-primary" href="{{ url('/') }}">Kembali ke beranda</a>
        </div>
    </main>
</body>
</html>
