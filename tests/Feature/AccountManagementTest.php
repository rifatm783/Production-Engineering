<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_menonaktifkan_lalu_mengaktifkan_kembali_operator(): void
    {
        $admin = User::factory()->admin()->create();
        $op = User::factory()->create(['username' => 'op.janggal']);

        $this->actingAs($admin)->post(route('accounts.deactivate', $op), ['notes' => ''])->assertSessionHasErrors('notes');
        $this->actingAs($admin)->post(route('accounts.deactivate', $op), ['notes' => 'Akun tidak dikenal'])->assertSessionHas('success');
        $this->assertSame(User::STATUS_INACTIVE, $op->fresh()->status);

        auth()->logout();
        $this->post('/login', ['username' => 'op.janggal', 'password' => 'password123'])->assertSessionHasErrors('username');
        $this->assertGuest();

        $this->actingAs($admin)->post(route('accounts.activate', $op))->assertSessionHas('success');
        $this->assertSame(User::STATUS_ACTIVE, $op->fresh()->status);
    }

    public function test_akun_janggal_tanpa_riwayat_dapat_dihapus(): void
    {
        $admin = User::factory()->admin()->create();
        $spam = User::factory()->pending()->create();

        $this->actingAs($admin)->delete(route('accounts.destroy', $spam))->assertSessionHas('success');
        $this->assertModelMissing($spam);
        $this->assertDatabaseHas('activity_logs', ['activity' => 'account.delete', 'user_id' => $admin->id]);
    }

    public function test_akun_dengan_riwayat_transaksi_tidak_dapat_dihapus(): void
    {
        $admin = User::factory()->admin()->create();
        $op = User::factory()->create();
        $this->actingAs($op);
        app(StockService::class)->createSparePart(['unique_code' => 'UJI-A1', 'part_code' => 'P', 'part_name' => 'Uji', 'die_number' => null,
            'customer' => null, 'unit' => 'pcs', 'initial_stock' => 1, 'status' => 'active']);
        $op->update(['status' => User::STATUS_INACTIVE]);

        $this->actingAs($admin)->delete(route('accounts.destroy', $op))->assertSessionHas('error');
        $this->assertModelExists($op);
    }

    public function test_admin_tidak_dapat_dikelola_dan_operator_tidak_dapat_menghapus(): void
    {
        $admin = User::factory()->admin()->create();
        $admin2 = User::factory()->admin()->create();
        $op = User::factory()->create();
        $other = User::factory()->pending()->create();

        $this->actingAs($admin)->delete(route('accounts.destroy', $admin2))->assertStatus(422);
        $this->actingAs($op)->delete(route('accounts.destroy', $other))->assertForbidden();
        $this->assertModelExists($admin2);
        $this->assertModelExists($other);
    }

    public function test_halaman_akun_menampilkan_tombol_sesuai_status(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->create(['username' => 'op.aktif']);

        $this->actingAs($admin)->get(route('accounts.index', ['status' => 'active']))
            ->assertOk()->assertSee('op.aktif')->assertSee('Nonaktifkan');
    }
}
