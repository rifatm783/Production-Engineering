<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Revisi wajib (Prioritas 1) dari PT:
     * - Criticality A/B/C + Criticality Assessment 5 parameter (skor 1–5).
     * - Supplier dan lead time standar di master spare part.
     * - Status hasil SS/ROP: Belum Lengkap, Perlu Review, Terverifikasi.
     * - Status pengadaan per spare part: PR, PO, Delivery, Received.
     * - Alert stok dengan tindak lanjut Acknowledged dan Resolved.
     */
    public function up(): void
    {
        Schema::table('spare_parts', function (Blueprint $t) {
            $t->string('supplier', 100)->nullable()->after('customer');
            $t->unsignedSmallInteger('standard_lead_time')->nullable()->after('supplier');
        });

        // Tingkat kritis lama (Tinggi/Sedang/Rendah) menjadi A/B/C.
        foreach (['high' => 'A', 'medium' => 'B', 'low' => 'C'] as $old => $new) {
            DB::table('spare_parts')->where('criticality', $old)->update(['criticality' => $new]);
        }

        Schema::create('criticality_assessments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('spare_part_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('production_impact');
            $t->unsignedTinyInteger('substitute_availability');
            $t->unsignedTinyInteger('procurement_lead_time');
            $t->unsignedTinyInteger('usage_frequency');
            $t->unsignedTinyInteger('part_value');
            $t->unsignedTinyInteger('total_score');
            $t->string('criticality', 1);
            $t->string('notes', 500)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->index(['spare_part_id', 'id']);
        });

        Schema::table('inventory_parameters', function (Blueprint $t) {
            $t->string('review_status', 20)->default('incomplete')->index()->after('calculation_status');
            $t->string('lead_time_source', 10)->nullable()->after('review_status');
            $t->text('validation_notes')->nullable()->after('lead_time_source');
            $t->foreignId('verified_by')->nullable()->after('validation_notes')->constrained('users')->nullOnDelete();
            $t->timestamp('verified_at')->nullable()->after('verified_by');
        });
        DB::table('inventory_parameters')->where('calculation_status', 'calculated')->update(['review_status' => 'review']);

        Schema::create('procurements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('spare_part_id')->constrained()->restrictOnDelete();
            $t->string('status', 15)->index();
            $t->unsignedInteger('quantity')->nullable();
            $t->string('pr_number', 50)->nullable();
            $t->date('pr_date')->nullable();
            $t->string('po_number', 50)->nullable();
            $t->date('po_date')->nullable();
            $t->date('delivery_date')->nullable();
            $t->date('received_date')->nullable();
            $t->string('supplier', 100)->nullable();
            $t->string('notes', 500)->nullable();
            $t->foreignId('incoming_transaction_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });

        Schema::create('stock_alerts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('spare_part_id')->constrained()->cascadeOnDelete();
            $t->string('level', 15);
            $t->timestamp('opened_at');
            $t->timestamp('acknowledged_at')->nullable();
            $t->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('acknowledge_note', 500)->nullable();
            $t->timestamp('resolved_at')->nullable()->index();
            $t->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('resolution', 10)->nullable();
            $t->string('resolution_note', 500)->nullable();
            $t->timestamps();
            $t->index(['spare_part_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_alerts');
        Schema::dropIfExists('procurements');
        Schema::table('inventory_parameters', function (Blueprint $t) {
            $t->dropConstrainedForeignId('verified_by');
            $t->dropColumn(['review_status', 'lead_time_source', 'validation_notes', 'verified_at']);
        });
        Schema::dropIfExists('criticality_assessments');
        foreach (['A' => 'high', 'B' => 'medium', 'C' => 'low'] as $old => $new) {
            DB::table('spare_parts')->where('criticality', $old)->update(['criticality' => $new]);
        }
        Schema::table('spare_parts', function (Blueprint $t) {
            $t->dropColumn(['supplier', 'standard_lead_time']);
        });
    }
};
