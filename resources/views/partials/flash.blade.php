@if (session('success'))
    <div class="alert alert-success" role="status">{{ session('success') }}</div>
@endif
@if (session('error'))
    <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
@endif
@error('reason')
    <div class="alert alert-danger" role="alert">Pembatalan tidak disimpan: {{ $message }}</div>
@enderror
