<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hasil perhitungan Safety Stock & Reorder Point per spare part.
     * Satuan: demand = unit per hari, lead time = hari.
     * Jika data tidak mencukupi: calculation_status = insufficient_data
     * dan safety_stock / reorder_point dibiarkan NULL (tidak diisi asumsi).
     */
    public function up(): void
    {
        Schema::create('inventory_parameters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('spare_part_id')->unique()->constrained('spare_parts')->restrictOnDelete();
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->decimal('average_daily_demand', 12, 4)->nullable();
            $table->decimal('maximum_daily_demand', 12, 4)->nullable();
            $table->decimal('average_lead_time', 8, 2)->nullable();
            $table->decimal('maximum_lead_time', 8, 2)->nullable();
            $table->unsignedInteger('demand_data_points')->default(0);
            $table->unsignedInteger('lead_time_data_points')->default(0);
            $table->decimal('safety_stock', 12, 2)->nullable();
            $table->decimal('reorder_point', 12, 2)->nullable();
            $table->enum('calculation_status', ['calculated', 'insufficient_data'])->default('insufficient_data');
            $table->dateTime('calculated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_parameters');
    }
};
