<?php

/*
|--------------------------------------------------------------------------
| Pengaturan perhitungan Safety Stock & Reorder Point
|--------------------------------------------------------------------------
|
| SS  = (Dmax x Lmax) - (Davg x Lavg)
| ROP = (Davg x Lavg) + SS
|
| Satuan dibuat konsisten: lead time dicatat perusahaan dalam HARI KERJA,
| sehingga pemakaian (Davg, Dmax) juga dihitung PER HARI KERJA.
|
*/

return [

    // Hari kerja (ISO-8601: 1 = Senin ... 7 = Minggu). Sesuaikan dengan
    // kalender kerja perusahaan, misalnya [1,2,3,4,5,6] bila Sabtu masuk.
    'workdays' => array_map('intval', explode(',', env('INV_WORKDAYS', '1,2,3,4,5'))),

    // Periode agregasi untuk Dmax.
    // 'month' : Dmax = pemakaian bulan tertinggi / jumlah hari kerja bulan tsb.
    // 'week'  : Dmax = pemakaian minggu tertinggi / jumlah hari kerja minggu tsb.
    // 'day'   : Dmax = pemakaian harian tertinggi (definisi harian murni).
    'demand_bucket' => env('INV_DEMAND_BUCKET', 'month'),

    // Batas minimum data agar SS/ROP boleh dihitung.
    'min_demand_events' => (int) env('INV_MIN_DEMAND_EVENTS', 3),
    'min_lead_time_samples' => (int) env('INV_MIN_LEAD_TIME_SAMPLES', 2),

    // Batas bawaan stok "hampir habis" (0 < stok ≤ batas). Dapat diubah
    // Admin dari halaman Monitoring; nilai di sana yang dipakai.
    'low_stock_threshold' => (int) env('INV_LOW_STOCK_THRESHOLD', 1),

    // Panjang periode historis bawaan (bulan) saat menekan "Hitung ulang".
    'default_period_months' => (int) env('INV_DEFAULT_PERIOD_MONTHS', 12),
];
