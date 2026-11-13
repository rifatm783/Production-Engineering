<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class Setting extends Model
{
    public const LOW_STOCK = 'low_stock_threshold';

    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['key', 'value', 'updated_by'];

    /** @var array<string, string|null>|null */
    private static ?array $cache = null;

    public static function value(string $key, mixed $default = null): mixed
    {
        if (self::$cache === null) {
            try {
                self::$cache = Schema::hasTable('settings') ? self::query()->pluck('value', 'key')->all() : [];
            } catch (\Throwable) {
                self::$cache = [];
            }
        }

        return array_key_exists($key, self::$cache) && self::$cache[$key] !== null ? self::$cache[$key] : $default;
    }

    public static function put(string $key, mixed $value): void
    {
        self::query()->updateOrCreate(['key' => $key], ['value' => (string) $value, 'updated_by' => Auth::id()]);
        self::$cache = null;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }

    /**
     * Batas stok "hampir habis": stok > 0 dan ≤ nilai ini diberi peringatan
     * lebih dulu sebelum habis, walaupun SS/ROP belum dapat dihitung.
     */
    public static function lowStockThreshold(): int
    {
        return max(0, (int) self::value(self::LOW_STOCK, config('inventory.low_stock_threshold', 1)));
    }
}
