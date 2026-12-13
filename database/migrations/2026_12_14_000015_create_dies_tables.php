<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Monitoring preventive die (permintaan PT, mengikuti papan "Monitoring Shot"):
     * - dies          : master die + Std Shot, shot After (preventive terakhir), shot Running, tanggal D.Mtc.
     * - die_shot_logs : riwayat setiap pembaruan shot, masuk maintenance, dan preventive selesai.
     *
     * Hanya MENAMBAH dua tabel baru. Tabel spare_parts dan tabel lain tidak diubah.
     * Hubungan ke spare part memakai kolom die_number yang sudah ada di spare_parts.
     */
    public function up(): void
    {
        Schema::create('dies', function (Blueprint $t) {
            $t->id();
            $t->string('die_number', 50)->unique();
            $t->string('customer', 100)->nullable();
            $t->string('product_name', 150)->nullable();
            $t->string('product_number', 100)->nullable();
            $t->unsignedInteger('std_shot');
            $t->unsignedTinyInteger('tolerance_percent')->default(10);
            $t->unsignedBigInteger('after_shot')->nullable();
            $t->unsignedBigInteger('running_shot')->default(0);
            $t->date('running_recorded_on')->nullable();
            $t->date('maintenance_date_in')->nullable();
            $t->date('maintenance_target_date')->nullable();
            $t->date('last_preventive_on')->nullable();
            $t->string('location', 100)->nullable();
            $t->string('notes', 500)->nullable();
            $t->boolean('is_active')->default(true)->index();
            $t->timestamps();
        });

        Schema::create('die_shot_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('die_id')->constrained('dies')->cascadeOnDelete();
            $t->string('type', 20);
            $t->unsignedBigInteger('previous_running')->nullable();
            $t->unsignedBigInteger('running_shot')->nullable();
            $t->unsignedBigInteger('after_shot')->nullable();
            $t->date('recorded_on');
            $t->string('notes', 500)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['die_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('die_shot_logs');
        Schema::dropIfExists('dies');
    }
};
