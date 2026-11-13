<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Pengaturan yang dapat diubah Admin dari aplikasi (mis. batas stok hampir habis). */
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $t) {
            $t->string('key', 60)->primary();
            $t->string('value', 255)->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
