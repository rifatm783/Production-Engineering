<?php

namespace Tests\Feature;

use App\Models\SparePart;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Skenario 8–11: barang masuk, barang keluar, stok tidak boleh minus, saldo otomatis. */
class StockTransactionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private SparePart $part;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->part = app(StockService::class)->createSparePart([
            'unique_code' => 'UJI-10', 'part_code' => 'MSD16-35-P8.62', 'part_name' => 'Button Die',
            'die_number' => '90005', 'customer' => null, 'unit' => 'pcs', 'initial_stock' => 3, 'status' => 'active',
        ]);
    }

    public function test_barang_masuk_menambah_stok_dan_tercatat_di_riwayat(): void
    {
        $this->post(route('incoming.store'), [
            'spare_part_id' => $this->part->id, 'transaction_date' => now()->toDateString(), 'quantity' => 4,
            'lead_time_days' => 14, 'document_reference' => 'PR/UJI/001',
        ])->assertRedirect(route('incoming.index'))->assertSessionHas('success');

        $this->assertSame(7, $this->part->fresh()->current_stock);
        $code = 'BM-'.now()->format('Ymd').'-0001';
        $this->assertDatabaseHas('incoming_transactions', ['transaction_code' => $code, 'quantity' => 4, 'lead_time_days' => 14, 'user_id' => $this->user->id]);
        $this->assertDatabaseHas('stock_movements', ['spare_part_id' => $this->part->id, 'transaction_type' => 'in', 'stock_before' => 3, 'stock_after' => 7]);
    }

    public function test_barang_keluar_mengurangi_stok(): void
    {
        $this->post(route('outgoing.store'), [
            'spare_part_id' => $this->part->id, 'transaction_date' => now()->toDateString(), 'quantity' => 2,
            'pic_name' => 'PIC Uji', 'usage_description' => 'Penggantian',
        ])->assertRedirect(route('outgoing.index'));

        $this->assertSame(1, $this->part->fresh()->current_stock);
        $this->assertDatabaseHas('outgoing_transactions', ['spare_part_id' => $this->part->id, 'quantity' => 2, 'die_number' => '90005']);
        $this->assertDatabaseHas('stock_movements', ['transaction_type' => 'out', 'stock_before' => 3, 'stock_after' => 1]);
    }

    public function test_barang_keluar_melebihi_stok_ditolak_dan_stok_tidak_berubah(): void
    {
        $this->post(route('outgoing.store'), [
            'spare_part_id' => $this->part->id, 'transaction_date' => now()->toDateString(), 'quantity' => 4,
        ])->assertSessionHasErrors(['quantity' => 'Jumlah keluar melebihi stok tersedia (3 pcs).']);

        $this->assertSame(3, $this->part->fresh()->current_stock);
        $this->assertDatabaseCount('outgoing_transactions', 0);
    }

    public function test_kuantitas_nol_tanggal_salah_dan_part_tidak_terdaftar_ditolak(): void
    {
        $this->post(route('incoming.store'), ['spare_part_id' => $this->part->id, 'transaction_date' => now()->toDateString(), 'quantity' => 0])
            ->assertSessionHasErrors(['quantity' => 'Kuantitas harus lebih dari nol.']);
        $this->post(route('incoming.store'), ['spare_part_id' => $this->part->id, 'transaction_date' => 'bukan-tanggal', 'quantity' => 1])
            ->assertSessionHasErrors('transaction_date');
        $this->post(route('incoming.store'), ['spare_part_id' => $this->part->id, 'transaction_date' => now()->addDay()->toDateString(), 'quantity' => 1])
            ->assertSessionHasErrors('transaction_date');
        $this->post(route('outgoing.store'), ['spare_part_id' => 9999, 'transaction_date' => now()->toDateString(), 'quantity' => 1])
            ->assertSessionHasErrors('spare_part_id');

        $this->assertSame(3, $this->part->fresh()->current_stock);
    }

    public function test_spare_part_nonaktif_tidak_dapat_ditransaksikan(): void
    {
        $this->part->update(['status' => SparePart::STATUS_INACTIVE]);

        $this->post(route('incoming.store'), ['spare_part_id' => $this->part->id, 'transaction_date' => now()->toDateString(), 'quantity' => 1])
            ->assertSessionHasErrors('spare_part_id');
    }

    public function test_saldo_dapat_ditelusuri_dari_stok_awal_dan_nomor_transaksi_berurutan(): void
    {
        $date = now()->toDateString();
        foreach ([['in', 5], ['out', 2], ['in', 1], ['out', 4]] as [$type, $qty]) {
            $this->post(route($type === 'in' ? 'incoming.store' : 'outgoing.store'), [
                'spare_part_id' => $this->part->id, 'transaction_date' => $date, 'quantity' => $qty,
            ])->assertSessionHasNoErrors();
        }

        $part = $this->part->fresh();
        $this->assertSame(3 + 5 - 2 + 1 - 4, $part->current_stock);

        // Stok awal + Σ masuk − Σ keluar = stok saat ini
        $in = $part->incomingTransactions()->sum('quantity');
        $out = $part->outgoingTransactions()->sum('quantity');
        $this->assertSame($part->initial_stock + $in - $out, $part->current_stock);

        // Rantai stock_before/stock_after tidak terputus
        $moves = $part->stockMovements()->orderBy('id')->get();
        for ($i = 1; $i < $moves->count(); $i++) {
            $this->assertSame($moves[$i - 1]->stock_after, $moves[$i]->stock_before);
        }

        $this->assertDatabaseHas('incoming_transactions', ['transaction_code' => 'BM-'.now()->format('Ymd').'-0002']);
        $this->assertDatabaseHas('outgoing_transactions', ['transaction_code' => 'BK-'.now()->format('Ymd').'-0002']);

        $this->get(route('history.index', ['code' => 'UJI-10']))->assertOk()->assertSee('BK-'.now()->format('Ymd').'-0002');
    }
}
