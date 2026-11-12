<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Hasil audit fungsional: pencarian notifikasi, kelompok audit, kotak cari spare part. */
class UsabilityTest extends TestCase
{
    use RefreshDatabase;

    private function part(string $code): void
    {
        app(StockService::class)->createSparePart([
            'unique_code' => $code, 'part_code' => 'PC-'.$code, 'part_name' => 'Part '.$code, 'die_number' => null,
            'customer' => null, 'unit' => 'pcs', 'initial_stock' => 0, 'status' => 'active',
        ]);
    }

    public function test_notifikasi_reorder_dapat_dicari(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->part('UJI-NA');
        $this->part('UJI-NB');

        $this->get('/notifikasi-reorder?q=UJI-NA')->assertOk()->assertSee('UJI-NA')->assertDontSee('UJI-NB');
        $this->get('/notifikasi-reorder?status=empty&q=UJI-NB')->assertOk()->assertSee('UJI-NB')->assertDontSee('UJI-NA');
    }

    public function test_audit_trail_punya_kelompok_stock_opname(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        ActivityLogger::log('opname.adjust', 'Opname uji UJI-OP.');

        $this->get('/audit-trail')->assertSee('<option value="opname"', false);
        $this->get('/audit-trail?activity=opname')->assertSee('Opname uji UJI-OP.');
    }

    public function test_formulir_transaksi_punya_kotak_cari_spare_part(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator', 'status' => 'active']));

        foreach (['/barang-masuk', '/barang-keluar', '/stock-opname'] as $url) {
            $this->get($url)->assertOk()->assertSee('data-part-filter', false);
        }
    }

    public function test_login_gagal_berulang_diblokir_per_username_tanpa_mengganggu_akun_lain(): void
    {
        User::factory()->create(['username' => 'uji.a', 'password' => 'RahasiaUji1', 'role' => 'operator', 'status' => 'active']);
        User::factory()->create(['username' => 'uji.b', 'password' => 'RahasiaUji2', 'role' => 'operator', 'status' => 'active']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['username' => 'uji.a', 'password' => 'salah'])->assertSessionHasErrors('username');
        }
        $this->post('/login', ['username' => 'uji.a', 'password' => 'RahasiaUji1'])->assertSessionHasErrors('username');
        $this->assertStringContainsString('Terlalu banyak percobaan login gagal', session('errors')->first('username'));
        $this->assertGuest();

        $this->post('/login', ['username' => 'uji.b', 'password' => 'RahasiaUji2'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
    }
}
