<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 1. Pembatalan transaksi: transaksi yang salah tidak dihapus, tetapi
     *    ditandai dibatalkan dan dibalik dengan pergerakan stok pembalik.
     * 2. Stock opname: penyesuaian stok berdasarkan hitung fisik.
     * 3. Jenis pergerakan stok diperluas: initial, in, out, cancel_in,
     *    cancel_out, adjustment (kolom diubah dari enum ke string).
     */
    public function up(): void
    {
        foreach (['incoming_transactions', 'outgoing_transactions'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dateTime('cancelled_at')->nullable()->index();
                $t->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
                $t->string('cancel_reason', 500)->nullable();
            });
        }

        Schema::table('stock_movements', function (Blueprint $t) {
            $t->string('transaction_type', 20)->change();
        });

        Schema::create('stock_adjustments', function (Blueprint $t) {
            $t->id();
            $t->string('adjustment_code', 30)->unique();
            $t->foreignId('spare_part_id')->constrained('spare_parts')->restrictOnDelete();
            $t->date('adjustment_date')->index();
            $t->unsignedInteger('system_stock');
            $t->unsignedInteger('physical_stock');
            $t->integer('difference');
            $t->string('batch_code', 30)->nullable()->index();
            $t->text('notes')->nullable();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_adjustments');

        foreach (['incoming_transactions', 'outgoing_transactions'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropConstrainedForeignId('cancelled_by');
                $t->dropColumn(['cancelled_at', 'cancel_reason']);
            });
        }
    }
};
