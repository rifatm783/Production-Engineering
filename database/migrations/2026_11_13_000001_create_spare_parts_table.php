<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Master data spare part dies.
     * current_stock TIDAK diinput manual: hanya diubah oleh sistem
     * melalui transaksi barang masuk/keluar (lihat stock_movements).
     */
    public function up(): void
    {
        Schema::create('spare_parts', function (Blueprint $table) {
            $table->id();
            $table->string('unique_code', 50)->unique();
            $table->string('part_code', 50)->index();
            $table->string('part_name', 150);
            $table->string('die_number', 50)->nullable()->index(); // teks: ada format 20017/18, 21020-2
            $table->string('customer', 50)->nullable()->index();
            $table->string('unit', 20)->default('pcs');
            $table->unsignedInteger('initial_stock')->default(0);
            $table->unsignedInteger('current_stock')->default(0);
            $table->enum('status', ['active', 'inactive'])->default('active')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spare_parts');
    }
};
