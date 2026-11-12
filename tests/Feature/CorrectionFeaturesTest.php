<?php

namespace Tests\Feature;

use App\Models\InventoryParameter;
use App\Models\OutgoingTransaction;
use App\Models\SparePart;
use App\Models\StockAdjustment;
use App\Models\User;
use App\Services\InventoryCalculator;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** Pembatalan transaksi, stock opname, import mode perbarui, dan reset data. */
class CorrectionFeaturesTest extends TestCase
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

    private function part(string $code = 'UJI-K1', int $initial = 10): SparePart
    {
        return $this->stock->createSparePart([
            'unique_code' => $code, 'part_code' => 'PC-'.$code, 'part_name' => 'Part '.$code, 'die_number' => '90001',
            'customer' => null, 'unit' => 'pcs', 'initial_stock' => $initial, 'status' => 'active',
        ]);
    }

    private function xlsx(array $rows): UploadedFile
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray($rows);
        $path = tempnam(sys_get_temp_dir(), 'uji').'.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'uji.xlsx', null, null, true);
    }

    public function test_pembatalan_barang_keluar_mengembalikan_stok_dan_tidak_dihitung_ss(): void
    {
        $part = $this->part();
        $trx = $this->stock->recordOutgoing(['spare_part_id' => $part->id, 'transaction_date' => now()->toDateString(), 'quantity' => 3]);
        $this->assertSame(7, $part->fresh()->current_stock);

        $this->post(route('outgoing.cancel', $trx), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('outgoing.cancel', $trx), ['reason' => 'Salah input, seharusnya 2'])->assertSessionHas('success');

        $this->assertSame(10, $part->fresh()->current_stock);
        $this->assertNotNull($trx->fresh()->cancelled_at);
        $this->assertDatabaseHas('stock_movements', ['spare_part_id' => $part->id, 'transaction_type' => 'cancel_out', 'stock_before' => 7, 'stock_after' => 10]);
        $this->assertDatabaseHas('activity_logs', ['activity' => 'outgoing.cancel', 'user_id' => $this->admin->id]);

        // Tidak bisa dibatalkan dua kali
        $this->post(route('outgoing.cancel', $trx), ['reason' => 'Coba batal lagi'])->assertSessionHasErrors('reason');
        $this->assertSame(10, $part->fresh()->current_stock);

        // Tidak ikut perhitungan SS/ROP
        $p = app(InventoryCalculator::class)->calculate($part, Carbon::now()->subMonth(), Carbon::now());
        $this->assertSame(0, $p->demand_data_points);

        // Tampil di riwayat dengan nomor transaksi aslinya
        $this->get(route('history.index', ['type' => 'cancel_out']))->assertOk()->assertSee($trx->transaction_code)->assertSee('Batal keluar');
    }

    public function test_pembatalan_barang_masuk_ditolak_bila_barang_sudah_terpakai(): void
    {
        $part = $this->part('UJI-K2', 0);
        $in = $this->stock->recordIncoming(['spare_part_id' => $part->id, 'transaction_date' => now()->toDateString(), 'quantity' => 5]);
        $this->stock->recordOutgoing(['spare_part_id' => $part->id, 'transaction_date' => now()->toDateString(), 'quantity' => 4]);

        $this->post(route('incoming.cancel', $in), ['reason' => 'Salah part'])->assertSessionHasErrors('reason');
        $this->assertSame(1, $part->fresh()->current_stock);
        $this->assertNull($in->fresh()->cancelled_at);
    }

    public function test_operator_tidak_dapat_membatalkan_transaksi_tetapi_dapat_opname(): void
    {
        $part = $this->part();
        $trx = $this->stock->recordOutgoing(['spare_part_id' => $part->id, 'transaction_date' => now()->toDateString(), 'quantity' => 1]);
        $op = User::factory()->create();

        $this->actingAs($op)->post(route('outgoing.cancel', $trx), ['reason' => 'coba-coba'])->assertForbidden();
        $this->actingAs($op)->post(route('opname.store'), ['spare_part_id' => $part->id, 'adjustment_date' => now()->toDateString(), 'physical_stock' => 1])
            ->assertRedirect(route('opname.index'));
        $this->assertSame(1, $part->fresh()->current_stock);
        $this->assertDatabaseHas('activity_logs', ['activity' => 'opname.adjust', 'user_id' => $op->id]);
        $this->actingAs($op)->get(route('opname.index'))->assertOk();
        $this->assertNull($trx->fresh()->cancelled_at);
    }

    public function test_stock_opname_satu_part(): void
    {
        $part = $this->part('UJI-O1', 10);

        $this->post(route('opname.store'), ['spare_part_id' => $part->id, 'adjustment_date' => now()->toDateString(), 'physical_stock' => 8, 'notes' => 'Hitung rak A'])
            ->assertRedirect(route('opname.index'));
        $this->assertSame(8, $part->fresh()->current_stock);
        $this->assertDatabaseHas('stock_adjustments', ['spare_part_id' => $part->id, 'system_stock' => 10, 'physical_stock' => 8, 'difference' => -2]);
        $this->assertDatabaseHas('stock_movements', ['spare_part_id' => $part->id, 'transaction_type' => 'adjustment', 'quantity' => 2, 'stock_before' => 10, 'stock_after' => 8]);

        // Hasil sesuai: tercatat, tetapi tanpa pergerakan stok
        $this->post(route('opname.store'), ['spare_part_id' => $part->id, 'adjustment_date' => now()->toDateString(), 'physical_stock' => 8]);
        $this->assertSame(2, StockAdjustment::count());
        $this->assertSame(1, $part->stockMovements()->where('transaction_type', 'adjustment')->count());

        // Opname tidak dihitung sebagai pemakaian dan stok awal kini terkunci
        $p = app(InventoryCalculator::class)->calculate($part, Carbon::now()->subMonth(), Carbon::now());
        $this->assertSame(0, $p->demand_data_points);
        $this->assertTrue($part->fresh()->hasTransactions());

        $this->get(route('opname.index'))->assertOk()->assertSee('50,0 %');
        $this->get(route('reports.index', ['type' => 'opname']))->assertOk()->assertSee('UJI-O1');
    }

    public function test_stock_opname_massal_dari_excel(): void
    {
        $a = $this->part('UJI-M1', 5);
        $b = $this->part('UJI-M2', 3);
        $this->part('UJI-M3', 7);

        $this->get(route('opname.template'))->assertOk();

        // Satu baris salah -> tidak ada yang disimpan
        $bad = $this->xlsx([['Unique Code', 'Part Code', 'Nama Spare Part', 'Die Number', 'Stok Sistem', 'Stok Fisik', 'Keterangan'],
            ['UJI-M1', '', '', '', 5, 5, ''], ['UJI-XX', '', '', '', 0, 2, '']]);
        $this->post(route('opname.import'), ['file' => $bad, 'adjustment_date' => now()->toDateString()])->assertSessionHas('opname_errors');
        $this->assertSame(0, StockAdjustment::count());

        $good = $this->xlsx([['Unique Code', 'Part Code', 'Nama Spare Part', 'Die Number', 'Stok Sistem', 'Stok Fisik', 'Keterangan'],
            ['UJI-M1', '', '', '', 5, 5, ''], ['UJI-M2', '', '', '', 3, 1, 'Ada yang rusak'], ['UJI-M3', '', '', '', 7, null, '']]);
        $this->post(route('opname.import'), ['file' => $good, 'adjustment_date' => now()->toDateString()])->assertSessionHas('success');

        $this->assertSame(2, StockAdjustment::count());
        $this->assertSame(5, $a->fresh()->current_stock);
        $this->assertSame(1, $b->fresh()->current_stock);
    }

    public function test_import_excel_pratinjau_lalu_perbarui_tanpa_mengubah_stok(): void
    {
        $part = $this->part('UJI-I1', 6);
        $head = ['Unique Code', 'Part Code', 'Nama Spare Part', 'Die Number', 'Customer', 'Satuan', 'Stok Awal'];

        $file = $this->xlsx([$head,
            ['UJI-I1', 'PC-UJI-I1-REV', 'Part Revisi', '90009', 'Customer B', 'pcs', 99],
            ['UJI-I2', 'PC-UJI-I2', 'Part Baru', 90010, '', '', 4]]);
        $this->post(route('spare-parts.import.store'), ['file' => $file])->assertRedirect(route('spare-parts.import'));

        // Pratinjau: belum ada yang tersimpan
        $this->assertSame(1, SparePart::count());
        $this->get(route('spare-parts.import'))->assertOk()->assertSee('PC-UJI-I1-REV')->assertSee('Part Baru');

        $this->post(route('spare-parts.import.confirm'))->assertRedirect(route('spare-parts.index'));
        $fresh = $part->fresh();
        $this->assertSame('PC-UJI-I1-REV', $fresh->part_code);
        $this->assertSame('90009', $fresh->die_number);
        $this->assertSame(6, $fresh->current_stock, 'Stok part lama tidak boleh berubah lewat import');
        $new = SparePart::where('unique_code', 'UJI-I2')->firstOrFail();
        $this->assertSame(4, $new->current_stock);
        $this->assertSame('90010', $new->die_number);
        $this->assertDatabaseHas('activity_logs', ['activity' => 'spare_part.update', 'subject_id' => $part->id]);

        // File dengan kode ganda ditolak
        $dup = $this->xlsx([$head, ['UJI-I3', 'A', 'A', '', '', '', 0], ['UJI-I3', 'B', 'B', '', '', '', 0]]);
        $this->post(route('spare-parts.import.store'), ['file' => $dup]);
        $this->post(route('spare-parts.import.confirm'))->assertSessionHas('error');
        $this->assertSame(0, SparePart::where('unique_code', 'UJI-I3')->count());
    }

    public function test_reset_data_mengosongkan_persediaan_tetapi_akun_tetap(): void
    {
        $part = $this->part();
        $this->stock->recordOutgoing(['spare_part_id' => $part->id, 'transaction_date' => now()->toDateString(), 'quantity' => 1]);
        InventoryParameter::create(['spare_part_id' => $part->id, 'calculation_status' => 'insufficient_data', 'calculated_at' => now()]);
        $users = User::count();

        $this->artisan('inventory:reset-data', ['--yes' => true])->assertSuccessful();

        $this->assertSame(0, SparePart::count());
        $this->assertSame(0, OutgoingTransaction::count());
        $this->assertSame($users, User::count());
    }
}
