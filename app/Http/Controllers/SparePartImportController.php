<?php

namespace App\Http\Controllers;

use App\Models\SparePart;
use App\Services\SparePartImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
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
    public function store(Request $request, SparePartImporter $importer): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:5120'],
        ]);

        try {
            $plan = $importer->analyze($request->file('file')->getRealPath());
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'File tidak dapat dibaca. Pastikan memakai template Excel yang disediakan.');
        }

        $plan['file'] = $request->file('file')->getClientOriginalName();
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

        return redirect()->route('spare-parts.index')->with('success',
            "Import selesai: {$result['new']} spare part baru, {$result['update']} diperbarui.");
    }

    public function cancel(): RedirectResponse
    {
        session()->forget('import_plan');

        return redirect()->route('spare-parts.import');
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
                $r++;
            }
        }
        $sheet->getStyle('A1:G1')->getFont()->setBold(true);
        foreach (range('A', 'G') as $c) {
            $sheet->getColumnDimension($c)->setAutoSize(true);
        }
        $sheet->freezePane('A2');

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, $withData ? 'master-spare-part-'.now()->format('Ymd').'.xlsx' : 'template-import-spare-part.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
