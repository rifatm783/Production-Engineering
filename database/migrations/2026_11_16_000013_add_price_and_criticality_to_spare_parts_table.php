<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Permintaan perusahaan: harga satuan dan tingkat kritis per spare part,
     * diisi sendiri oleh pengguna (formulir master atau import Excel).
     */
    public function up(): void
    {
        Schema::table('spare_parts', function (Blueprint $t) {
            $t->decimal('unit_price', 15, 2)->nullable()->after('unit');
            $t->timestamp('price_updated_at')->nullable()->after('unit_price');
            $t->string('criticality', 10)->nullable()->index()->after('price_updated_at');
        });
    }

    public function down(): void
    {
        Schema::table('spare_parts', function (Blueprint $t) {
            $t->dropIndex(['criticality']);
            $t->dropColumn(['unit_price', 'price_updated_at', 'criticality']);
        });
    }
};
