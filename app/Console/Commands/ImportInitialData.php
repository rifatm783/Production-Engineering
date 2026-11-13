<?php

namespace App\Console\Commands;

use App\Models\SparePart;
use App\Models\Upload;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\InventoryCalculator;
use App\Services\StockService;
use App\Services\UploadArchive;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Memasukkan data awal hasil konsolidasi file Excel perusahaan:
 * master spare part (stok awal per tanggal cut-off) lalu transaksi
 * barang masuk/keluar secara berurutan, sehingga saldo akhir dapat
 * ditelusuri dari kartu stok.
 */
class ImportInitialData extends Command
{
    protected $signature = 'inventory:import-awal
        {file : File JSON hasil konsolidasi}
        {--cutoff=2025-12-31 : Tanggal posisi stok awal}
        {--username=admin : Akun yang tercatat sebagai pelaku import}
        {--sumber=* : File Excel asli perusahaan yang ikut diarsipkan di menu Berkas Unggahan}';

    protected $description = 'Import data awal master spare part dan transaksi dari file konsolidasi Excel';

    public function handle(StockService $stock, InventoryCalculator $calculator): int
    {
        if (SparePart::exists()) {
            $this->error('Tabel spare part sudah berisi data. Import data awal hanya untuk database kosong.');

            return self::FAILURE;
        }

        $user = User::where('username', $this->option('username'))->first();
        if (! $user) {
            $this->error('Akun '.$this->option('username').' tidak ditemukan.');

            return self::FAILURE;
        }
        Auth::login($user);

        $data = json_decode(file_get_contents($this->argument('file')), true, flags: JSON_THROW_ON_ERROR);
        $cutoff = $this->option('cutoff');

        DB::transaction(function () use ($data, $stock, $cutoff) {
            $ids = [];
            foreach ($data['parts'] as $p) {
                $part = $stock->createSparePart([
                    'unique_code' => $p['unique_code'],
                    'part_code' => $p['part_code'],
                    'part_name' => $p['part_name'] !== '' ? $p['part_name'] : '-',
                    'die_number' => $p['die_number'] ?: null,
                    'customer' => $p['customer'] ?: null,
                    'unit' => $p['unit'],
                    'initial_stock' => $p['initial'],
                    'status' => SparePart::STATUS_ACTIVE,
                ], $cutoff);
                $ids[$p['unique_code']] = $part->id;
            }
            $this->info(count($ids).' spare part dimasukkan (stok awal per '.$cutoff.').');

            foreach ($data['transactions'] as $t) {
                $payload = [
                    'spare_part_id' => $ids[$t['code']],
                    'transaction_date' => $t['date'],
                    'quantity' => $t['qty'],
                    'document_reference' => 'Import Excel 2026',
                ];
                if ($t['type'] === 'in') {
                    $stock->recordIncoming($payload + ['lead_time_days' => $t['lt'], 'notes' => 'Data awal dari file Data Incoming & Outgoing Sparepart']);
                } else {
                    $stock->recordOutgoing($payload + ['usage_description' => 'Data awal dari file Data Incoming & Outgoing Sparepart']);
                }
            }
            $this->info(count($data['transactions']).' transaksi dimasukkan.');
        });

        $from = Carbon::parse($cutoff)->addDay();
        $result = $calculator->calculateAll($from, now());
        $this->info("SS/ROP periode {$from->toDateString()} s.d. ".now()->toDateString().": {$result['calculated']} terhitung, {$result['insufficient']} data belum mencukupi.");

        $archive = app(UploadArchive::class);
        $summary = count($data['parts']).' spare part dan '.count($data['transactions']).' transaksi dimasukkan (stok awal per '.$cutoff.').';
        $archive->storeLocalFile($this->argument('file'), Upload::CAT_INITIAL, Upload::ST_APPLIED, $summary, $user->id);
        foreach ((array) $this->option('sumber') as $src) {
            if (is_file($src)) {
                $archive->storeLocalFile($src, Upload::CAT_INITIAL, Upload::ST_APPLIED, 'File sumber data awal. '.$summary, $user->id);
            } else {
                $this->warn("File sumber tidak ditemukan: {$src}");
            }
        }

        ActivityLogger::log('spare_part.import', 'Import data awal: '.count($data['parts']).' spare part dan '.count($data['transactions']).' transaksi dari file Excel perusahaan.');

        return self::SUCCESS;
    }
}
