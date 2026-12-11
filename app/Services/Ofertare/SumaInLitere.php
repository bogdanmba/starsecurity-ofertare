<?php

namespace App\Services\Ofertare;

/**
 * Scrie o sumă în lei în litere, în limba română:
 * 524374.00 → „cinci sute douăzeci și patru de mii trei sute șaptezeci și patru lei”.
 */
class SumaInLitere
{
    private const UNITATI_M = ['zero', 'unu', 'doi', 'trei', 'patru', 'cinci', 'șase', 'șapte', 'opt', 'nouă'];

    private const ADOLESCENTI = ['zece', 'unsprezece', 'doisprezece', 'treisprezece', 'paisprezece', 'cincisprezece',
        'șaisprezece', 'șaptesprezece', 'optsprezece', 'nouăsprezece'];

    private const ZECI = [2 => 'douăzeci', 'treizeci', 'patruzeci', 'cincizeci', 'șaizeci', 'șaptezeci', 'optzeci', 'nouăzeci'];

    public static function lei(float|string $suma): string
    {
        $bani = (int) round(((float) $suma) * 100);
        $lei = intdiv($bani, 100);
        $bani %= 100;

        $text = self::cuSubstantiv($lei, 'un leu', 'lei');
        if ($bani > 0) {
            $text .= ' și '.self::cuSubstantiv($bani, 'un ban', 'bani');
        }

        return $text;
    }

    /** Număr + substantiv, cu „de” unde cere gramatica. */
    private static function cuSubstantiv(int $n, string $singular, string $plural): string
    {
        if ($n === 1) {
            return $singular;
        }

        return self::numar($n, false).' '.self::de($n).$plural;
    }

    private static function de(int $n): string
    {
        $r = $n % 100;

        return ($n >= 20 && ($r === 0 || $r >= 20)) ? 'de ' : '';
    }

    /** Numărul întreg în litere, masculin (implicit) sau feminin. */
    public static function numar(int $n, bool $feminin = false): string
    {
        if ($n === 0) {
            return 'zero';
        }
        $parts = [];

        $milioane = intdiv($n, 1_000_000);
        $mii = intdiv($n % 1_000_000, 1000);
        $rest = $n % 1000;

        if ($milioane > 0) {
            $parts[] = $milioane === 1 ? 'un milion' : self::sub1000($milioane, true).' '.self::de($milioane).'milioane';
        }
        if ($mii > 0) {
            $parts[] = $mii === 1 ? 'o mie' : self::sub1000($mii, true).' '.self::de($mii).'mii';
        }
        if ($rest > 0) {
            $parts[] = self::sub1000($rest, $feminin);
        }

        return implode(' ', $parts);
    }

    private static function sub1000(int $n, bool $feminin): string
    {
        $parts = [];
        $sute = intdiv($n, 100);
        $r = $n % 100;

        if ($sute === 1) {
            $parts[] = 'o sută';
        } elseif ($sute === 2) {
            $parts[] = 'două sute';
        } elseif ($sute > 2) {
            $parts[] = self::UNITATI_M[$sute].' sute';
        }

        if ($r > 0) {
            $parts[] = self::sub100($r, $feminin);
        }

        return implode(' ', $parts);
    }

    private static function sub100(int $n, bool $feminin): string
    {
        if ($n < 10) {
            return match (true) {
                $n === 1 => $feminin ? 'una' : 'unu',
                $n === 2 => $feminin ? 'două' : 'doi',
                default => self::UNITATI_M[$n],
            };
        }
        if ($n < 20) {
            return ($n === 12 && $feminin) ? 'douăsprezece' : self::ADOLESCENTI[$n - 10];
        }
        $z = self::ZECI[intdiv($n, 10)];
        $u = $n % 10;

        return $u === 0 ? $z : $z.' și '.self::sub100($u, $feminin);
    }
}
