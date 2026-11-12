<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Data perusahaan berisi part code sampai 52 karakter
     * (contoh: SJ-C8L16-90-P14.12-W7.12-A3.09-B3.08-R1.00-S2.00-SKC),
     * sehingga panjang kolom diperbesar dari 50 menjadi 100.
     */
    public function up(): void
    {
        Schema::table('spare_parts', function (Blueprint $table) {
            $table->string('part_code', 100)->change();
        });
    }

    public function down(): void
    {
        Schema::table('spare_parts', function (Blueprint $table) {
            $table->string('part_code', 50)->change();
        });
    }
};
