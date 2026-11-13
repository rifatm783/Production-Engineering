<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Pengaturan yang dapat diubah Admin/Supervisor dari aplikasi. */
class SettingController extends Controller
{
    public function lowStock(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'low_stock_threshold' => ['required', 'integer', 'min:0', 'max:1000'],
        ], [], ['low_stock_threshold' => 'batas stok hampir habis']);

        $old = Setting::lowStockThreshold();
        $new = (int) $data['low_stock_threshold'];
        Setting::put(Setting::LOW_STOCK, $new);
        ActivityLogger::log('setting.low_stock', "Mengubah batas stok hampir habis dari {$old} menjadi {$new}.", null,
            ['before' => ['batas_hampir_habis' => $old], 'after' => ['batas_hampir_habis' => $new]]);

        return back()->with('success', $new === 0
            ? 'Peringatan stok hampir habis dimatikan.'
            : "Batas stok hampir habis disimpan: part dengan stok 1 sampai {$new} diberi peringatan.");
    }
}
