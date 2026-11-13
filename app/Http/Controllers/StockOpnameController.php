<?php

namespace App\Http\Controllers;

use App\Models\SparePart;
use App\Models\StockAdjustment;
use App\Models\Upload;
use App\Services\ActivityLogger;
use App\Services\StockService;
use App\Services\UploadArchive;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Stock opname: membandingkan stok sistem dengan hitung fisik dan
 * menyesuaikan selisihnya. Dapat dilakukan Admin/Supervisor maupun Operator;
 * setiap koreksi tercatat di audit trail beserta pelakunya.
 */
class StockOpnameController extends Controller
{
    public function __construct(private StockService $stock) {}

    public function index(Request $request): View
    {
        $adjustments = StockAdjustment::with(['sparePart', 'user'])
            ->when($request->input('q'), fn ($q, $v) => $q->where(fn ($w) => $w
                ->whereHas('sparePart', fn ($s) => $s->search($v))
                ->orWhere('adjustment_code', 'like', "%{$v}%")
                ->orWhere('batch_code', 'like', "%{$v}%")))
            ->when($request->input('hasil') === 'selisih', fn ($q) => $q->where('difference', '<>', 0))
            ->when($request->input('hasil') === 'sesuai', fn ($q) => $q->where('difference', 0))
            ->latest('adjustment_date')->latest('id')
            ->paginate(15)->withQueryString();

        $total = StockAdjustment::count();
        $match = StockAdjustment::where('difference', 0)->count();

        return view('opname.index', [
            'adjustments' => $adjustments,
            'parts' => SparePart::query()->withStockStatus()->active()->orderBy('spare_parts.unique_code')->get(),
            'summary' => [
                'total' => $total,
                'match' => $match,
                'accuracy' => $total ? round($match / $total * 100, 1) : null,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'spare_part_id' => ['required', 'integer', Rule::exists('spare_parts', 'id')],
            'adjustment_date' => ['required', 'date', 'before_or_equal:today'],
            'physical_stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $adj = $this->stock->adjust($data['spare_part_id'], $data['physical_stock'], $data['adjustment_date'], $data['notes'] ?? null);
        $msg = $adj->difference === 0
            ? "Opname {$adj->adjustment_code}: stok sesuai ({$adj->physical_stock})."
            : "Opname {$adj->adjustment_code}: stok disesuaikan {$adj->system_stock} → {$adj->physical_stock} (selisih ".($adj->difference > 0 ? '+' : '')."{$adj->difference}).";

        return redirect()->route('opname.index')->with('success', $msg);
    }

    /** Lembar kerja opname: daftar part aktif + stok sistem, kolom Stok Fisik dikosongkan. */
    public function template(): StreamedResponse
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Stock Opname');
        $headers = ['Unique Code', 'Part Code', 'Nama Spare Part', 'Die Number', 'Stok Sistem', 'Stok Fisik', 'Keterangan'];
        foreach ($headers as $i => $h) {
            $sheet->setCellValue([$i + 1, 1], $h);
        }
        $r = 2;
        foreach (SparePart::active()->orderBy('unique_code')->cursor() as $p) {
            $sheet->setCellValueExplicit([1, $r], $p->unique_code, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit([2, $r], $p->part_code, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue([3, $r], $p->part_name);
            $sheet->setCellValueExplicit([4, $r], (string) $p->die_number, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue([5, $r], $p->current_stock);
            $r++;
        }
        $sheet->getStyle('A1:G1')->getFont()->setBold(true);
        $sheet->getStyle('F1:F'.max(1, $r - 1))->getFill()->setFillType('solid')->getStartColor()->setRGB('FFF6DF');
        foreach (range('A', 'G') as $c) {
            $sheet->getColumnDimension($c)->setAutoSize(true);
        }
        $sheet->freezePane('A2');

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, 'lembar-stock-opname-'.now()->format('Ymd').'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Upload hasil opname massal. Semua baris diperiksa dulu; satu kesalahan = tidak ada yang disimpan. */
    public function import(Request $request, UploadArchive $archive): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:5120'],
            'adjustment_date' => ['required', 'date', 'before_or_equal:today'],
        ]);
        $reject = function (string $summary) use ($archive, $request): void {
            $archive->store($request->file('file'), Upload::CAT_OPNAME, Upload::ST_REJECTED, $summary,
                null, 'Tanggal opname '.$request->input('adjustment_date'));
        };

        try {
            $rows = IOFactory::load($request->file('file')->getRealPath())->getActiveSheet()->toArray(null, true, false, false);
        } catch (\Throwable $e) {
            $reject('File tidak dapat dibaca sebagai Excel.');

            return back()->with('error', 'File tidak dapat dibaca. Gunakan lembar kerja opname yang diunduh dari halaman ini.');
        }

        $head = array_map(fn ($h) => mb_strtolower(trim((string) $h)), $rows[0] ?? []);
        $iCode = array_search('unique code', $head, true);
        $iPhys = array_search('stok fisik', $head, true);
        $iNote = array_search('keterangan', $head, true);
        if ($iCode === false || $iPhys === false) {
            $reject('Kolom "Unique Code" dan "Stok Fisik" tidak ditemukan di baris judul.');

            return back()->with('error', 'Kolom "Unique Code" dan "Stok Fisik" tidak ditemukan di baris judul.');
        }

        $parts = SparePart::pluck('id', 'unique_code')->mapWithKeys(fn ($id, $c) => [mb_strtolower($c) => $id]);
        $errors = [];
        $valid = [];
        $seen = [];
        foreach (array_slice($rows, 1) as $i => $row) {
            $line = $i + 2;
            $code = trim((string) ($row[$iCode] ?? ''));
            $phys = $row[$iPhys] ?? null;
            if ($code === '' && ($phys === null || $phys === '')) {
                continue;
            }
            if ($phys === null || $phys === '') {
                continue; // part tidak dihitung pada opname ini
            }
            $v = Validator::make(['phys' => $phys], ['phys' => ['integer', 'min:0']]);
            if ($v->fails()) {
                $errors[] = "Baris {$line}: Stok Fisik {$code} harus bilangan bulat ≥ 0.";

                continue;
            }
            $key = mb_strtolower($code);
            if (! isset($parts[$key])) {
                $errors[] = "Baris {$line}: Unique Code {$code} tidak terdaftar.";

                continue;
            }
            if (isset($seen[$key])) {
                $errors[] = "Baris {$line}: Unique Code {$code} muncul dua kali (juga di baris {$seen[$key]}).";

                continue;
            }
            $seen[$key] = $line;
            $valid[] = [$parts[$key], (int) $phys, $iNote !== false ? (trim((string) ($row[$iNote] ?? '')) ?: null) : null];
        }

        if ($errors) {
            $reject(UploadArchive::errorSummary($errors));

            return back()->with('opname_errors', $errors);
        }
        if (! $valid) {
            $reject('Tidak ada baris dengan Stok Fisik yang terisi.');

            return back()->with('error', 'Tidak ada baris dengan Stok Fisik yang terisi.');
        }

        $batch = 'SOB-'.now()->format('YmdHis');
        $diff = 0;
        DB::transaction(function () use ($valid, $request, $batch, &$diff) {
            foreach ($valid as [$id, $phys, $note]) {
                $adj = $this->stock->adjust($id, $phys, $request->input('adjustment_date'), $note, $batch);
                $diff += $adj->difference !== 0 ? 1 : 0;
            }
        });
        $archive->store($request->file('file'), Upload::CAT_OPNAME, Upload::ST_APPLIED,
            count($valid).' part dihitung: '.(count($valid) - $diff).' sesuai, '.$diff.' disesuaikan.',
            $batch, 'Tanggal opname '.$request->input('adjustment_date'));
        ActivityLogger::log('opname.import', "Upload stock opname {$batch}: ".count($valid)." part dihitung, {$diff} selisih.");

        return redirect()->route('opname.index', ['q' => $batch])->with('success',
            count($valid)." part tercatat pada opname {$batch}: ".(count($valid) - $diff)." sesuai, {$diff} disesuaikan.");
    }
}
