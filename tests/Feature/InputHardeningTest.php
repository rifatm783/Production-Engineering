<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Hasil audit tahap 2: isian aneh di URL/formulir tidak boleh memicu galat 500. */
class InputHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_parameter_array_di_url_tidak_memicu_galat(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach (['monitoring?status[]=a', 'spare-part?q[]=a&status[]=b', 'riwayat-transaksi?from[]=1',
            'safety-stock-rop?part[]=1', 'laporan?type[]=a', 'audit-trail?user[]=1', 'manajemen-akun?status[]=1',
            'barang-masuk?q[]=1', 'stock-opname?batch[]=1', 'notifikasi-reorder?status[]=1'] as $url) {
            $this->get('/'.$url)->assertOk();
        }
    }

    public function test_isian_array_di_formulir_dianggap_kosong(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->post(route('spare-parts.store'), [
            'unique_code' => ['x'], 'part_code' => 'UJI-P', 'part_name' => 'Uji', 'unit' => 'pcs',
            'initial_stock' => 1, 'status' => 'active',
        ])->assertSessionHasErrors('unique_code');
    }

    public function test_filter_tanggal_tidak_valid_menampilkan_pesan(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->from('/audit-trail')->get('/audit-trail?from=abc')->assertRedirect('/audit-trail');
        $this->get('/audit-trail')->assertSee('Tanggal awal bukan tanggal yang valid.');
    }

    public function test_alamat_aksi_yang_dibuka_langsung_menampilkan_halaman_405(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get('/barang-masuk/123/batal')->assertStatus(405)->assertSee('Alamat tidak dapat dibuka langsung');
    }
}
