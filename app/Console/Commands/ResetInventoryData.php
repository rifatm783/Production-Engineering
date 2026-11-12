<?php

namespace App\Console\Commands;

use App\Services\ActivityLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mengosongkan seluruh data persediaan (spare part, transaksi, kartu stok,
 * opname, SS/ROP) TANPA menghapus akun pengguna. Hanya untuk persiapan
 * sebelum sistem dipakai resmi, misalnya mengganti data awal dengan data terbaru.
 */
class ResetInventoryData extends Command
{
    protected $signature = 'inventory:reset-data
        {--yes : Lewati pertanyaan konfirmasi}
        {--izinkan-production : Wajib bila APP_ENV=production}';

    protected $description = 'Mengosongkan data persediaan (akun pengguna tetap) sebelum import data awal ulang';

    public function handle(): int
    {
        if (app()->isProduction() && ! $this->option('izinkan-production')) {
            $this->error('Ditolak: aplikasi berjalan di production. Tambahkan --izinkan-production bila benar-benar yakin.');

            return self::FAILURE;
        }

        if (! $this->option('yes') && ! $this->confirm('Semua spare part, transaksi, kartu stok, opname, dan SS/ROP akan DIHAPUS. Lanjutkan?')) {
            return self::FAILURE;
        }

        $tables = ['stock_movements', 'stock_adjustments', 'incoming_transactions', 'outgoing_transactions', 'inventory_parameters', 'spare_parts'];
        $counts = [];
        DB::transaction(function () use ($tables, &$counts) {
            foreach ($tables as $t) {
                if (Schema::hasTable($t)) {
                    $counts[$t] = DB::table($t)->count();
                    DB::table($t)->delete();
                }
            }
        });

        ActivityLogger::log('inventory.reset', 'Data persediaan dikosongkan sebelum import data awal ulang.', null, $counts);
        foreach ($counts as $t => $n) {
            $this->line(str_pad($t, 24).$n.' baris dihapus');
        }
        $this->info('Selesai. Akun pengguna tidak berubah.');

        return self::SUCCESS;
    }
}
