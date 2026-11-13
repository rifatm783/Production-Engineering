<?php

namespace Tests\Feature;

use App\Models\CriticalityAssessment;
use App\Models\InventoryParameter;
use App\Models\Procurement;
use App\Models\SparePart;
use App\Models\StockAlert;
use App\Models\User;
use App\Services\InventoryCalculator;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Revisi wajib (Prioritas 1) dari PT. Semua data adalah data uji (UJI-). */
class RevisionPriorityOneTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private StockService $stock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
        $this->stock = app(StockService::class);
    }

    private function part(string $code, int $initial, array $extra = []): SparePart
    {
        $p = $this->stock->createSparePart([
            'unique_code' => $code, 'part_code' => 'PC-'.$code, 'part_name' => 'Part '.$code, 'die_number' => null,
            'customer' => null, 'unit' => 'pcs', 'initial_stock' => $initial, 'status' => 'active',
        ], '2026-01-01');
        if ($extra) {
            $p->update($extra);
        }

        return $p->fresh();
    }

    private function param(SparePart $p, float $ss, float $rop): void
    {
        InventoryParameter::create(['spare_part_id' => $p->id, 'safety_stock' => $ss, 'reorder_point' => $rop,
            'calculation_status' => 'calculated', 'review_status' => 'review', 'calculated_at' => now()]);
        app(\App\Services\AlertService::class)->sync();
    }

    private function statuses(): array
    {
        return SparePart::query()->withStockStatus()->get()->pluck('stock_status', 'unique_code')->all();
    }

    // No. 9, 10, 12
    public function test_status_berbasis_ss_dan_rop_serta_terpisah_dari_status_data(): void
    {
        foreach (['UJI-OUT' => 0, 'UJI-CRIT' => 2, 'UJI-SS' => 3, 'UJI-WARN' => 5, 'UJI-AMAN' => 9, 'UJI-NODATA' => 1] as $code => $stock) {
            $p = $this->part($code, $stock);
            if ($code !== 'UJI-NODATA') {
                $this->param($p, 3, 6);
            }
        }
        $s = $this->statuses();
        $this->assertSame('empty', $s['UJI-OUT']);
        $this->assertSame('critical', $s['UJI-CRIT']);
        $this->assertSame('critical', $s['UJI-SS']);       // stok = SS → Critical
        $this->assertSame('reorder', $s['UJI-WARN']);      // SS < stok ≤ ROP → Warning
        $this->assertSame('safe', $s['UJI-AMAN']);
        $this->assertSame('insufficient', $s['UJI-NODATA']); // stok 1 tanpa ROP: tidak lagi "hampir habis"

        $this->get(route('monitoring.index'))->assertOk()
            ->assertSee('Stock Out')->assertSee('Critical')->assertSee('Warning')->assertSee('Perlu Review')->assertSee('Belum Lengkap');
        $this->get(route('monitoring.index', ['review' => 'incomplete']))->assertSee('UJI-NODATA')->assertDontSee('UJI-WARN');
    }

    // No. 6, 7
    public function test_criticality_assessment_lima_parameter_menentukan_a_b_c(): void
    {
        $p = $this->part('UJI-ASS', 4);
        $scores = ['production_impact' => 5, 'substitute_availability' => 4, 'procurement_lead_time' => 4, 'usage_frequency' => 3, 'part_value' => 3];
        $this->post(route('assessments.store', $p), $scores + ['notes' => 'Uji'])->assertRedirect(route('spare-parts.show', $p));
        $this->assertSame('A', $p->fresh()->criticality); // 19
        $this->assertSame(19, CriticalityAssessment::sole()->total_score);

        $this->post(route('assessments.store', $p), array_map(fn () => 3, $scores));
        $this->assertSame('B', $p->fresh()->criticality); // 15
        $this->post(route('assessments.store', $p), array_map(fn () => 2, $scores));
        $this->assertSame('C', $p->fresh()->criticality); // 10

        $this->post(route('assessments.store', $p), ['production_impact' => 6] + $scores)->assertSessionHasErrors('production_impact');
        $this->get(route('assessments.create', $p))->assertOk()->assertSee('Riwayat penilaian')->assertSee('Dampak ke produksi');
        $this->get(route('spare-parts.show', $p))->assertSee('skor 10/25');
        $this->assertSame('A', CriticalityAssessment::classify(19));
        $this->assertSame('B', CriticalityAssessment::classify(13));
        $this->assertSame('C', CriticalityAssessment::classify(12));
    }

    // No. 8
    public function test_supplier_dan_lead_time_standar_di_master(): void
    {
        $p = $this->part('UJI-SUP', 1);
        $this->put(route('spare-parts.update', $p), [
            'unique_code' => 'UJI-SUP', 'part_code' => 'PC-UJI-SUP', 'part_name' => 'Part UJI-SUP', 'unit' => 'pcs',
            'initial_stock' => 1, 'status' => 'active', 'supplier' => 'PT Pemasok Uji', 'standard_lead_time' => 15, 'criticality' => 'B',
        ])->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertSame(['PT Pemasok Uji', 15, 'B'], [$p->supplier, $p->standard_lead_time, $p->criticality]);
        $this->get(route('spare-parts.show', $p))->assertSee('PT Pemasok Uji')->assertSee('15 hari kerja');

        $this->put(route('spare-parts.update', $p), [
            'unique_code' => 'UJI-SUP', 'part_code' => 'PC-UJI-SUP', 'part_name' => 'Part UJI-SUP', 'unit' => 'pcs',
            'initial_stock' => 1, 'status' => 'active', 'standard_lead_time' => 0, 'criticality' => 'Z',
        ])->assertSessionHasErrors(['standard_lead_time', 'criticality']);
    }

    // No. 13, 14, 15
    public function test_perhitungan_ss_rop_validasi_dan_status_hasil(): void
    {
        $a = $this->part('UJI-AKT', 100);
        $b = $this->part('UJI-STD', 100, ['standard_lead_time' => 10]);
        $c = $this->part('UJI-KURANG', 100);
        foreach ([$a, $b, $c] as $p) {
            foreach (['2026-02-10', '2026-03-10', '2026-04-14'] as $d) {
                $this->stock->recordOutgoing(['spare_part_id' => $p->id, 'transaction_date' => $d, 'quantity' => 4]);
            }
        }
        foreach (['2026-02-20' => 6, '2026-04-20' => 8] as $d => $lt) {
            $this->stock->recordIncoming(['spare_part_id' => $a->id, 'transaction_date' => $d, 'quantity' => 1, 'lead_time_days' => $lt]);
        }

        $calc = app(InventoryCalculator::class);
        $from = Carbon::parse('2026-01-01');
        $to = Carbon::parse('2026-06-30');
        $pa = $calc->calculate($a, $from, $to);
        $pb = $calc->calculate($b, $from, $to);
        $pc = $calc->calculate($c, $from, $to);

        $this->assertSame(['calculated', 'review', 'actual'], [$pa->calculation_status, $pa->review_status, $pa->lead_time_source]);
        $this->assertSame(['calculated', 'review', 'standard'], [$pb->calculation_status, $pb->review_status, $pb->lead_time_source]);
        $this->assertEquals(10.0, (float) $pb->average_lead_time);
        $this->assertEquals(10.0, (float) $pb->maximum_lead_time);
        $this->assertSame(['insufficient_data', 'incomplete'], [$pc->calculation_status, $pc->review_status]);
        $this->assertNull($pc->reorder_point);
        $this->assertGreaterThanOrEqual(0, (float) $pa->safety_stock);
        $this->assertGreaterThanOrEqual((float) $pa->safety_stock, (float) $pa->reorder_point);
        $this->assertTrue(collect($pa->validation_notes)->contains(fn ($n) => str_contains($n[1], 'Satuan konsisten')));
        $this->assertTrue(collect($pb->validation_notes)->contains(fn ($n) => $n[0] === 'warn' && str_contains($n[1], 'lead time standar')));

        // Verifikasi oleh Admin; tetap terverifikasi bila hasil hitung ulang sama.
        $this->post(route('parameters.verify', $a))->assertSessionHas('success');
        $this->assertSame('verified', $pa->fresh()->review_status);
        $this->assertSame('verified', $calc->calculate($a->fresh(), $from, $to)->review_status);
        $this->post(route('parameters.verify', $c))->assertStatus(422);

        // Periode terlalu pendek → Belum Lengkap.
        $short = $calc->calculate($a->fresh(), Carbon::parse('2026-04-01'), Carbon::parse('2026-04-14'));
        $this->assertSame('incomplete', $short->review_status);

        // Operator tidak boleh memverifikasi.
        $this->actingAs(User::factory()->create(['role' => 'operator', 'status' => 'active']));
        $this->post(route('parameters.verify', $b))->assertForbidden();
    }

    // No. 16, 17, 18
    public function test_alert_prioritas_acknowledge_resolve_dan_pengadaan_sampai_received(): void
    {
        $a = $this->part('UJI-PA', 0, ['criticality' => 'A']);
        $c = $this->part('UJI-PC', 2, ['criticality' => 'C']);
        $this->param($c, 1, 4); // Warning, C → P3
        app(\App\Services\AlertService::class)->sync();

        $this->assertSame(1, SparePart::priority('empty', 'A'));
        $this->assertSame(3, SparePart::priority('reorder', 'C'));
        $this->get(route('notifications.index'))->assertOk()->assertSeeInOrder(['P1 · Mendesak', 'UJI-PA', 'P3 · Normal', 'UJI-PC'])
            ->assertSee('Belum Request');

        $alert = StockAlert::where('spare_part_id', $a->id)->sole();
        $this->post(route('alerts.acknowledge', $alert), ['note' => 'Dicek gudang'])->assertSessionHas('success');
        $this->assertNotNull($alert->fresh()->acknowledged_at);

        // PR → PO → Delivery → Received (lewat barang masuk).
        $this->post(route('procurements.store'), ['spare_part_id' => $a->id, 'pr_number' => 'PR-UJI-1', 'pr_date' => '2026-11-02', 'quantity' => 5])
            ->assertSessionHas('success');
        $proc = Procurement::sole();
        $this->assertSame('pr', $proc->status);
        $this->post(route('procurements.store'), ['spare_part_id' => $a->id, 'pr_date' => '2026-11-02', 'quantity' => 1])->assertSessionHas('error');
        $this->put(route('procurements.update', $proc), ['status' => 'po'])->assertSessionHasErrors(['po_number', 'po_date']);
        $this->put(route('procurements.update', $proc), ['status' => 'po', 'po_number' => 'PO-UJI-1', 'po_date' => '2026-11-04'])->assertSessionHas('success');
        $this->put(route('procurements.update', $proc), ['status' => 'delivery', 'po_number' => 'PO-UJI-1', 'po_date' => '2026-11-04', 'delivery_date' => '2026-11-12']);
        $this->assertSame('delivery', $proc->fresh()->status);
        $this->get(route('notifications.index'))->assertSee('Delivery');
        $this->get(route('dashboard'))->assertSee('PR / PO belum selesai');

        Carbon::setTestNow('2026-11-13 10:00:00');
        $this->get(route('incoming.index', ['procurement' => $proc->id]))->assertOk()->assertSee('PO PO-UJI-1')->assertSee('9 hari kerja');
        $this->post(route('incoming.store'), [
            'spare_part_id' => $a->id, 'transaction_date' => '2026-11-13', 'quantity' => 5, 'lead_time_days' => 9, 'procurement_id' => $proc->id,
        ])->assertSessionHas('success');
        Carbon::setTestNow();
        $proc->refresh();
        $this->assertSame('received', $proc->status);
        $this->assertNotNull($proc->incoming_transaction_id);
        $this->assertSame(5, $a->fresh()->current_stock);

        // Stok tidak lagi Stock Out → alert tertutup otomatis.
        $this->assertSame(StockAlert::RES_AUTO, $alert->fresh()->resolution);

        // Resolve manual: wajib catatan; tidak dibuka ulang selama tingkat sama.
        $warn = StockAlert::where('spare_part_id', $c->id)->open()->sole();
        $this->post(route('alerts.resolve', $warn), ['note' => ''])->assertSessionHasErrors('note');
        $this->post(route('alerts.resolve', $warn), ['note' => 'Stok cukup sampai PR berikut'])->assertSessionHas('success');
        app(\App\Services\AlertService::class)->sync();
        $this->assertSame(0, StockAlert::where('spare_part_id', $c->id)->open()->count());
        // Tingkat naik (Warning → Critical) → alert baru.
        $this->stock->recordOutgoing(['spare_part_id' => $c->id, 'transaction_date' => now()->toDateString(), 'quantity' => 1]);
        $this->assertSame('critical', StockAlert::where('spare_part_id', $c->id)->open()->sole()->level);

        $this->get(route('procurements.index', ['status' => 'all']))->assertOk()->assertSee('PO-UJI-1')->assertSee('Received');
        $this->get(route('reports.index', ['type' => 'procurement', 'from' => '2026-01-01', 'to' => now()->toDateString()]))->assertOk()->assertSee('PO-UJI-1');
    }

    // No. 1–5
    public function test_dashboard_kpi_criticality_pengadaan_grafik_dan_stock_out_dipisah(): void
    {
        $this->part('UJI-NEVER', 0, ['criticality' => 'A']);
        $used = $this->part('UJI-HABIS', 3, ['criticality' => 'A']);
        $this->stock->recordOutgoing(['spare_part_id' => $used->id, 'transaction_date' => now()->toDateString(), 'quantity' => 3]);
        $safe = $this->part('UJI-AMAN', 20);
        $this->param($safe, 2, 5);

        $res = $this->get(route('dashboard'))->assertOk();
        $res->assertSee('Total spare part')->assertSee('Stok aman')->assertSee('Warning')->assertSee('Critical')->assertSee('Stock Out')
            ->assertSee('Criticality')->assertSee('PR / PO belum selesai')->assertSee('chartDist')
            ->assertSee('Stock Out · pernah tersedia')->assertSee('Stock Out · belum pernah ada stok');
        $res->assertSeeInOrder(['Stock Out · pernah tersedia', 'UJI-HABIS', 'Stock Out · belum pernah ada stok', 'UJI-NEVER']);

        $this->assertSame(1, SparePart::query()->everStocked(false)->where('spare_parts.current_stock', 0)->count());
    }
}
