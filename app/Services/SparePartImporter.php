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
    public const HEADERS = ['Unique Code', 'Part Code', 'Nama Spare Part', 'Die Number', 'Customer', 'Satuan', 'Stok Awal',
        'Harga Satuan (Rp)', 'Criticality (A/B/C)', 'Supplier', 'Lead Time Standar (hari kerja)'];

    /** 7 kolom pertama wajib & berurutan; kolom tambahan dikenali dari judulnya (boleh tidak ada). */
    private const REQUIRED_HEADERS = 7;

    /** Judul kolom tambahan yang dikenali (termasuk judul template lama). */
    private const OPTIONAL_HEADERS = [
        'unit_price' => ['harga satuan (rp)', 'harga satuan', 'harga'],
        'criticality' => ['criticality (a/b/c)', 'criticality', 'tingkat kritis'],
        'supplier' => ['supplier'],
        'standard_lead_time' => ['lead time standar (hari kerja)', 'lead time standar', 'lead time'],
    ];

    /** Kolom yang kosong di Excel berarti "tidak diubah". */
    private const OPTIONAL_FIELDS = ['unit_price', 'criticality', 'supplier', 'standard_lead_time'];

    public const FIELDS = ['part_code' => 'Part code', 'part_name' => 'Nama', 'die_number' => 'Die number', 'customer' => 'Customer', 'unit' => 'Satuan',
        'unit_price' => 'Harga satuan', 'criticality' => 'Criticality', 'supplier' => 'Supplier', 'standard_lead_time' => 'Lead time standar'];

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
        $required = array_slice($expected, 0, self::REQUIRED_HEADERS);
        if (array_slice($header, 0, self::REQUIRED_HEADERS) !== $required) {
            $plan['errors'][] = 'Baris judul tidak sesuai template. Urutan kolom harus: '.implode(', ', self::HEADERS).'.';

            return $plan;
        }
        $col = [];
        foreach (self::OPTIONAL_HEADERS as $field => $aliases) {
            foreach ($header as $i => $h) {
                if ($i >= self::REQUIRED_HEADERS && in_array($h, $aliases, true)) {
                    $col[$field] = $i;
                    break;
                }
            }
        }
        $width = max(self::REQUIRED_HEADERS, count($header));

        $existing = SparePart::all()->keyBy(fn ($p) => mb_strtolower($p->unique_code));
        $seen = [];

        foreach (array_slice($rows, 1) as $i => $row) {
            $line = $i + 2;
            $row = array_map(fn ($v) => is_string($v) ? trim(preg_replace('/\s+/', ' ', $v)) : $v, array_pad($row, $width, null));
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
            // Kolom tambahan yang kosong berarti "tidak diubah".
            $cell = fn ($f) => isset($col[$f]) ? $row[$col[$f]] : null;
            $price = self::parsePrice($cell('unit_price'));
            $critRaw = mb_strtolower(trim((string) $cell('criticality')));
            $crit = $critRaw === '' ? null : (SparePart::CRITICALITY_ALIASES[$critRaw] ?? false);
            $supplier = $str($cell('supplier'));
            $ltRaw = $cell('standard_lead_time');
            $lt = $ltRaw === null || $ltRaw === '' ? null
                : (is_numeric($ltRaw) && (float) $ltRaw == (int) $ltRaw && (int) $ltRaw >= 1 && (int) $ltRaw <= 365 ? (int) $ltRaw : false);
            if ($price === false) {
                $plan['errors'][] = "Baris {$line}: Harga Satuan harus berupa angka ≥ 0 (contoh 125000).";
            }
            if ($crit === false) {
                $plan['errors'][] = "Baris {$line}: Criticality harus A, B, atau C.";
            }
            if ($lt === false) {
                $plan['errors'][] = "Baris {$line}: Lead Time Standar harus bilangan bulat 1–365 (hari kerja).";
            }
            if ($supplier !== null && mb_strlen($supplier) > 100) {
                $plan['errors'][] = "Baris {$line}: Supplier maksimal 100 karakter.";
                $supplier = false;
            }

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
            if ($v->fails() || $key === '' || $price === false || $crit === false || $lt === false || $supplier === false) {
                continue;
            }

            $data['initial_stock'] = (int) $data['initial_stock'];
            $optional = array_filter(['unit_price' => $price, 'criticality' => $crit, 'supplier' => $supplier, 'standard_lead_time' => $lt], fn ($x) => $x !== null);
            if ($part = $existing[$key] ?? null) {
                $changes = [];
                foreach (array_keys(self::FIELDS) as $f) {
                    if (in_array($f, self::OPTIONAL_FIELDS, true)) {
                        if (! array_key_exists($f, $optional)) {
                            continue;
                        }
                        $old = $f === 'unit_price' && $part->unit_price !== null ? (float) $part->unit_price : $part->{$f};
                        if ($old !== $optional[$f]) {
                            $changes[$f] = [$old, $optional[$f]];
                        }

                        continue;
                    }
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
                $plan['new'][] = $data + $optional + ['status' => SparePart::STATUS_ACTIVE];
            }
        }

        if (! $plan['errors'] && ! $plan['new'] && ! $plan['update'] && ! $plan['same']) {
            $plan['errors'][] = 'File tidak berisi data.';
        }

        return $plan;
    }

    /** Angka harga dari Excel: 125000, "125.000", "Rp 125.000", "12.500,50". false = tidak valid, null = kosong. */
    public static function parsePrice(mixed $v): float|false|null
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_int($v) || is_float($v)) {
            return $v >= 0 ? round((float) $v, 2) : false;
        }
        $s = preg_replace('/^rp\.?\s*/i', '', trim((string) $v));
        $s = str_replace(' ', '', $s);
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $s) || preg_match('/^\d+,\d{1,2}$/', $s)) {
            $s = str_replace(['.', ','], ['', '.'], $s);   // format Indonesia
        } elseif (preg_match('/^\d{1,3}(,\d{3})+(\.\d{1,2})?$/', $s)) {
            $s = str_replace(',', '', $s);                  // format Inggris
        }
        if (! is_numeric($s) || (float) $s < 0) {
            return false;
        }

        return round((float) $s, 2);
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
