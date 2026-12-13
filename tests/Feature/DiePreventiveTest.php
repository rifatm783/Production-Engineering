<?php

namespace Tests\Feature;

use App\Models\DieMaster;
use App\Models\SparePart;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Monitoring preventive die berbasis shot + status sparepart per die. Semua data UJI-. */
class DiePreventiveTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    private function die(array $over = []): DieMaster
    {
        return DieMaster::create(array_merge([
            'die_number' => 'UJI-D1', 'customer' => 'Customer Uji', 'std_shot' => 80000, 'tolerance_percent' => 10,
            'after_shot' => 1440000, 'running_shot' => 1400000, 'is_active' => true,
        ], $over));
    }

    private function part(string $code, string $die, int $stock): SparePart
    {
        $this->actingAs($this->admin);

        return app(StockService::class)->createSparePart([
            'unique_code' => $code, 'part_code' => 'PC-'.$code, 'part_name' => 'Part '.$code, 'die_number' => $die,
            'customer' => null, 'unit' => 'pcs', 'initial_stock' => $stock, 'status' => 'active',
        ], '2026-01-01');
    }

    public function test_status_mengikuti_target_after_plus_std_dan_toleransi_10_persen(): void
    {
        // Target 1.520.000, toleransi 8.000 → Waktunya mulai 1.512.000, Lewat batas di atas 1.528.000
        $d = $this->die();
        $this->assertSame(1520000, $d->target());
        $this->assertSame(8000, $d->toleranceShot());

        $cases = [1511999 => 'normal', 1512000 => 'due', 1528000 => 'due', 1528001 => 'overdue'];
        foreach ($cases as $running => $expected) {
            $d->running_shot = $running;
            $this->assertSame($expected, $d->status(), "running {$running}");
        }

        $d->after_shot = null;
        $this->assertSame(DieMaster::ST_NO_BASELINE, $d->status());
        $d->after_shot = 1440000;
        $d->maintenance_date_in = now();
        $this->assertSame(DieMaster::ST_MAINTENANCE, $d->status());
    }

    public function test_status_sparepart_per_die(): void
    {
        $this->part('UJI-A1', 'UJI-D1', 3);
        $this->part('UJI-A2', 'UJI-D1', 0);
        $this->part('UJI-B1', 'UJI-D2', 2);

        $d1 = $this->die();
        $d2 = $this->die(['die_number' => 'UJI-D2']);
        $d3 = $this->die(['die_number' => 'UJI-D3']);

        $this->assertSame('missing', $d1->spareStatus());
        $this->assertSame('1 dari 2 sparepart kosong', $d1->spareLabel());
        $this->assertSame('ready', $d2->spareStatus());
        $this->assertSame('none', $d3->spareStatus());
    }

    public function test_dashboard_menampilkan_die_yang_harus_preventive_dan_status_sparepartnya(): void
    {
        $this->part('UJI-A2', 'UJI-D1', 0);
        $this->die(['running_shot' => 1530000]);                       // lewat batas
        $this->die(['die_number' => 'UJI-D9', 'running_shot' => 1450000]); // normal

        $this->actingAs($this->admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Die yang harus preventive')
            ->assertSee('UJI-D1')
            ->assertSee('Lewat batas')
            ->assertSee('1 dari 1 sparepart kosong')
            ->assertDontSee('UJI-D9');
    }

    public function test_operator_update_shot_tidak_boleh_turun_dan_tercatat(): void
    {
        $d = $this->die();
        $op = User::factory()->create();

        $this->actingAs($op)->post(route('dies.shot', $d), ['running_shot' => 1399999, 'recorded_on' => now()->toDateString()])
            ->assertSessionHasErrors('running_shot');

        $this->actingAs($op)->post(route('dies.shot', $d), ['running_shot' => 1515000, 'recorded_on' => now()->toDateString()])
            ->assertSessionHasNoErrors();

        $d->refresh();
        $this->assertSame(1515000, $d->running_shot);
        $this->assertSame('due', $d->status());
        $this->assertDatabaseHas('die_shot_logs', ['die_id' => $d->id, 'type' => 'shot', 'previous_running' => 1400000, 'running_shot' => 1515000, 'user_id' => $op->id]);
        $this->assertDatabaseHas('activity_logs', ['activity' => 'die.shot']);
    }

    public function test_masuk_maintenance_lalu_preventive_selesai_menghitung_target_baru(): void
    {
        $d = $this->die(['running_shot' => 1530000]);
        $this->actingAs($this->admin);

        $this->post(route('dies.maintenance', $d), ['maintenance_date_in' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('maintenance', $d->fresh()->status());

        $this->post(route('dies.preventive', $d), ['shot' => 1530000, 'completed_on' => now()->toDateString()])->assertSessionHasNoErrors();

        $d->refresh();
        $this->assertSame(1530000, $d->after_shot);
        $this->assertSame(1610000, $d->target());
        $this->assertNull($d->maintenance_date_in);
        $this->assertSame('normal', $d->status());
        $this->assertDatabaseHas('die_shot_logs', ['die_id' => $d->id, 'type' => 'preventive', 'after_shot' => 1530000]);
    }

    public function test_master_die_khusus_admin_dan_validasi(): void
    {
        $op = User::factory()->create();
        $this->actingAs($op)->get(route('dies.create'))->assertForbidden();
        $this->actingAs($op)->get(route('dies.index'))->assertOk();

        $this->actingAs($this->admin)->post(route('dies.store'), [
            'die_number' => 'UJI-D5', 'std_shot' => 60000, 'tolerance_percent' => 10, 'after_shot' => 2000000, 'running_shot' => 1000, 'is_active' => 1,
        ])->assertSessionHasErrors('running_shot');

        $this->actingAs($this->admin)->post(route('dies.store'), [
            'die_number' => 'UJI-D5', 'std_shot' => 60000, 'tolerance_percent' => 10, 'after_shot' => '', 'running_shot' => 953524, 'is_active' => 1,
        ])->assertSessionHasNoErrors();

        $d = DieMaster::where('die_number', 'UJI-D5')->firstOrFail();
        $this->assertNull($d->after_shot);
        $this->assertSame('no_baseline', $d->status());
        $this->actingAs($this->admin)->get(route('dies.show', $d))->assertOk()->assertSee('Data After belum diisi');
    }
}
