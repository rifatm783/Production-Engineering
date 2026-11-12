<?php

namespace App\Services;

use App\Models\SparePart;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

/**
 * Import master data dari Excel. Prinsip "semua atau tidak sama sekali":
 * bila ada satu baris bermasalah, tidak ada data yang disimpan dan seluruh
 * kesalahan ditampilkan agar file dapat diperbaiki terlebih dahulu.
 */
class SparePartImporter
{
    public const HEADERS = ['Unique Code', 'Part Code', 'Nama Spare Part', 'Die Number', 'Customer', 'Satuan', 'Stok Awal'];

    public function __construct(private StockService $stock) {}

    /** @return array{imported:int, errors:array<int,string>} */
    public function import(string $path): array
    {
        if (! class_exists(IOFactory::class)) {
            throw new RuntimeException('Paket phpoffice/phpspreadsheet belum terpasang.');
        }

        $sheet = IOFactory::load($path)->getActiveSheet();
        $rows = $sheet->toArray(null, true, false, false);

        $header = array_map(fn ($h) => mb_strtolower(trim((string) $h)), $rows[0] ?? []);
        $expected = array_map('mb_strtolower', self::HEADERS);
        if (array_slice($header, 0, count($expected)) !== $expected) {
            return ['imported' => 0, 'errors' => ['Baris judul tidak sesuai template. Urutan kolom harus: '.implode(', ', self::HEADERS).'.']];
        }

        $errors = [];
        $valid = [];
        $seen = [];
        $existing = SparePart::pluck('unique_code')->map(fn ($c) => mb_strtolower($c))->flip();

        foreach (array_slice($rows, 1) as $i => $row) {
            $line = $i + 2;
            $row = array_map(fn ($v) => is_string($v) ? trim($v) : $v, array_pad($row, 7, null));
            if (count(array_filter($row, fn ($v) => $v !== null && $v !== '')) === 0) {
                continue;
            }

            $data = [
                'unique_code' => (string) $row[0],
                'part_code' => (string) $row[1],
                'part_name' => (string) $row[2],
                'die_number' => $row[3] !== null && $row[3] !== '' ? (string) $row[3] : null,
                'customer' => $row[4] !== null && $row[4] !== '' ? (string) $row[4] : null,
                'unit' => $row[5] !== null && $row[5] !== '' ? (string) $row[5] : 'pcs',
                'initial_stock' => $row[6] === null || $row[6] === '' ? 0 : $row[6],
                'status' => SparePart::STATUS_ACTIVE,
            ];

            $v = Validator::make($data, [
                'unique_code' => ['required', 'max:50'],
                'part_code' => ['required', 'max:100'],
                'part_name' => ['required', 'max:150'],
                'die_number' => ['nullable', 'max:50'],
                'customer' => ['nullable', 'max:50'],
                'unit' => ['required', 'max:20'],
                'initial_stock' => ['required', 'integer', 'min:0'],
            ], [], [
                'unique_code' => 'Unique Code', 'part_code' => 'Part Code', 'part_name' => 'Nama Spare Part',
                'initial_stock' => 'Stok Awal', 'unit' => 'Satuan',
            ]);

            foreach ($v->errors()->all() as $msg) {
                $errors[] = "Baris {$line}: {$msg}";
            }

            $key = mb_strtolower($data['unique_code']);
            if ($key !== '' && isset($existing[$key])) {
                $errors[] = "Baris {$line}: Unique Code {$data['unique_code']} sudah terdaftar di sistem.";
            } elseif ($key !== '' && isset($seen[$key])) {
                $errors[] = "Baris {$line}: Unique Code {$data['unique_code']} ganda di dalam file (juga di baris {$seen[$key]}).";
            }
            $seen[$key] = $line;

            $data['initial_stock'] = (int) $data['initial_stock'];
            $valid[] = $data;
        }

        if ($errors) {
            return ['imported' => 0, 'errors' => $errors];
        }
        if (! $valid) {
            return ['imported' => 0, 'errors' => ['File tidak berisi data.']];
        }

        DB::transaction(function () use ($valid) {
            foreach ($valid as $data) {
                $this->stock->createSparePart($data);
            }
        });

        ActivityLogger::log('spare_part.import', 'Import '.count($valid).' spare part dari Excel.');

        return ['imported' => count($valid), 'errors' => []];
    }
}
