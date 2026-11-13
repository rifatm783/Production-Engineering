<?php

namespace Tests\Feature;

use App\Models\InventoryParameter;
use App\Models\SparePart;
use App\Models\User;
use App\Services\InventoryCalculator;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Skenario 12–14: perhitungan SS, ROP, dan notifikasi reorder. */
class InventoryControlTest extends TestCase
{
    use RefreshDatabase;

    private StockService $stock;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inventory.workdays' => [1, 2, 3, 4, 5], 'inventory.demand_bucket' => 'month',
            'inventory.min_demand_events' => 3, 'inventory.min_lead_time_samples' => 2]);
        $this->actingAs(User::factory()->create());
        $this->stock = app(StockService::class);
    }

    private function part(string $code, int $initial): SparePart
    {
        return $this->stock->createSparePart([
            'unique_code' => $code, 'part_code' => 'PC-'.$code, 'part_name' => 'Part '.$code,
            'die_number' => null, 'customer' => null, 'unit' => 'pcs', 'initial_stock' => $initial, 'status' => 'active',
        ]);
    }

    /**
     * Data uji periode 1 Sep – 31 Okt 2026.
     * Hari kerja (Sen–Jum): September 22, Oktober 22 → total 44.
     * Keluar: Sep 2+2 = 4 pcs, Okt 2+2+3 = 7 pcs → total 11 pcs, 5 kejadian.
     *   Davg = 11 / 44 = 0,25
     *   Dmax = max(4/22, 7/22) = 0,318181...
     * Lead time masuk: 10 dan 20 hari kerja → Lavg = 15, Lmax = 20.
     *   SS  = 0,318181 × 20 − 0,25 × 15 = 6,3636 − 3,75 = 2,6136 → 2,61
     *   ROP = 3,75 + 2,6136 = 6,3636 → 6,36
     */
    public function test_perhitungan_ss_dan_rop_sesuai_rumus(): void
    {
        $part = $this->part('UJI-A', 30);
        foreach ([['2026-09-01', 10], ['2026-10-01', 20]] as [$d, $lt]) {
            $this->stock->recordIncoming(['spare_part_id' => $part->id, 'transaction_date' => $d, 'quantity' => 1, 'lead_time_days' => $lt]);
        }
        foreach ([['2026-09-08', 2], ['2026-09-22', 2], ['2026-10-05', 2], ['2026-10-12', 2], ['2026-10-26', 3]] as [$d, $q]) {
            $this->stock->recordOutgoing(['spare_part_id' => $part->id, 'transaction_date' => $d, 'quantity' => $q]);
        }

        $calc = app(InventoryCalculator::class);
        $this->assertSame(22, $calc->countWorkdays(Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30')));
        $this->assertSame(22, $calc->countWorkdays(Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31')));

        $p = $calc->calculate($part, Carbon::parse('2026-09-01'), Carbon::parse('2026-10-31'));

        $this->assertSame(InventoryParameter::STATUS_CALCULATED, $p->calculation_status);
        $this->assertEqualsWithDelta(0.25, (float) $p->average_daily_demand, 0.0001);
        $this->assertEqualsWithDelta(7 / 22, (float) $p->maximum_daily_demand, 0.0001);
        $this->assertEqualsWithDelta(15, (float) $p->average_lead_time, 0.001);
        $this->assertEqualsWithDelta(20, (float) $p->maximum_lead_time, 0.001);
        $this->assertSame(5, $p->demand_data_points);
        $this->assertSame(2, $p->lead_time_data_points);
        $this->assertEqualsWithDelta(2.61, (float) $p->safety_stock, 0.001);
        $this->assertEqualsWithDelta(6.36, (float) $p->reorder_point, 0.001);
        // ROP = Davg × Lavg + SS
        $this->assertEqualsWithDelta(0.25 * 15 + (float) $p->safety_stock, (float) $p->reorder_point, 0.01);
    }

    public function test_bulan_berjalan_yang_parsial_tidak_membesarkan_dmax(): void
    {
        $part = $this->part('UJI-P', 30);
        foreach ([['2026-09-01', 10], ['2026-10-01', 20]] as [$d, $lt]) {
            $this->stock->recordIncoming(['spare_part_id' => $part->id, 'transaction_date' => $d, 'quantity' => 1, 'lead_time_days' => $lt]);
        }
        foreach ([['2026-09-08', 2], ['2026-10-05', 2], ['2026-11-03', 3]] as [$d, $q]) {
            $this->stock->recordOutgoing(['spare_part_id' => $part->id, 'transaction_date' => $d, 'quantity' => $q]);
        }

        // Periode berakhir 13 Nov (baru 10 hari kerja). Dmax tetap memakai 21 hari kerja penuh November.
        $p = app(InventoryCalculator::class)->calculate($part, Carbon::parse('2026-09-01'), Carbon::parse('2026-11-13'));
        $this->assertEqualsWithDelta(3 / 21, (float) $p->maximum_daily_demand, 0.0001);
    }

    public function test_data_tidak_mencukupi_tidak_menghasilkan_ss_rop(): void
    {
        $part = $this->part('UJI-B', 10);
        $this->stock->recordOutgoing(['spare_part_id' => $part->id, 'transaction_date' => '2026-10-05', 'quantity' => 1]);

        $p = app(InventoryCalculator::class)->calculate($part, Carbon::parse('2026-09-01'), Carbon::parse('2026-10-31'));

        $this->assertSame(InventoryParameter::STATUS_INSUFFICIENT, $p->calculation_status);
        $this->assertNull($p->safety_stock);
        $this->assertNull($p->reorder_point);
        $this->assertSame(SparePart::STOCK_INSUFFICIENT, $part->fresh()->stockStatus());
    }

    public function test_status_stok_dan_notifikasi_reorder(): void
    {
        $empty = $this->part('UJI-KOSONG', 0);
        $reorder = $this->part('UJI-REORDER', 3);
        $safe = $this->part('UJI-AMAN', 9);
        $nodata = $this->part('UJI-NODATA', 4);

        foreach ([$reorder, $safe] as $p) {
            InventoryParameter::create(['spare_part_id' => $p->id, 'safety_stock' => 2, 'reorder_point' => 5,
                'calculation_status' => 'calculated', 'calculated_at' => now()]);
        }

        $statuses = SparePart::query()->withStockStatus()->get()->pluck('stock_status', 'unique_code');
        $this->assertSame('empty', $statuses['UJI-KOSONG']);
        $this->assertSame('reorder', $statuses['UJI-REORDER']);
        $this->assertSame('safe', $statuses['UJI-AMAN']);
        $this->assertSame('insufficient', $statuses['UJI-NODATA']);

        $this->get(route('notifications.index'))->assertOk()
            ->assertSee('UJI-KOSONG')->assertSee('UJI-REORDER')
            ->assertDontSee('UJI-AMAN')->assertDontSee('UJI-NODATA');

        // Stok tepat sama dengan ROP tetap perlu reorder
        $this->stock->recordIncoming(['spare_part_id' => $reorder->id, 'transaction_date' => now()->toDateString(), 'quantity' => 2]);
        $this->assertSame(SparePart::STOCK_REORDER, SparePart::query()->withStockStatus()->find($reorder->id)->stock_status);

        // Setelah barang masuk melewati ROP, notifikasi hilang
        $this->stock->recordIncoming(['spare_part_id' => $reorder->id, 'transaction_date' => now()->toDateString(), 'quantity' => 1]);
        $this->get(route('notifications.index'))->assertDontSee('UJI-REORDER');

        $this->get(route('dashboard'))->assertOk()->assertSee('UJI-KOSONG');
        $this->get(route('monitoring.index', ['status' => 'empty']))->assertOk()->assertSee('UJI-KOSONG')->assertDontSee('UJI-AMAN');
    }

    public function test_tombol_hitung_ulang_menyimpan_hasil_dan_waktu(): void
    {
        $this->part('UJI-C', 5);

        $this->post(route('parameters.calculate'), ['from' => '2026-01-01', 'to' => now()->toDateString()])
            ->assertRedirect(route('parameters.index'));

        $this->assertDatabaseHas('inventory_parameters', ['calculation_status' => 'insufficient_data']);
        $this->assertNotNull(InventoryParameter::first()->calculated_at);
        $this->get(route('parameters.index', ['part' => SparePart::first()->id]))->assertOk()->assertSee('Belum Lengkap')->assertSee('Data pemakaian: 0 transaksi keluar');
    }
}
