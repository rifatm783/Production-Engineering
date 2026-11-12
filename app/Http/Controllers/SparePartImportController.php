<?php

namespace App\Http\Controllers;

use App\Services\SparePartImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SparePartImportController extends Controller
{
    public function create(): View
    {
        return view('spare-parts.import', ['headers' => SparePartImporter::HEADERS]);
    }

    public function store(Request $request, SparePartImporter $importer): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:5120'],
        ]);

        try {
            $result = $importer->import($request->file('file')->getRealPath());
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'File tidak dapat dibaca. Pastikan memakai template Excel yang disediakan.');
        }

        if ($result['errors']) {
            return back()->with('import_errors', $result['errors']);
        }

        return redirect()->route('spare-parts.index')->with('success', "{$result['imported']} spare part berhasil di-import.");
    }

    public function template(): StreamedResponse
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Master Spare Part');
        foreach (SparePartImporter::HEADERS as $i => $h) {
            $sheet->setCellValue([$i + 1, 1], $h);
            $sheet->getColumnDimensionByColumn($i + 1)->setWidth(20);
        }
        $sheet->getStyle('A1:G1')->getFont()->setBold(true);
        // Kolom kode diformat teks agar nilai seperti 00123 tidak berubah.
        $sheet->getStyle('A:E')->getNumberFormat()->setFormatCode('@');

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, 'template-import-spare-part.xlsx');
    }
}
