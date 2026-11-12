<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Hanya membuat akun Admin/Supervisor awal.
     * Tidak ada data spare part/transaksi contoh: data perusahaan diinput
     * melalui aplikasi atau fitur import Excel.
     */
    public function run(): void
    {
        $this->call(AdminSeeder::class);
    }
}
