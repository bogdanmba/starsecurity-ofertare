<?php

use App\Services\Ofertare\CalculatorPret;
use Tests\TestCase;

uses(TestCase::class);

it('calculează costul minim legal din salariul minim, sporul de noapte și CAM', function () {
    $c = app(CalculatorPret::class)->calculeaza(['salariu_minim' => 4325, 'ore_lunare_norma' => 168, 'pondere_noapte_pct' => 33.33, 'spor_noapte_pct' => 25, 'cam_pct' => 2.25], 29.93);
    $salariu = 4325 / 168;
    $asteptat = ($salariu + $salariu * 0.3333 * 0.25) * 1.0225;
    expect($c['cost_minim_legal'])->toBe(round($asteptat, 2))
        ->and($c['cost_complet'])->toBeGreaterThan($c['cost_minim_legal'])
        ->and($c['pret_recomandat'])->toBeGreaterThan($c['cost_complet'])
        ->and($c['plafon_orar'])->toBe(29.93);
});

it('rândurile notei de fundamentare se adună la prețul ofertat', function () {
    $calc = app(CalculatorPret::class);
    $c = $calc->calculeaza([], 40.0, 38.5);
    $randuri = $calc->randuriNota($c, 38.5);
    $suma = array_sum(array_column(array_slice($randuri, 0, -1), 'valoare'));
    expect(abs($suma - 38.5))->toBeLessThan(0.05)
        ->and(end($randuri)['valoare'])->toBe(38.5);
});
