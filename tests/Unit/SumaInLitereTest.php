<?php

use App\Services\Ofertare\Format;
use App\Services\Ofertare\SumaInLitere;

it('scrie sumele în litere corect', function (float $suma, string $asteptat) {
    expect(SumaInLitere::lei($suma))->toBe($asteptat);
})->with([
    [1, 'un leu'],
    [2, 'doi lei'],
    [12, 'doisprezece lei'],
    [20, 'douăzeci de lei'],
    [21, 'douăzeci și unu de lei'],
    [101, 'o sută unu lei'],
    [1000, 'o mie de lei'],
    [2000, 'două mii de lei'],
    [12000, 'douăsprezece mii de lei'],
    [22000, 'douăzeci și două de mii de lei'],
    [524374, 'cinci sute douăzeci și patru de mii trei sute șaptezeci și patru de lei'],
    [523848, 'cinci sute douăzeci și trei de mii opt sute patruzeci și opt de lei'],
    [5243.50, 'cinci mii două sute patruzeci și trei de lei și cincizeci de bani'],
    [1000000, 'un milion de lei'],
    [0.01, 'zero lei și un ban'],
]);

it('citește numere scrise în formate românești', function (mixed $in, ?float $out) {
    expect(Format::parse($in))->toBe($out);
})->with([
    ['524374.00', 524374.0], ['524.374,00', 524374.0], ['524.374', 524374.0], ['17.520', 17520.0],
    ['29,93', 29.93], ['29.93', 29.93], ['1.234.567', 1234567.0], ['', null], [null, null], ['5 243 lei', 5243.0],
]);

it('formatează numere în stil românesc', function () {
    expect(Format::numar(524374))->toBe('524.374')
        ->and(Format::numar(29.9, 2))->toBe('29,90')
        ->and(Format::numar(5243.5))->toBe('5.243,50');
});

it('citește termene', function () {
    expect(Format::data('15.01.2027 10:00')?->format('Y-m-d H:i'))->toBe('2027-01-15 10:00')
        ->and(Format::data('15.01.2027')?->format('H:i'))->toBe('23:59')
        ->and(Format::data('15.01.2027 ora 10:00')?->format('H:i'))->toBe('10:00')
        ->and(Format::data('nu e dată'))->toBeNull();
});
