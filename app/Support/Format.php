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

    /** Rupiah tanpa desimal bila bulat: Rp 1.250.000 atau Rp 12.500,50. */
    public static function rupiah(int|float|string|null $value, string $empty = '—'): string
    {
        if ($value === null || $value === '') {
            return $empty;
        }
        $v = (float) $value;

        return 'Rp '.number_format($v, floor($v) == $v ? 0 : 2, ',', '.');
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
