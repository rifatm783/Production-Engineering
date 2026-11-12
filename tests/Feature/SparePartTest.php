<?php

namespace Tests\Feature;

use App\Models\SparePart;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Skenario 6–7: master data spare part. */
class SparePartTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $override = []): array
    {
        return array_merge([
            'unique_code' => 'UJI-01', 'part_code' => 'SJAS10-80-P8.05', 'part_name' => 'Jector Punch',
            'die_number' => '90001', 'customer' => 'Customer Uji', 'unit' => 'pcs', 'initial_stock' => 5, 'status' => 'active',
        ], $override);
    }

    public function test_tambah_spare_part_mencatat_stok_awal_di_kartu_stok(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('spare-parts.store'), $this->payload())
            ->assertRedirect(route('spare-parts.index'));

        $part = SparePart::where('unique_code', 'UJI-01')->firstOrFail();
        $this->assertSame(5, $part->current_stock);
        $this->assertDatabaseHas('stock_movements', [
            'spare_part_id' => $part->id, 'transaction_type' => 'initial', 'stock_before' => 0, 'stock_after' => 5,
        ]);
    }

    public function test_unique_code_ganda_ditolak(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('spare-parts.store'), $this->payload());

        $this->actingAs($user)->post(route('spare-parts.store'), $this->payload(['part_name' => 'Lain']))
            ->assertSessionHasErrors(['unique_code' => 'Unique code UJI-01 sudah dipakai oleh spare part lain.']);

        $this->assertSame(1, SparePart::where('unique_code', 'UJI-01')->count());
    }

    public function test_part_code_sama_untuk_die_berbeda_diperbolehkan(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('spare-parts.store'), $this->payload());
        $this->actingAs($user)->post(route('spare-parts.store'), $this->payload(['unique_code' => 'UJI-02', 'die_number' => '90002']))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, SparePart::where('part_code', 'SJAS10-80-P8.05')->count());
    }

    public function test_data_wajib_divalidasi(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('spare-parts.store'), $this->payload(['unique_code' => '', 'part_name' => '', 'initial_stock' => -1]))
            ->assertSessionHasErrors(['unique_code', 'part_name', 'initial_stock']);
    }

    public function test_spare_part_bertransaksi_tidak_dapat_dihapus_dan_stok_awal_terkunci(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('spare-parts.store'), $this->payload());
        $part = SparePart::firstOrFail();
        $this->actingAs($user)->post(route('incoming.store'), [
            'spare_part_id' => $part->id, 'transaction_date' => now()->toDateString(), 'quantity' => 1,
        ]);

        $this->actingAs($user)->delete(route('spare-parts.destroy', $part))->assertSessionHas('error');
        $this->assertModelExists($part);

        $this->actingAs($user)->put(route('spare-parts.update', $part), $this->payload(['initial_stock' => 99]))
            ->assertSessionHasErrors('initial_stock');
        $this->assertSame(5, $part->fresh()->initial_stock);
    }

    public function test_nonaktifkan_spare_part(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('spare-parts.store'), $this->payload());
        $part = SparePart::firstOrFail();

        $this->actingAs($user)->patch(route('spare-parts.toggle', $part))->assertRedirect();
        $this->assertSame(SparePart::STATUS_INACTIVE, $part->fresh()->status);
    }

    public function test_pencarian_dan_halaman_master_tampil(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('spare-parts.store'), $this->payload());
        $this->actingAs($user)->post(route('spare-parts.store'), $this->payload(['unique_code' => 'UJI-02', 'part_name' => 'Gas Spring']));

        $this->actingAs($user)->get(route('spare-parts.index', ['q' => 'Gas']))
            ->assertOk()->assertSee('UJI-02')->assertDontSee('UJI-01');
    }
}
