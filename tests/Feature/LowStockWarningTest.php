<?php

namespace Tests\Feature;

use App\Models\InventoryParameter;
use App\Models\Setting;
use App\Models\SparePart;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Masukan perusahaan: dashboard fokus stok 0 + peringatan stok hampir habis (mis. tinggal 1). */
class LowStockWarningTest extends TestCase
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

    private function part(string $code, int $initial): SparePart
    {
        return $this->stock->createSparePart([
            'unique_code' => $code, 'part_code' => 'PC-'.$code, 'part_name' => 'Part '.$code, 'die_number' => null,
            'customer' => null, 'unit' => 'pcs', 'initial_stock' => $initial, 'status' => 'active',
        ]);
    }

    private function statuses(): array
    {
        return SparePart::query()->withStockStatus()->get()->pluck('stock_status', 'unique_code')->all();
    }

    public function test_stok_tinggal_satu_berstatus_hampir_habis_walau_rop_belum_ada(): void
    {
        $this->part('UJI-NOL', 0);
        $this->part('UJI-SATU', 1);
        $this->part('UJI-DUA', 2);
        $withRop = $this->part('UJI-ROP1', 1);
        InventoryParameter::create(['spare_part_id' => $withRop->id, 'safety_stock' => 2, 'reorder_point' => 5,
            'calculation_status' => 'calculated', 'calculated_at' => now()]);

        $s = $this->statuses();
        $this->assertSame('empty', $s['UJI-NOL']);
        $this->assertSame('low', $s['UJI-SATU']);
        $this->assertSame('low', $s['UJI-ROP1']);
        $this->assertSame('insufficient', $s['UJI-DUA']);
        $this->assertSame('low', $withRop->fresh()->stockStatus());

        $this->get(route('notifications.index'))->assertSee('UJI-SATU')->assertSee('Hampir habis')->assertDontSee('UJI-DUA');
        $this->get(route('notifications.index', ['status' => 'low']))->assertSee('UJI-SATU')->assertDontSee('UJI-NOL');
        $this->get(route('monitoring.index', ['status' => 'low']))->assertSee('UJI-SATU')->assertDontSee('UJI-NOL');
        $this->get(route('reports.index', ['type' => 'low_stock']))->assertSee('UJI-SATU')->assertDontSee('UJI-DUA');
    }

    public function test_dashboard_fokus_stok_kosong_dan_hampir_habis(): void
    {
        $this->part('UJI-NOL', 0);
        $this->part('UJI-SATU', 1);
        $this->part('UJI-BANYAK', 50);

        $this->get(route('dashboard'))->assertOk()
            ->assertSeeInOrder(['Stok kosong', 'Hampir habis', 'UJI-NOL', 'UJI-SATU'])
            ->assertDontSee('UJI-BANYAK');
    }

    public function test_admin_dapat_mengubah_batas_operator_tidak(): void
    {
        $this->part('UJI-DUA', 2);
        $this->post(route('settings.low-stock'), ['low_stock_threshold' => 2])->assertSessionHas('success');
        $this->assertSame(2, Setting::lowStockThreshold());
        $this->assertSame('low', $this->statuses()['UJI-DUA']);

        $this->post(route('settings.low-stock'), ['low_stock_threshold' => 0])->assertSessionHas('success');
        $this->assertSame('insufficient', $this->statuses()['UJI-DUA']);

        $this->post(route('settings.low-stock'), ['low_stock_threshold' => -1])->assertSessionHasErrors('low_stock_threshold');

        $op = User::factory()->create(['role' => 'operator', 'status' => 'active']);
        $this->actingAs($op);
        $this->post(route('settings.low-stock'), ['low_stock_threshold' => 5])->assertForbidden();
        $this->get(route('monitoring.index'))->assertDontSee('Simpan batas');
    }
}
