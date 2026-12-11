<?php

namespace App\Services\Ofertare;

/**
 * Structura costului pe oră pentru pază umană. Calcul determinist, fără AI.
 *
 * Cost minim legal  = salariu minim pe oră + spor de noapte (obligatoriu, Codul muncii art. 126) + CAM.
 *                     Un preț sub acest nivel e blocant (preț neobișnuit de scăzut).
 * Cost complet      = cost minim legal + spor sărbători (dacă nu se compensează cu timp liber)
 *                     + concediu/înlocuiri + echipament + dispecerat + management.
 * Preț recomandat   = cost complet + profit.
 */
class CalculatorPret
{
    public function parametriImpliciti(): array
    {
        return array_merge(
            ['salariu_minim' => config('ofertare.legal.salariu_minim'), 'cam_pct' => config('ofertare.legal.cam_pct')],
            config('ofertare.cost_paza'),
        );
    }

    /**
     * @param  array  $p  parametri (se completează cu cei impliciți)
     * @param  float|null  $plafonOrar  valoarea estimată ÷ ore, dacă se cunoaște
     * @param  float|null  $pretUnitar  prețul ales de om, dacă există
     */
    public function calculeaza(array $p, ?float $plafonOrar = null, ?float $pretUnitar = null): array
    {
        $p = array_merge($this->parametriImpliciti(), array_filter($p, fn ($v) => $v !== null && $v !== ''));
        $f = fn ($k) => (float) $p[$k];

        $salariuOra = $f('salariu_minim') / max(1, $f('ore_lunare_norma'));
        $sporNoapte = $salariuOra * $f('pondere_noapte_pct') / 100 * $f('spor_noapte_pct') / 100;
        $sporSarbatori = $salariuOra * $f('zile_sarbatori_an') / 365 * $f('spor_sarbatori_pct') / 100;
        $brut = $salariuOra + $sporNoapte;
        $cam = $brut * $f('cam_pct') / 100;
        $minimLegal = $brut + $cam;

        $sporSarbatori *= 1 + $f('cam_pct') / 100;
        $concediu = $minimLegal * $f('cota_concediu_inlocuiri_pct') / 100;
        $direct = $minimLegal + $sporSarbatori + $concediu + $f('echipament_ora') + $f('dispecerat_ora');
        $management = $direct * $f('management_pct') / 100;
        $complet = $direct + $management;
        $profit = $complet * $f('profit_pct') / 100;
        $recomandat = $complet + $profit;

        $r2 = fn ($x) => round($x, 2);

        $elemente = [
            ['cheie' => 'salariu', 'element' => sprintf('Salariu brut agent (salariu minim %s lei/lună ÷ %s ore)', number_format($f('salariu_minim'), 0, ',', '.'), $p['ore_lunare_norma']), 'valoare' => $r2($salariuOra)],
            ['cheie' => 'noapte', 'element' => sprintf('Spor de noapte (%s%% pentru %s%% din ore)', $p['spor_noapte_pct'], round($f('pondere_noapte_pct'))), 'valoare' => $r2($sporNoapte)],
            ['cheie' => 'cam', 'element' => sprintf('Contribuția asiguratorie pentru muncă (CAM %s%%)', str_replace('.', ',', (string) $p['cam_pct'])), 'valoare' => $r2($cam)],
            ['cheie' => 'sarbatori', 'element' => sprintf('Spor pentru munca în sărbători legale (%s zile/an, %s%%, cu CAM)', $p['zile_sarbatori_an'], $p['spor_sarbatori_pct']), 'valoare' => $r2($sporSarbatori)],
            ['cheie' => 'concediu', 'element' => 'Cota de concediu de odihnă și înlocuiri (acoperire 24/7 în ture)', 'valoare' => $r2($concediu)],
            ['cheie' => 'echipament', 'element' => 'Echipament, uniformă, dotare', 'valoare' => $r2($f('echipament_ora'))],
            ['cheie' => 'dispecerat', 'element' => 'Dispecerat de monitorizare și echipaj mobil de intervenție', 'valoare' => $r2($f('dispecerat_ora'))],
            ['cheie' => 'management', 'element' => 'Cheltuieli de management, administrative și indirecte', 'valoare' => $r2($management)],
        ];

        $rezultat = [
            'parametri' => $p,
            'elemente' => $elemente,
            'cost_minim_legal' => $r2($minimLegal),
            'cost_complet' => $r2($complet),
            'profit_recomandat' => $r2($profit),
            'pret_recomandat' => $r2($recomandat),
            'plafon_orar' => $plafonOrar !== null ? $r2($plafonOrar) : null,
        ];

        if ($pretUnitar !== null) {
            $rezultat['pret_unitar'] = $r2($pretUnitar);
            $rezultat['profit_efectiv'] = $r2($pretUnitar - $complet);
            $rezultat['marja_fata_de_plafon'] = $plafonOrar !== null ? $r2($plafonOrar - $pretUnitar) : null;
        }

        return $rezultat;
    }

    /** Rândurile tabelului din nota de fundamentare, pentru un preț unitar ales. */
    public function randuriNota(array $calcul, float $pretUnitar): array
    {
        $randuri = array_map(fn ($e) => ['element' => $e['element'], 'valoare' => $e['valoare']], $calcul['elemente']);
        $randuri[] = ['element' => 'Profit', 'valoare' => round($pretUnitar - $calcul['cost_complet'], 2)];
        $randuri[] = ['element' => 'PREȚ UNITAR OFERTAT (total, lei/oră fără TVA)', 'valoare' => round($pretUnitar, 2)];

        return $randuri;
    }
}
