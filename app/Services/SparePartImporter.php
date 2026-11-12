<?php

namespace App\Services;

use App\Models\SparePart;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

/**
 * Import master data dari Excel dalam dua langkah:
 *   1. analyze(): membaca file dan menyusun rencana (part baru, part yang
 *      datanya berubah, yang tidak berubah, dan kesalahan) untuk pratinjau.
 *   2. apply(): menyimpan rencana setelah pengguna menekan konfirmasi.
 * Stok part yang SUDAH ada tidak pernah diubah lewat import; perubahan
 * stok hanya lewat transaksi atau stock opname.
 */
class SparePartImporter
{
    public const HEADERS = ['Unique Code', 'Part Code', 'Nama Spare Part', 'Die Number', 'Customer', 'Satuan', 'Stok Awal'];

    public const FIELDS = ['part_code' => 'Part code', 'part_name' => 'Nama', 'die_number' => 'Die number', 'customer' => 'Customer', 'unit' => 'Satuan'];

    public function __construct(private StockService $stock) {}

    /** @return array{new:array, update:array, same:int, errors:array<int,string>} */
    public function analyze(string $path): array
    {
        if (! class_exists(IOFactory::class)) {
            throw new RuntimeException('Paket phpoffice/phpspreadsheet belum terpasang.');
        }

        $rows = IOFactory::load($path)->getActiveSheet()->toArray(null, true, false, false);
        $plan = ['new' => [], 'update' => [], 'same' => 0, 'errors' => []];

        $header = array_map(fn ($h) => mb_strtolower(trim((string) $h)), $rows[0] ?? []);
        $expected = array_map('mb_strtolower', self::HEADERS);
        if (array_slice($header, 0, count($expected)) !== $expected) {
            $plan['errors'][] = 'Baris judul tidak sesuai template. Urutan kolom harus: '.implode(', ', self::HEADERS).'.';

            return $plan;
        }

        $existing = SparePart::all()->keyBy(fn ($p) => mb_strtolower($p->unique_code));
        $seen = [];

        foreach (array_slice($rows, 1) as $i => $row) {
            $line = $i + 2;
            $row = array_map(fn ($v) => is_string($v) ? trim(preg_replace('/\s+/', ' ', $v)) : $v, array_pad($row, 7, null));
            if (count(array_filter($row, fn ($v) => $v !== null && $v !== '')) === 0) {
                continue;
            }
            $str = fn ($v) => $v === null || $v === '' ? null : (is_float($v) && floor($v) == $v ? (string) (int) $v : (string) $v);

            $data = [
                'unique_code' => (string) $str($row[0]),
                'part_code' => (string) $str($row[1]),
                'part_name' => (string) $str($row[2]),
                'die_number' => $str($row[3]),
                'customer' => $str($row[4]),
                'unit' => $str($row[5]) ?? 'pcs',
                'initial_stock' => $row[6] === null || $row[6] === '' ? 0 : $row[6],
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
                'initial_stock' => 'Stok Awal', 'unit' => 'Satuan', 'die_number' => 'Die Number',
            ]);
            foreach ($v->errors()->all() as $msg) {
                $plan['errors'][] = "Baris {$line}: {$msg}";
            }

            $key = mb_strtolower($data['unique_code']);
            if ($key !== '' && isset($seen[$key])) {
                $plan['errors'][] = "Baris {$line}: Unique Code {$data['unique_code']} ganda di dalam file (juga di baris {$seen[$key]}).";
            }
            $seen[$key] = $line;
            if ($v->fails() || $key === '') {
                continue;
            }

            $data['initial_stock'] = (int) $data['initial_stock'];
            if ($part = $existing[$key] ?? null) {
                $changes = [];
                foreach (array_keys(self::FIELDS) as $f) {
                    if ((string) $part->{$f} !== (string) $data[$f]) {
                        $changes[$f] = [$part->{$f}, $data[$f]];
                    }
                }
                if ($changes) {
                    $plan['update'][] = ['id' => $part->id, 'unique_code' => $part->unique_code, 'changes' => $changes];
                } else {
                    $plan['same']++;
                }
            } else {
                $plan['new'][] = $data + ['status' => SparePart::STATUS_ACTIVE];
            }
        }

        if (! $plan['errors'] && ! $plan['new'] && ! $plan['update'] && ! $plan['same']) {
            $plan['errors'][] = 'File tidak berisi data.';
        }

        return $plan;
    }

    /** @return array{new:int, update:int} */
    public function apply(array $plan): array
    {
        if ($plan['errors']) {
            throw new RuntimeException('Rencana import masih memiliki kesalahan.');
        }

        DB::transaction(function () use ($plan) {
            foreach ($plan['new'] as $data) {
                $this->stock->createSparePart($data);
            }
            foreach ($plan['update'] as $u) {
                $part = SparePart::lockForUpdate()->findOrFail($u['id']);
                $part->fill(array_map(fn ($c) => $c[1], $u['changes']))->save();
                ActivityLogger::log('spare_part.update', "Memperbarui data spare part {$part->unique_code} lewat import Excel.", $part, [
                    'before' => array_map(fn ($c) => $c[0], $u['changes']),
                    'after' => array_map(fn ($c) => $c[1], $u['changes']),
                ]);
            }
        });

        ActivityLogger::log('spare_part.import', 'Import Excel: '.count($plan['new']).' spare part baru, '.count($plan['update']).' diperbarui.');

        return ['new' => count($plan['new']), 'update' => count($plan['update'])];
    }
}
