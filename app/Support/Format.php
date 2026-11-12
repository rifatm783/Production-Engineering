<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/** Format angka & tanggal gaya Indonesia (koma desimal). */
class Format
{
    public static function num(int|float|string|null $value, int $decimals = 0, string $empty = '—'): string
    {
        if ($value === null || $value === '') {
            return $empty;
        }

        return number_format((float) $value, $decimals, ',', '.');
    }

    public static function date($value, string $format = 'd M Y', string $empty = '—'): string
    {
        if (! $value) {
            return $empty;
        }

        return Carbon::parse($value)->locale('id')->translatedFormat($format);
    }

    public static function datetime($value, string $empty = '—'): string
    {
        return self::date($value, 'd M Y H.i', $empty);
    }
}
