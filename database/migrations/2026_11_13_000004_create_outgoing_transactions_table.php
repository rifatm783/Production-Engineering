<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Transaksi barang keluar (pemakaian spare part).
     */
    public function up(): void
    {
        Schema::create('outgoing_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_code', 30)->unique();
            $table->foreignId('spare_part_id')->constrained('spare_parts')->restrictOnDelete();
            $table->date('transaction_date')->index();
            $table->unsignedInteger('quantity');
            $table->string('die_number', 50)->nullable();
            $table->string('pic_name', 100)->nullable(); // orang yang mengambil part
            $table->string('document_reference', 100)->nullable();
            $table->text('usage_description')->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE outgoing_transactions ADD CONSTRAINT chk_outgoing_quantity CHECK (quantity > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('outgoing_transactions');
    }
};
