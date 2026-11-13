<?php

namespace App\Http\Controllers;

use App\Models\SparePart;
use App\Models\Upload;
use App\Services\UploadArchive;
use App\Services\SparePartImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SparePartImportController extends Controller
{
    public function create(): View
    {
        return view('spare-parts.import', [
            'headers' => SparePartImporter::HEADERS,
            'plan' => session('import_plan'),
            'fields' => SparePartImporter::FIELDS,
        ]);
    }

    /** Langkah 1: unggah & pratinjau (belum ada data yang disimpan). */
    public function store(Request $request, SparePartImporter $importer, UploadArchive $archive): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:5120'],
        ]);
        $this->cancelPending();

        try {
            $plan = $importer->analyze($request->file('file')->getRealPath());
        } catch (\Throwable $e) {
            report($e);
            $archive->store($request->file('file'), Upload::CAT_MASTER, Upload::ST_REJECTED, 'File tidak dapat dibaca sebagai Excel.');

            return back()->with('error', 'File tidak dapat dibaca. Pastikan memakai template Excel yang disediakan.');
        }

        $upload = $archive->store($request->file('file'), Upload::CAT_MASTER,
            $plan['errors'] ? Upload::ST_REJECTED : Upload::ST_PREVIEW,
            $plan['errors'] ? UploadArchive::errorSummary($plan['errors'])
                : 'Pratinjau: '.$this->n($plan['new']).' baru, '.$this->n($plan['update']).' perubahan, '.$this->n($plan['same']).' tidak berubah.');

        $plan['file'] = $request->file('file')->getClientOriginalName();
        $plan['upload_id'] = $upload->id;
        session(['import_plan' => $plan]);

        return redirect()->route('spare-parts.import');
    }

    /** Langkah 2: konfirmasi & simpan. */
    public function confirm(SparePartImporter $importer): RedirectResponse
    {
        $plan = session('import_plan');
        if (! $plan || $plan['errors']) {
            return redirect()->route('spare-parts.import')->with('error', 'Tidak ada rencana import yang valid. Unggah ulang file.');
        }

        $result = $importer->apply($plan);
        session()->forget('import_plan');
        Upload::whereKey($plan['upload_id'] ?? 0)->update([
            'status' => Upload::ST_APPLIED,
            'summary' => "Disimpan: {$result['new']} spare part baru, {$result['update']} diperbarui.",
        ]);

        return redirect()->route('spare-parts.index')->with('success',
            "Import selesai: {$result['new']} spare part baru, {$result['update']} diperbarui.");
    }

    public function cancel(): RedirectResponse
    {
        $this->cancelPending();
        session()->forget('import_plan');

        return redirect()->route('spare-parts.import');
    }

    private function n(mixed $v): int
    {
        return is_countable($v) ? count($v) : (int) $v;
    }

    /** Pratinjau sebelumnya yang tidak dilanjutkan ditandai dibatalkan. */
    private function cancelPending(): void
    {
        $id = session('import_plan.upload_id');
        if ($id) {
            Upload::whereKey($id)->where('status', Upload::ST_PREVIEW)->update(['status' => Upload::ST_CANCELLED]);
        }
    }

    /** Template kosong, atau berisi data saat ini (untuk direvisi lalu diunggah ulang). */
    public function template(Request $request): StreamedResponse
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Master Spare Part');
        foreach (SparePartImporter::HEADERS as $i => $h) {
            $sheet->setCellValue([$i + 1, 1], $h);
        }

        $withData = $request->boolean('isi');
        if ($withData) {
            $r = 2;
            foreach (SparePart::orderBy('unique_code')->cursor() as $p) {
                foreach ([$p->unique_code, $p->part_code, $p->part_name, (string) $p->die_number, (string) $p->customer, $p->unit] as $i => $v) {
                    $sheet->setCellValueExplicit([$i + 1, $r], $v, DataType::TYPE_STRING);
                }
                $sheet->setCellValue([7, $r], $p->initial_stock);
                if ($p->unit_price !== null) {
                    $sheet->setCellValue([8, $r], (float) $p->unit_price);
                }
                if ($p->criticality) {
                    $sheet->setCellValue([9, $r], $p->criticality);
                }
                if ($p->supplier) {
                    $sheet->setCellValueExplicit([10, $r], $p->supplier, DataType::TYPE_STRING);
                }
                if ($p->standard_lead_time) {
                    $sheet->setCellValue([11, $r], $p->standard_lead_time);
                }
                $r++;
            }
        }
        $last = max(500, ($r ?? 2) + 200);
        $sheet->getStyle("H2:H{$last}")->getNumberFormat()->setFormatCode('#,##0');
        // Pilihan Tingkat Kritis berupa daftar tarik-turun di Excel.
        $dv = $sheet->getCell('I2')->getDataValidation();
        $dv->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(true)
            ->setShowErrorMessage(true)->setErrorTitle('Criticality')->setError('Pilih A, B, atau C.')
            ->setFormula1('"'.implode(',', SparePart::CRITICALITY_LABELS).'"');
        $dv->setSqref("I2:I{$last}");
        $lt = $sheet->getCell('K2')->getDataValidation();
        $lt->setType(DataValidation::TYPE_WHOLE)->setAllowBlank(true)->setOperator(DataValidation::OPERATOR_BETWEEN)
            ->setFormula1('1')->setFormula2('365')->setShowErrorMessage(true)->setErrorTitle('Lead Time Standar')
            ->setError('Isi bilangan bulat 1–365 (hari kerja).');
        $lt->setSqref("K2:K{$last}");
        $sheet->getStyle('A1:K1')->getFont()->setBold(true);
        foreach (range('A', 'K') as $c) {
            $sheet->getColumnDimension($c)->setAutoSize(true);
        }
        $sheet->freezePane('A2');

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, $withData ? 'master-spare-part-'.now()->format('Ymd').'.xlsx' : 'template-import-spare-part.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
