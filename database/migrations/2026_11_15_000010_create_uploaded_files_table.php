<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Arsip semua file yang diunggah ke aplikasi (import master, upload
     * opname, import data awal, dokumen pendukung) agar dapat diperiksa ulang.
     * File disimpan di storage/app/private/uploads (tidak dapat diakses
     * langsung dari internet; hanya lewat aplikasi setelah login).
     */
    public function up(): void
    {
        Schema::create('uploaded_files', function (Blueprint $t) {
            $t->id();
            $t->string('category', 30)->index();
            $t->string('status', 20)->index();
            $t->string('original_name');
            $t->string('path');
            $t->string('extension', 10);
            $t->string('mime_type', 120)->nullable();
            $t->unsignedBigInteger('size');
            $t->string('checksum', 64)->nullable();
            $t->string('reference', 50)->nullable()->index();
            $t->text('summary')->nullable();
            $t->string('notes', 500)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('uploaded_files');
    }
};
