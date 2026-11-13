<?php

namespace Tests\Feature;

use App\Models\Upload;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** Menu Berkas Unggahan: setiap file yang diunggah diarsipkan dan dapat diperiksa. */
class UploadArchiveTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    private function xlsx(array $rows, string $name = 'uji.xlsx'): UploadedFile
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray($rows);
        $path = tempnam(sys_get_temp_dir(), 'uji').'.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function masterFile(string $name = 'master-uji.xlsx'): UploadedFile
    {
        return $this->xlsx([
            ['Unique Code', 'Part Code', 'Nama Spare Part', 'Die Number', 'Customer', 'Satuan', 'Stok Awal'],
            ['UJI-UP1', 'PC-UP1', 'Part Upload Uji', '90001', 'UJI', 'pcs', 4],
        ], $name);
    }

    public function test_import_master_diarsipkan_dari_pratinjau_sampai_disimpan(): void
    {
        $this->post(route('spare-parts.import.store'), ['file' => $this->masterFile()]);
        $up = Upload::sole();
        $this->assertSame(Upload::CAT_MASTER, $up->category);
        $this->assertSame(Upload::ST_PREVIEW, $up->status);
        $this->assertSame('master-uji.xlsx', $up->original_name);
        $this->assertSame($this->admin->id, $up->user_id);
        Storage::disk('local')->assertExists($up->path);

        $this->post(route('spare-parts.import.confirm'));
        $this->assertSame(Upload::ST_APPLIED, $up->fresh()->status);
        $this->assertStringContainsString('1 spare part baru', $up->fresh()->summary);
    }

    public function test_pratinjau_yang_dibatalkan_atau_diganti_tercatat_dibatalkan(): void
    {
        $this->post(route('spare-parts.import.store'), ['file' => $this->masterFile('pertama.xlsx')]);
        $this->post(route('spare-parts.import.store'), ['file' => $this->masterFile('kedua.xlsx')]);
        $this->assertSame(Upload::ST_CANCELLED, Upload::where('original_name', 'pertama.xlsx')->value('status'));

        $this->post(route('spare-parts.import.cancel'));
        $this->assertSame(Upload::ST_CANCELLED, Upload::where('original_name', 'kedua.xlsx')->value('status'));
    }

    public function test_file_yang_ditolak_tetap_diarsipkan_dengan_alasannya(): void
    {
        $this->post(route('spare-parts.import.store'), ['file' => $this->xlsx([['salah', 'judul']], 'salah.xlsx')]);
        $up = Upload::sole();
        $this->assertSame(Upload::ST_REJECTED, $up->status);
        $this->assertStringContainsString('Baris judul tidak sesuai', $up->summary);
    }

    public function test_upload_opname_diarsipkan_dengan_kode_batch(): void
    {
        app(StockService::class)->createSparePart([
            'unique_code' => 'UJI-OP1', 'part_code' => 'PC', 'part_name' => 'Part', 'die_number' => null,
            'customer' => null, 'unit' => 'pcs', 'initial_stock' => 5, 'status' => 'active',
        ]);
        $file = $this->xlsx([['Unique Code', 'Stok Fisik'], ['UJI-OP1', 3]], 'opname-uji.xlsx');
        $this->post(route('opname.import'), ['file' => $file, 'adjustment_date' => now()->toDateString()]);

        $up = Upload::sole();
        $this->assertSame(Upload::CAT_OPNAME, $up->category);
        $this->assertSame(Upload::ST_APPLIED, $up->status);
        $this->assertStringStartsWith('SOB-', $up->reference);

        $bad = $this->xlsx([['Unique Code', 'Stok Fisik'], ['TIDAK-ADA', 3]], 'opname-salah.xlsx');
        $this->post(route('opname.import'), ['file' => $bad, 'adjustment_date' => now()->toDateString()]);
        $this->assertSame(Upload::ST_REJECTED, Upload::where('original_name', 'opname-salah.xlsx')->value('status'));
    }

    public function test_daftar_pratinjau_isi_excel_dan_unduh(): void
    {
        $this->post(route('spare-parts.import.store'), ['file' => $this->masterFile()]);
        $up = Upload::sole();

        $this->get(route('uploads.index'))->assertOk()->assertSee('master-uji.xlsx')->assertSee('Pratinjau, belum disimpan');
        $this->get(route('uploads.index', ['category' => 'opname_import']))->assertOk()->assertDontSee('master-uji.xlsx');
        $this->get(route('uploads.show', $up))->assertOk()->assertSee('Part Upload Uji')->assertSee('Unique Code');
        $this->get(route('uploads.download', $up))->assertOk()->assertDownload('master-uji.xlsx');
    }

    public function test_dokumen_pendukung_operator_boleh_unggah_hanya_admin_boleh_hapus(): void
    {
        $op = User::factory()->create(['role' => 'operator', 'status' => 'active']);
        $this->actingAs($op);
        $pdf = UploadedFile::fake()->create('pr-uji.pdf', 20, 'application/pdf');
        $this->post(route('uploads.store'), ['file' => $pdf, 'notes' => 'PR uji'])->assertRedirect();
        $doc = Upload::sole();
        $this->assertSame(Upload::CAT_DOCUMENT, $doc->category);
        $this->get(route('uploads.raw', $doc))->assertOk();
        $this->delete(route('uploads.destroy', $doc))->assertForbidden();

        $this->post(route('uploads.store'), ['file' => UploadedFile::fake()->create('virus.exe', 5)])->assertSessionHasErrors('file');

        $this->actingAs($this->admin);
        $this->delete(route('uploads.destroy', $doc))->assertRedirect(route('uploads.index'));
        $this->assertModelMissing($doc);
        Storage::disk('local')->assertMissing($doc->path);
    }

    public function test_file_import_tidak_dapat_dihapus_dan_pengunggah_tidak_dapat_dihapus_permanen(): void
    {
        $op = User::factory()->create(['role' => 'operator', 'status' => 'active']);
        $this->actingAs($op);
        $this->post(route('uploads.store'), ['file' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')]);
        $this->actingAs($this->admin);
        $this->assertTrue($op->hasDataHistory());

        $this->post(route('spare-parts.import.store'), ['file' => $this->masterFile()]);
        $imp = Upload::where('category', Upload::CAT_MASTER)->sole();
        $this->delete(route('uploads.destroy', $imp))->assertStatus(422);
    }

    public function test_tamu_tidak_dapat_membuka_file(): void
    {
        $this->post(route('spare-parts.import.store'), ['file' => $this->masterFile()]);
        $up = Upload::sole();
        auth()->logout();
        $this->get(route('uploads.download', $up))->assertRedirect(route('login'));
        $this->get(route('uploads.index'))->assertRedirect(route('login'));
    }
}
