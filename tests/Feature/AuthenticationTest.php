<?php

namespace Tests\Feature;

use App\Models\AccountApproval;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Skenario 1–5 & 16: login, registrasi, akun pending, persetujuan, hak akses. */
class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_berhasil_dengan_username_dan_password_benar(): void
    {
        $user = User::factory()->create(['username' => 'operator.uji']);

        $this->post('/login', ['username' => 'operator.uji', 'password' => 'password123'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_gagal_dengan_password_salah(): void
    {
        User::factory()->create(['username' => 'operator.uji']);

        $this->from('/login')->post('/login', ['username' => 'operator.uji', 'password' => 'salah123'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['username' => 'Username atau kata sandi salah.']);

        $this->assertGuest();
    }

    public function test_registrasi_operator_tersimpan_dengan_status_pending(): void
    {
        $this->post('/registrasi', [
            'name' => 'Operator Uji',
            'username' => 'op.uji',
            'email' => '',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'role' => 'admin', // upaya menyisipkan role harus diabaikan
        ])->assertRedirect(route('login'));

        $user = User::where('username', 'op.uji')->firstOrFail();
        $this->assertSame(User::ROLE_OPERATOR, $user->role);
        $this->assertSame(User::STATUS_PENDING, $user->status);
        $this->assertNotSame('rahasia123', $user->password, 'Password harus di-hash');
        $this->assertGuest();
    }

    public function test_registrasi_ditolak_bila_username_sudah_dipakai(): void
    {
        User::factory()->create(['username' => 'op.uji']);

        $this->post('/registrasi', [
            'name' => 'Lain', 'username' => 'op.uji', 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
        ])->assertSessionHasErrors('username');
    }

    public function test_operator_pending_tidak_dapat_login(): void
    {
        User::factory()->pending()->create(['username' => 'op.pending']);

        $this->post('/login', ['username' => 'op.pending', 'password' => 'password123'])
            ->assertSessionHasErrors(['username' => 'Akun Anda masih menunggu persetujuan Admin/Supervisor.']);

        $this->assertGuest();
    }

    public function test_admin_menyetujui_operator_lalu_operator_dapat_login(): void
    {
        $admin = User::factory()->admin()->create();
        $op = User::factory()->pending()->create(['username' => 'op.baru']);

        $this->actingAs($admin)->post(route('accounts.approve', $op))->assertRedirect();
        $this->assertSame(User::STATUS_ACTIVE, $op->fresh()->status);
        $this->assertDatabaseHas('account_approvals', [
            'user_id' => $op->id, 'approved_by' => $admin->id, 'approval_status' => AccountApproval::APPROVED,
        ]);

        auth()->logout();
        $this->post('/login', ['username' => 'op.baru', 'password' => 'password123'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($op->fresh());
    }

    public function test_admin_menolak_operator_wajib_alasan(): void
    {
        $admin = User::factory()->admin()->create();
        $op = User::factory()->pending()->create();

        $this->actingAs($admin)->post(route('accounts.reject', $op), ['notes' => ''])->assertSessionHasErrors('notes');
        $this->assertSame(User::STATUS_PENDING, $op->fresh()->status);

        $this->actingAs($admin)->post(route('accounts.reject', $op), ['notes' => 'Pendaftaran ganda'])->assertRedirect();
        $this->assertSame(User::STATUS_REJECTED, $op->fresh()->status);
    }

    public function test_operator_tidak_dapat_membuka_atau_memproses_persetujuan_akun(): void
    {
        $op = User::factory()->create();
        $pending = User::factory()->pending()->create();

        $this->actingAs($op)->get(route('accounts.index'))->assertForbidden();
        $this->actingAs($op)->post(route('accounts.approve', $pending))->assertForbidden();
        $this->actingAs($op)->get(route('audit.index'))->assertForbidden();
        $this->assertSame(User::STATUS_PENDING, $pending->fresh()->status);
    }

    public function test_operator_memiliki_akses_operasional_yang_sama(): void
    {
        $op = User::factory()->create();

        foreach (['dashboard', 'spare-parts.index', 'incoming.index', 'outgoing.index', 'monitoring.index',
                     'parameters.index', 'notifications.index', 'history.index', 'reports.index', 'profile.edit'] as $route) {
            $this->actingAs($op)->get(route($route))->assertOk();
        }
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->get('/spare-part')->assertRedirect(route('login'));
    }

    public function test_akun_yang_dinonaktifkan_saat_login_langsung_dikeluarkan(): void
    {
        $op = User::factory()->create();
        $this->actingAs($op)->get('/dashboard')->assertOk();

        $op->update(['status' => User::STATUS_INACTIVE]);
        $this->actingAs($op->fresh())->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
