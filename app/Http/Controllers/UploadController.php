<?php

namespace App\Http\Controllers;

use App\Models\Upload;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\UploadArchive;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\Response;

/** Menu Berkas Unggahan: daftar, pratinjau, dan unduh semua file yang pernah diunggah. */
class UploadController extends Controller
{
    private const PREVIEW_ROWS = 300;
    private const PREVIEW_COLS = 30;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'category' => ['nullable', Rule::in(array_keys(Upload::CATEGORY_LABELS))],
            'status' => ['nullable', Rule::in(array_keys(Upload::STATUS_LABELS))],
            'user' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        return view('uploads.index', [
            'files' => Upload::with('user')->filter($filters)->latest('id')->paginate(20)->withQueryString(),
            'filters' => $filters,
            'users' => User::whereIn('id', Upload::select('user_id')->whereNotNull('user_id'))->orderBy('name')->get(),
            'counts' => Upload::selectRaw('category, count(*) as n')->groupBy('category')->pluck('n', 'category'),
            'totalSize' => (int) Upload::sum('size'),
        ]);
    }

    /** Unggah dokumen pendukung (Excel asli perusahaan, PR, foto, dll.) sebagai arsip. */
    public function store(Request $request, UploadArchive $archive): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,pdf,doc,docx,png,jpg,jpeg', 'max:10240'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], ['file' => 'file', 'notes' => 'keterangan']);

        $upload = $archive->store($request->file('file'), Upload::CAT_DOCUMENT, Upload::ST_ARCHIVED,
            null, null, $request->input('notes'));
        ActivityLogger::log('upload.document', "Mengunggah dokumen {$upload->original_name}.", $upload);

        return redirect()->route('uploads.show', $upload)->with('success', "File {$upload->original_name} tersimpan di arsip.");
    }

    public function show(Request $request, Upload $upload): View
    {
        $preview = null;
        if ($upload->isSpreadsheet()) {
            $preview = $this->spreadsheetPreview($upload, (int) $request->query('sheet', 0));
        }

        return view('uploads.show', ['file' => $upload, 'preview' => $preview]);
    }

    public function download(Upload $upload): Response
    {
        abort_unless(Storage::disk(UploadArchive::DISK)->exists($upload->path), 404);
        ActivityLogger::log('upload.download', "Mengunduh berkas {$upload->original_name}.", $upload);

        return Storage::disk(UploadArchive::DISK)->download($upload->path, $upload->original_name);
    }

    /** Menampilkan PDF/gambar langsung di halaman pratinjau. */
    public function raw(Upload $upload): Response
    {
        abort_unless($upload->isInlineViewable() && Storage::disk(UploadArchive::DISK)->exists($upload->path), 404);

        return response()->file(Storage::disk(UploadArchive::DISK)->path($upload->path), [
            'Content-Type' => Upload::INLINE[$upload->extension],
            'Content-Disposition' => 'inline; filename="berkas.'.$upload->extension.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Hanya dokumen pendukung yang boleh dihapus; file import/opname adalah bukti data. */
    public function destroy(Upload $upload): RedirectResponse
    {
        abort_unless($upload->category === Upload::CAT_DOCUMENT, 422,
            'File import dan opname adalah bukti perubahan data sehingga tidak dapat dihapus.');

        Storage::disk(UploadArchive::DISK)->delete($upload->path);
        ActivityLogger::log('upload.delete', "Menghapus dokumen {$upload->original_name}.", null,
            ['before' => $upload->only(['original_name', 'size', 'notes', 'created_at'])]);
        $upload->delete();

        return redirect()->route('uploads.index')->with('success', "Dokumen {$upload->original_name} dihapus.");
    }

    private function spreadsheetPreview(Upload $upload, int $sheetIndex): array
    {
        $path = Storage::disk(UploadArchive::DISK)->path($upload->path);
        if (! is_file($path)) {
            return ['error' => 'File fisik tidak ditemukan di server.'];
        }

        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $names = $reader->listWorksheetNames($path);
            $sheetIndex = max(0, min($sheetIndex, count($names) - 1));
            $reader->setLoadSheetsOnly([$names[$sheetIndex]]);
            $sheet = $reader->load($path)->getActiveSheet();

            $maxRow = $sheet->getHighestDataRow();
            $maxCol = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
            $lastCol = Coordinate::stringFromColumnIndex(max(1, min($maxCol, self::PREVIEW_COLS)));
            $lastRow = max(1, min($maxRow, self::PREVIEW_ROWS));
            $rows = $sheet->rangeToArray("A1:{$lastCol}{$lastRow}", null, true, true, false);

            return [
                'sheets' => $names,
                'sheet' => $sheetIndex,
                'rows' => $rows,
                'totalRows' => $maxRow,
                'totalCols' => $maxCol,
                'truncatedRows' => $maxRow > self::PREVIEW_ROWS,
                'truncatedCols' => $maxCol > self::PREVIEW_COLS,
            ];
        } catch (\Throwable $e) {
            report($e);

            return ['error' => 'Isi file tidak dapat ditampilkan. Silakan unduh untuk membukanya di Excel.'];
        }
    }
}
