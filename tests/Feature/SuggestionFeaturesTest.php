<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Fitur saran: rincian spare part, laporan analisis, reset kata sandi oleh Admin. */
class SuggestionFeaturesTest extends TestCase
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

    private function part(string $code, int $initial): int
    {
        return $this->stock->createSparePart([
            'unique_code' => $code, 'part_code' => 'PC-'.$code, 'part_name' => 'Part '.$code, 'die_number' => '90001',
            'customer' => null, 'unit' => 'pcs', 'initial_stock' => $initial, 'status' => 'active',
        ], now()->subMonths(8)->toDateString())->id;
    }

    public function test_halaman_rincian_spare_part(): void
    {
        $id = $this->part('UJI-D1', 10);
        $this->stock->recordOutgoing(['spare_part_id' => $id, 'transaction_date' => now()->toDateString(), 'quantity' => 3]);

        $this->get(route('spare-parts.show', $id))->assertOk()
            ->assertSee('UJI-D1')->assertSee('Kartu stok terakhir')->assertSee('chartPart')
            ->assertSee('Total keluar')->assertSee('3 pcs (1 kali)', false);
        $this->get(route('spare-parts.index'))->assertSee(route('spare-parts.show', $id), false);
        $this->get(route('spare-parts.show', 999999))->assertNotFound();
    }

    public function test_laporan_pemakaian_terbanyak_dan_barang_tidak_bergerak(): void
    {
        $a = $this->part('UJI-A', 50);
        $b = $this->part('UJI-B', 50);
        $this->part('UJI-DIAM', 7);
        $this->part('UJI-KOSONG', 0);
        $this->stock->recordOutgoing(['spare_part_id' => $a, 'transaction_date' => now()->subDays(3)->toDateString(), 'quantity' => 2]);
        $this->stock->recordOutgoing(['spare_part_id' => $b, 'transaction_date' => now()->subDays(2)->toDateString(), 'quantity' => 9]);
        $cancel = $this->stock->recordOutgoing(['spare_part_id' => $a, 'transaction_date' => now()->subDay()->toDateString(), 'quantity' => 30]);
        $this->stock->cancelOutgoing($cancel, 'Salah input uji');

        $top = $this->get(route('reports.index', ['type' => 'top_usage']))->assertOk();
        $top->assertSeeInOrder(['UJI-B', 'UJI-A']);
        $top->assertDontSee('UJI-DIAM');

        $dead = $this->get(route('reports.index', ['type' => 'dead_stock']))->assertOk();
        $dead->assertSee('UJI-DIAM')->assertSee('Belum pernah keluar')
            ->assertDontSee('UJI-KOSONG')->assertDontSee('PC-UJI-A<');

        $this->get(route('reports.export', ['format' => 'excel', 'type' => 'top_usage']))->assertOk();
        $this->get(route('reports.export', ['format' => 'pdf', 'type' => 'dead_stock']))->assertOk();
        $this->get(route('dashboard'))->assertOk()->assertSee('Pemakaian terbanyak')->assertSee('UJI-B');
    }

    public function test_admin_reset_sandi_operator_wajib_ganti_saat_login(): void
    {
        $op = User::factory()->create(['username' => 'uji.lupa', 'role' => 'operator', 'status' => 'active', 'password' => 'LamaUji123']);

        $res = $this->post(route('accounts.reset-password', $op))->assertRedirect();
        $temp = session('temp_password.password');
        $this->assertNotEmpty($temp);
        $this->assertTrue($op->fresh()->must_change_password);
        $this->get(route('accounts.index'))->assertSee($temp);
        $this->get(route('accounts.index'))->assertDontSee($temp); // hanya tampil sekali

        auth()->logout();
        $this->post('/login', ['username' => 'uji.lupa', 'password' => 'LamaUji123'])->assertSessionHasErrors('username');
        $this->post('/login', ['username' => 'uji.lupa', 'password' => $temp])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertRedirect(route('profile.edit'));
        $this->get(route('profile.edit'))->assertOk()->assertSee('Ganti kata sandi terlebih dahulu');

        $this->put(route('profile.password'), [
            'current_password' => $temp, 'password' => 'BaruUji789', 'password_confirmation' => 'BaruUji789',
        ])->assertSessionHas('success');
        $this->assertFalse($op->fresh()->must_change_password);
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_operator_tidak_dapat_mereset_sandi_dan_admin_tidak_dapat_direset_dari_halaman_ini(): void
    {
        $op = User::factory()->create(['role' => 'operator', 'status' => 'active']);
        $this->post(route('accounts.reset-password', $this->admin))->assertStatus(422);

        $this->actingAs($op);
        $this->post(route('accounts.reset-password', $op))->assertForbidden();
    }
}
