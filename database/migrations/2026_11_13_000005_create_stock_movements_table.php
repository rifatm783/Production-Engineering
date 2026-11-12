<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kartu stok: setiap perubahan saldo dicatat di sini.
     * transaction_type: initial = stok awal,
     *                   in      = reference_id -> incoming_transactions.id,
     *                   out     = reference_id -> outgoing_transactions.id
     */
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('spare_part_id')->constrained('spare_parts')->restrictOnDelete();
            $table->enum('transaction_type', ['initial', 'in', 'out']);
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->date('movement_date');
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('stock_before');
            $table->unsignedInteger('stock_after');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['spare_part_id', 'movement_date']);
            $table->index(['transaction_type', 'reference_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
