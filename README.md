# Sistem Informasi Pengendalian Persediaan Spare Part Dies

Proyek Capstone Teknik Industri — Departemen Maintenance, PT ITO Seisakusho Armada.

Laravel 13 · PHP 8.3 · MySQL 8.4 · Blade + Bootstrap 5.3 · Chart.js 4 · PhpSpreadsheet · Dompdf

## Fitur

| Modul | Ringkasan |
|---|---|
| Autentikasi | Login dengan username, registrasi Operator (status *pending*), persetujuan oleh Admin/Supervisor |
| Dashboard | Ringkasan stok, grafik barang masuk/keluar 6 bulan, daftar perlu pemesanan, transaksi terbaru |
| Master spare part | Tambah/edit/nonaktifkan/hapus (hanya bila belum bertransaksi), cari, filter, import Excel |
| Barang masuk & keluar | Nomor otomatis `BM-/BK-YYYYMMDD-NNNN`, saldo diperbarui di dalam *database transaction* + *row lock* |
| Monitoring | Status: Stok kosong → Data belum mencukupi → Perlu reorder → Aman |
| Safety Stock & ROP | `SS = (Dmax×Lmax) − (Davg×Lavg)`, `ROP = (Davg×Lavg) + SS`, satuan hari kerja |
| Notifikasi reorder | Otomatis bila stok ≤ ROP atau stok = 0 |
| Riwayat & laporan | Kartu stok (stok sebelum/sesudah), 6 jenis laporan, export Excel & PDF |
| Audit trail | Semua login, perubahan data, transaksi, perhitungan, persetujuan, unduhan |

## Menjalankan di komputer lokal (Laragon)

```bash
composer install
cp .env.example .env        # lalu sesuaikan DB_* dan ADMIN_*
php artisan key:generate
php artisan migrate --seed  # membuat tabel + akun Admin/Supervisor awal
php artisan storage:link
```

Buka `http://persediaan-sparepart.test` lalu login dengan `ADMIN_USERNAME` / `ADMIN_PASSWORD` dari `.env`.
**Segera ganti kata sandi admin setelah login pertama** (menu Profil Saya).

## Pengaturan perhitungan (`.env`)

| Variabel | Bawaan | Arti |
|---|---|---|
| `INV_WORKDAYS` | `1,2,3,4,5` | Hari kerja (1 = Senin … 7 = Minggu) |
| `INV_DEMAND_BUCKET` | `month` | Agregasi Dmax: `month`, `week`, atau `day` |
| `INV_MIN_DEMAND_EVENTS` | `3` | Minimal transaksi keluar dalam periode |
| `INV_MIN_LEAD_TIME_SAMPLES` | `2` | Minimal data lead time dalam periode |
| `INV_DEFAULT_PERIOD_MONTHS` | `12` | Periode bawaan perhitungan |

Perhitungan juga dapat dijalankan dari terminal: `php artisan inventory:calculate --from=2026-01-01 --to=2026-11-12`.

## Pengujian otomatis

```bash
php artisan test
```

Pengujian memakai database SQLite di memori (tidak menyentuh database MySQL). Semua data di dalam pengujian adalah **data uji** (kode berawalan `UJI-`), bukan data perusahaan.
