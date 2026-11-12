<?php

namespace App\Console\Commands;

use App\Services\InventoryCalculator;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class CalculateInventoryParameters extends Command
{
    protected $signature = 'inventory:calculate
        {--from= : Tanggal awal periode (YYYY-MM-DD)}
        {--to= : Tanggal akhir periode (YYYY-MM-DD)}';

    protected $description = 'Menghitung ulang Safety Stock dan Reorder Point semua spare part aktif';

    public function handle(InventoryCalculator $calculator): int
    {
        $to = $this->option('to') ? Carbon::parse($this->option('to')) : now();
        $from = $this->option('from')
            ? Carbon::parse($this->option('from'))
            : $to->copy()->subMonths(config('inventory.default_period_months'))->addDay();

        $result = $calculator->calculateAll($from, $to);

        $this->info("Periode {$from->toDateString()} s.d. {$to->toDateString()}");
        $this->info("Terhitung: {$result['calculated']} | Data belum mencukupi: {$result['insufficient']}");

        return self::SUCCESS;
    }
}
