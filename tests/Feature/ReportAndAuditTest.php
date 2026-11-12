<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Skenario 15 & 17: laporan dan audit trail. */
class ReportAndAuditTest extends TestCase
{
    use RefreshDatabase;

    private function seedData(): void
    {
        $part = app(StockService::class)->createSparePart([
            'unique_code' => 'UJI-R1', 'part_code' => 'PC-R1', 'part_name' => 'Pilot Punch', 'die_number' => '90001',
            'customer' => null, 'unit' => 'pcs', 'initial_stock' => 2, 'status' => 'active',
        ]);
        app(StockService::class)->recordIncoming(['spare_part_id' => $part->id, 'transaction_date' => now()->toDateString(), 'quantity' => 3]);
        app(StockService::class)->recordOutgoing(['spare_part_id' => $part->id, 'transaction_date' => now()->toDateString(), 'quantity' => 1]);
    }

    public function test_semua_jenis_laporan_tampil_sesuai_database(): void
    {
        $this->actingAs(User::factory()->create());
        $this->seedData();

        $this->get(route('reports.index', ['type' => 'stock']))->assertOk()->assertSee('UJI-R1')->assertSee('Pilot Punch');
        $this->get(route('reports.index', ['type' => 'incoming']))->assertOk()->assertSee('BM-'.now()->format('Ymd').'-0001');
        $this->get(route('reports.index', ['type' => 'outgoing']))->assertOk()->assertSee('BK-'.now()->format('Ymd').'-0001');
        $this->get(route('reports.index', ['type' => 'empty']))->assertOk()->assertDontSee('UJI-R1');
        $this->get(route('reports.index', ['type' => 'below_rop']))->assertOk();
        $this->get(route('reports.index', ['type' => 'history']))->assertOk()->assertSee('STOK-AWAL');
    }

    public function test_export_excel_dan_pdf(): void
    {
        if (! class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class) || ! class_exists(\Dompdf\Dompdf::class)) {
            $this->markTestSkipped('Paket PhpSpreadsheet/Dompdf belum terpasang.');
        }

        $this->actingAs(User::factory()->create());
        $this->seedData();

        $excel = $this->get(route('reports.export', ['format' => 'excel', 'type' => 'stock']));
        $excel->assertOk();
        $this->assertStringContainsString('spreadsheetml', $excel->headers->get('Content-Type'));
        $this->assertStringStartsWith('PK', $excel->streamedContent());

        $pdf = $this->get(route('reports.export', ['format' => 'pdf', 'type' => 'incoming']));
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_audit_trail_mencatat_pelaku_dan_aktivitas(): void
    {
        $admin = User::factory()->admin()->create(['username' => 'admin.uji']);
        $this->post('/login', ['username' => 'admin.uji', 'password' => 'password123']);
        $this->seedData();

        foreach (['auth.login', 'spare_part.create', 'incoming.create', 'outgoing.create'] as $activity) {
            $this->assertDatabaseHas('activity_logs', ['activity' => $activity, 'user_id' => $admin->id]);
        }

        $this->get(route('audit.index'))->assertOk()->assertSee('incoming.create');
        $this->assertGreaterThanOrEqual(4, ActivityLog::count());
    }

    public function test_halaman_lain_tampil_tanpa_error(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $this->seedData();

        foreach ([route('spare-parts.create'), route('spare-parts.import'), route('spare-parts.edit', \App\Models\SparePart::first()),
                     route('accounts.index'), route('profile.edit'), route('history.index', ['type' => 'out'])] as $url) {
            $this->get($url)->assertOk();
        }
    }
}
