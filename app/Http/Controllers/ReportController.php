<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use App\Services\ReportBuilder;
use App\Services\ReportExporter;
use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ReportController extends Controller
{
    private const PDF_MAX_ROWS = 2500;

    public function __construct(private ReportBuilder $builder) {}

    public function index(Request $request): View
    {
        [$type, $filters] = $this->filters($request);
        $report = $this->builder->build($type, $filters);
        $page = $report['query']->paginate(15)->withQueryString();

        return view('reports.index', [
            'type' => $type,
            'filters' => $filters,
            'report' => $report,
            'page' => $page,
            'rows' => $page->getCollection()->map($report['map']),
        ]);
    }

    public function export(Request $request, string $format, ReportExporter $exporter)
    {
        [$type, $filters] = $this->filters($request);
        $report = $this->builder->build($type, $filters);
        $rows = $report['query']->get()->map($report['map']);

        $subtitle = $this->subtitle($type, $filters).' · Dibuat '.Format::datetime(now()).' oleh '.$request->user()->name;
        $filename = Str::slug($report['title']).'-'.now()->format('Ymd-His');

        ActivityLogger::log('report.export', "Mengunduh {$report['title']} ({$format}, {$rows->count()} baris).");

        // Dompdf menyusun tabel besar cukup lama (±870 baris ≈ 10 detik).
        // Batasi PDF agar server tidak kehabisan waktu; Excel tidak dibatasi.
        if ($format === 'pdf' && $rows->count() > self::PDF_MAX_ROWS) {
            return back()->with('error', "Laporan berisi {$rows->count()} baris, terlalu banyak untuk PDF (maksimal ".self::PDF_MAX_ROWS.' baris). Persempit filter tanggal/pencarian atau unduh versi Excel.');
        }
        if ($format === 'pdf') {
            @set_time_limit(300);
        }

        try {
            return $format === 'excel'
                ? $exporter->excel($report['title'], $subtitle, $report['columns'], $rows, $filename)
                : $exporter->pdf($report['title'], $subtitle, $report['columns'], $rows, $filename);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    private function filters(Request $request): array
    {
        $data = $request->validate([
            'type' => ['nullable', 'in:'.implode(',', array_keys(ReportBuilder::TYPES))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'q' => ['nullable', 'string', 'max:100'],
            'die' => ['nullable', 'string', 'max:50'],
        ]);
        $type = $data['type'] ?? 'stock';

        if (ReportBuilder::usesPeriod($type)) {
            $data['from'] ??= in_array($type, ReportBuilder::LONG_PERIOD, true)
                ? now()->subMonths(6)->toDateString()
                : now()->startOfMonth()->toDateString();
            $data['to'] ??= now()->toDateString();
        }

        return [$type, $data];
    }

    private function subtitle(string $type, array $f): string
    {
        if (ReportBuilder::usesPeriod($type)) {
            return 'Periode '.Format::date($f['from']).' s.d. '.Format::date($f['to']);
        }

        return 'Posisi per '.Format::date(now());
    }
}
