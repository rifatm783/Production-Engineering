<?php

namespace Tests\Feature;

use App\Models\SparePart;
use App\Models\User;
use App\Services\SparePartImporter;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** Permintaan perusahaan: harga satuan & tingkat kritis diisi sendiri oleh pengguna. */
class PriceCriticalityTest extends TestCase
{
    use RefreshDatabase;

    private User $op;

    protected function setUp(): void
    {
        parent::setUp();
        $this->op = User::factory()->create(['role' => 'operator', 'status' => 'active']);
        $this->actingAs($this->op);
    }

    private function part(string $code, int $stock = 0): SparePart
    {
        return app(StockService::class)->createSparePart([
            'unique_code' => $code, 'part_code' => 'PC-'.$code, 'part_name' => 'Part '.$code, 'die_number' => null,
            'customer' => null, 'unit' => 'pcs', 'initial_stock' => $stock, 'status' => 'active',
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

    public function test_operator_mengisi_harga_dan_kritis_lewat_formulir(): void
    {
        $p = $this->part('UJI-H1', 4);
        $this->put(route('spare-parts.update', $p), [
            'unique_code' => 'UJI-H1', 'part_code' => 'PC-UJI-H1', 'part_name' => 'Part UJI-H1', 'unit' => 'pcs',
            'initial_stock' => 4, 'status' => 'active', 'unit_price' => '125000', 'criticality' => 'A',
        ])->assertSessionHasNoErrors();

        $p->refresh();
        $this->assertSame('125000.00', $p->unit_price);
        $this->assertSame('A', $p->criticality);
        $this->assertNotNull($p->price_updated_at);
        $this->assertSame(500000.0, $p->stockValue());

        $this->get(route('spare-parts.index'))->assertSee('Rp 125.000')->assertSee('crit-a', false);
        $this->get(route('spare-parts.show', $p))->assertSee('Rp 125.000')->assertSee('Rp 500.000');
        $this->get(route('dashboard'))->assertSee('Rp 500.000');

        $this->put(route('spare-parts.update', $p), [
            'unique_code' => 'UJI-H1', 'part_code' => 'PC-UJI-H1', 'part_name' => 'Part UJI-H1', 'unit' => 'pcs',
            'initial_stock' => 4, 'status' => 'active', 'unit_price' => '-5', 'criticality' => 'paling',
        ])->assertSessionHasErrors(['unit_price', 'criticality']);
    }

    public function test_import_excel_mengisi_harga_dan_kritis_tanpa_mengubah_yang_kosong(): void
    {
        $a = $this->part('UJI-I1');
        $b = $this->part('UJI-I2');
        $b->update(['unit_price' => 7000, 'criticality' => 'C']);
        $head = ['Unique Code', 'Part Code', 'Nama Spare Part', 'Die Number', 'Customer', 'Satuan', 'Stok Awal', 'Harga Satuan (Rp)', 'Tingkat Kritis'];

        $this->post(route('spare-parts.import.store'), ['file' => $this->xlsx([$head,
            ['UJI-I1', 'PC-UJI-I1', 'Part UJI-I1', '', '', 'pcs', 0, 'Rp 1.250.000', 'Tinggi'],
            ['UJI-I2', 'PC-UJI-I2', 'Part UJI-I2', '', '', 'pcs', 0, '', ''],
            ['UJI-I3', 'PC-UJI-I3', 'Part Baru', '', '', 'pcs', 2, 15000.5, 'sedang'],
        ])]);
        $this->assertEmpty(session('import_plan.errors'));
        $this->post(route('spare-parts.import.confirm'))->assertSessionHas('success');

        $this->assertSame(['1250000.00', 'A'], [$a->fresh()->unit_price, $a->fresh()->criticality]);
        $this->assertSame(['7000.00', 'C'], [$b->fresh()->unit_price, $b->fresh()->criticality]);
        $new = SparePart::where('unique_code', 'UJI-I3')->sole();
        $this->assertSame(['15000.50', 'B'], [$new->unit_price, $new->criticality]);
    }

    public function test_import_menolak_harga_dan_kritis_yang_salah_serta_file_lama_tetap_diterima(): void
    {
        $this->part('UJI-L1');
        $head = ['Unique Code', 'Part Code', 'Nama Spare Part', 'Die Number', 'Customer', 'Satuan', 'Stok Awal', 'Harga Satuan (Rp)', 'Tingkat Kritis'];
        $this->post(route('spare-parts.import.store'), ['file' => $this->xlsx([$head,
            ['UJI-L1', 'PC-UJI-L1', 'Part UJI-L1', '', '', 'pcs', 0, 'mahal', 'gawat'],
        ])]);
        $errors = session('import_plan.errors');
        $this->assertCount(2, $errors);

        $this->post(route('spare-parts.import.store'), ['file' => $this->xlsx([array_slice($head, 0, 7),
            ['UJI-L1', 'PC-UJI-L1', 'Part UJI-L1 rev', '', '', 'pcs', 0],
        ])]);
        $this->assertEmpty(session('import_plan.errors'));
        $this->assertCount(1, session('import_plan.update'));
    }

    public function test_template_excel_berisi_kolom_harga_dan_daftar_pilihan_kritis(): void
    {
        $p = $this->part('UJI-T1');
        $p->update(['unit_price' => 9000, 'criticality' => 'B', 'supplier' => 'PT Uji', 'standard_lead_time' => 12]);
        $res = $this->get(route('spare-parts.import.template', ['isi' => 1]))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
        file_put_contents($path, $res->streamedContent());
        $sheet = IOFactory::load($path)->getActiveSheet();

        $this->assertSame(SparePartImporter::HEADERS, $sheet->rangeToArray('A1:K1')[0]);
        $this->assertEquals(9000, $sheet->getCell('H2')->getValue());
        $this->assertSame('B', $sheet->getCell('I2')->getValue());
        $this->assertSame('PT Uji', $sheet->getCell('J2')->getValue());
        $this->assertEquals(12, $sheet->getCell('K2')->getValue());
        $this->assertSame('list', $sheet->getCell('I2')->getDataValidation()->getType());
    }

    public function test_urutan_dan_filter_kritis_di_dashboard_monitoring_notifikasi(): void
    {
        $this->part('UJI-RENDAH')->update(['criticality' => 'C']);
        $this->part('UJI-TINGGI')->update(['criticality' => 'A']);
        $this->part('UJI-TANPA');

        $this->get(route('dashboard'))->assertSeeInOrder(['UJI-TINGGI', 'UJI-RENDAH', 'UJI-TANPA']);
        $this->get(route('notifications.index'))->assertSeeInOrder(['UJI-TINGGI', 'UJI-RENDAH', 'UJI-TANPA']);
        $this->get(route('notifications.index', ['crit' => 'A']))->assertSee('UJI-TINGGI')->assertDontSee('UJI-RENDAH');
        $this->get(route('monitoring.index', ['crit' => 'none']))->assertSee('UJI-TANPA')->assertDontSee('UJI-TINGGI');
        $this->get(route('spare-parts.index', ['crit' => 'C']))->assertSee('UJI-RENDAH')->assertDontSee('UJI-TINGGI');
        $this->get(route('reports.index', ['type' => 'empty']))->assertSeeInOrder(['UJI-TINGGI', 'UJI-RENDAH']);
    }

    public function test_parse_harga_berbagai_format(): void
    {
        $this->assertSame(125000.0, SparePartImporter::parsePrice('125.000'));
        $this->assertSame(125000.0, SparePartImporter::parsePrice('Rp 125.000'));
        $this->assertSame(12500.5, SparePartImporter::parsePrice('12.500,50'));
        $this->assertSame(1250000.0, SparePartImporter::parsePrice('1,250,000'));
        $this->assertSame(99.5, SparePartImporter::parsePrice(99.5));
        $this->assertNull(SparePartImporter::parsePrice(''));
        $this->assertFalse(SparePartImporter::parsePrice('-1'));
        $this->assertFalse(SparePartImporter::parsePrice('abc'));
    }
}
