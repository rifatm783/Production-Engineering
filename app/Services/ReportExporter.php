<?php

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Auth;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Membuat file Excel (.xlsx) dan PDF dari hasil ReportBuilder. */
class ReportExporter
{
    /**
     * @param  array<int,array{0:string,1:string}>  $columns
     * @param  iterable<array<int,mixed>>  $rows
     */
    public function excel(string $title, string $subtitle, array $columns, iterable $rows, string $filename): StreamedResponse
    {
        if (! class_exists(Spreadsheet::class)) {
            throw new RuntimeException('Paket phpoffice/phpspreadsheet belum terpasang.');
        }

        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Laporan');
        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($columns));

        $sheet->setCellValue('A1', $title);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->setCellValue('A2', $subtitle);
        $sheet->getStyle('A2')->getFont()->getColor()->setRGB('5B6576');

        foreach ($columns as $i => [$label]) {
            $sheet->setCellValue([$i + 1, 4], $label);
        }
        $head = $sheet->getStyle("A4:{$lastCol}4");
        $head->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $head->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1E3A66');

        $r = 5;
        foreach ($rows as $row) {
            foreach (array_values($row) as $i => $value) {
                $sheet->setCellValueExplicit([$i + 1, $r], $value, is_int($value) || is_float($value)
                    ? \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC
                    : \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
            $r++;
        }

        foreach ($columns as $i => [, $align]) {
            $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
            $sheet->getColumnDimension($col)->setAutoSize(true);
            if ($align === 'r') {
                $sheet->getStyle("{$col}5:{$col}".max(5, $r - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            }
        }
        $sheet->freezePane('A5');

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, $filename.'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function pdf(string $title, string $subtitle, array $columns, iterable $rows, string $filename)
    {
        if (! class_exists(Dompdf::class)) {
            throw new RuntimeException('Paket dompdf/dompdf belum terpasang.');
        }

        $html = view('reports.pdf', [
            'title' => $title,
            'subtitle' => $subtitle,
            'columns' => $columns,
            'rows' => $rows,
            'printedBy' => Auth::user()?->name,
        ])->render();

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $pdf = new Dompdf($options);
        $pdf->loadHtml($html);
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'.pdf"',
        ]);
    }
}
