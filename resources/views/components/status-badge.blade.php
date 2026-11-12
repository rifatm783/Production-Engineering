@props(['status', 'label' => null])
@php
    $labels = \App\Models\SparePart::STOCK_LABELS + [
        'pending' => 'Menunggu persetujuan', 'active' => 'Aktif', 'rejected' => 'Ditolak', 'inactive' => 'Nonaktif',
        'approved' => 'Disetujui', 'in' => 'Masuk', 'out' => 'Keluar', 'initial' => 'Stok awal',
        'cancel_in' => 'Batal masuk', 'cancel_out' => 'Batal keluar', 'adjustment' => 'Penyesuaian opname',
        'cancelled' => 'Dibatalkan', 'match' => 'Sesuai', 'diff' => 'Selisih',
        'calculated' => 'Terhitung', 'insufficient_data' => 'Data belum mencukupi',
    ];
    $class = $status === 'insufficient_data' ? 'insufficient' : $status;
@endphp
<span {{ $attributes->merge(['class' => 'badge-st st-'.$class]) }}>{{ $label ?? ($labels[$status] ?? $status) }}</span>
