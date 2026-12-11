<?php

namespace App\Services\Ofertare;

use Carbon\Carbon;

class Format
{
    /** 524374.5 → „524.374,50”; zecimale=null: 2 doar dacă numărul are fracție. */
    public static function numar(float|int|string|null $x, ?int $zecimale = null): string
    {
        if ($x === null || $x === '') {
            return '';
        }
        $x = (float) $x;
        $zecimale ??= (abs($x - round($x)) < 0.005) ? 0 : 2;

        return number_format($x, $zecimale, ',', '.');
    }

    /** Acceptă „524374.00”, „524.374,00”, „524 374” sau „29,93”. */
    public static function parse(mixed $v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        // „17.520” sau „524.374” sunt separatori de mii în română, nu zecimale.
        if (preg_match('/^\s*\d{1,3}(\.\d{3})+\s*$/', (string) $v)) {
            return (float) str_replace('.', '', (string) $v);
        }
        if (is_numeric($v)) {
            return (float) $v;
        }
        $s = preg_replace('/[^\d.,\-]/', '', (string) $v);
        if ($s === '' || $s === '-') {
            return null;
        }
        $lastComma = strrpos($s, ',');
        $lastDot = strrpos($s, '.');
        if ($lastComma !== false && ($lastDot === false || $lastComma > $lastDot)) {
            // virgula e separator zecimal
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } elseif ($lastDot !== false && $lastComma === false && substr_count($s, '.') > 1) {
            $s = str_replace('.', '', $s); // 1.234.567
        } elseif ($lastDot !== false && $lastComma === false && preg_match('/\.\d{3}$/', $s)) {
            $s = str_replace('.', '', $s); // 524.374 = separator de mii
        } else {
            $s = str_replace(',', '', $s);
        }

        return is_numeric($s) ? (float) $s : null;
    }

    /** „10.12.2026 10:00”, „2026-12-10 10:00”, „10.12.2026” → Carbon (Europe/Bucharest). */
    public static function data(?string $v): ?Carbon
    {
        if (! $v) {
            return null;
        }
        $v = trim(str_replace(['ora', ','], ' ', $v));
        $v = preg_replace('/\s+/', ' ', $v);
        foreach (['d.m.Y H:i', 'd.m.Y', 'Y-m-d H:i', 'Y-m-d', 'd/m/Y H:i', 'd/m/Y'] as $fmt) {
            try {
                $d = Carbon::createFromFormat($fmt, $v, 'Europe/Bucharest');
                if ($d !== false && $d->format($fmt) === $v) {
                    return str_contains($fmt, 'H') ? $d : $d->setTime(23, 59);
                }
            } catch (\Throwable) {
            }
        }
        if (preg_match('/(\d{2})\.(\d{2})\.(\d{4})(?:\D+(\d{1,2}):(\d{2}))?/', $v, $m)) {
            return Carbon::create((int) $m[3], (int) $m[2], (int) $m[1], (int) ($m[4] ?? 23), (int) ($m[5] ?? 59), 0, 'Europe/Bucharest');
        }

        return null;
    }
}
