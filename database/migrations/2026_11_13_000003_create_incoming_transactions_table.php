<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Transaksi barang masuk.
     * lead_time_days (opsional) = lead time dalam HARI KERJA, sesuai
     * pencatatan perusahaan (kolom "Lead Time (Workdays)").
     * document_reference dapat diisi nomor PR, misal PR/PROD/01/2026-001.
     */
    public function up(): void
    {
        Schema::create('incoming_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_code', 30)->unique();
            $table->foreignId('spare_part_id')->constrained('spare_parts')->restrictOnDelete();
            $table->date('transaction_date')->index();
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->unsignedInteger('quantity');
            $table->string('document_reference', 100)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        // Lapisan pengaman di level database (MySQL 8 mendukung CHECK)
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE incoming_transactions ADD CONSTRAINT chk_incoming_quantity CHECK (quantity > 0)');
            DB::statement('ALTER TABLE incoming_transactions ADD CONSTRAINT chk_incoming_lead_time CHECK (lead_time_days IS NULL OR lead_time_days > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('incoming_transactions');
    }
};
