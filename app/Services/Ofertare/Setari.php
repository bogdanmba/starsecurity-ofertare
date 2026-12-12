<?php

namespace App\Services\Ofertare;

use App\Models\Setare;
use Illuminate\Support\Facades\Schema;

/**
 * Setările pe care firma le schimbă din interfață. Valorile salvate în tabelul `setari`
 * suprascriu config/ofertare.php la pornirea aplicației, așa că restul codului citește
 * în continuare config('ofertare...').
 */
class Setari
{
    /** cheie (calea din config/ofertare.php) => [grup, etichetă, unitate, tip] */
    public const DEFINITII = [
        'legal.salariu_minim' => ['Parametri legali', 'Salariul minim brut pe țară', 'lei/lună', 'numar'],
        'legal.salariu_minim_act' => ['Parametri legali', 'Actul normativ al salariului minim', '', 'text'],
        'legal.cam_pct' => ['Parametri legali', 'Contribuția asiguratorie pentru muncă (CAM)', '%', 'numar'],
        'legal.tva_pct' => ['Parametri legali', 'Cota TVA', '%', 'numar'],
        'legal.numerar_garantie_max' => ['Parametri legali', 'Garanție de participare plătibilă în numerar sub', 'lei', 'numar'],

        'cost_paza.ore_lunare_norma' => ['Costuri implicite (pază, pe oră)', 'Ore lucrate pe lună la normă întreagă', 'ore', 'numar'],
        'cost_paza.pondere_noapte_pct' => ['Costuri implicite (pază, pe oră)', 'Ore de noapte din total', '%', 'numar'],
        'cost_paza.spor_noapte_pct' => ['Costuri implicite (pază, pe oră)', 'Spor de noapte', '%', 'numar'],
        'cost_paza.zile_sarbatori_an' => ['Costuri implicite (pază, pe oră)', 'Sărbători legale lucrate pe an', 'zile', 'numar'],
        'cost_paza.spor_sarbatori_pct' => ['Costuri implicite (pază, pe oră)', 'Spor pentru sărbători', '%', 'numar'],
        'cost_paza.cota_concediu_inlocuiri_pct' => ['Costuri implicite (pază, pe oră)', 'Concediu și înlocuiri', '% din costul salarial', 'numar'],
        'cost_paza.echipament_ora' => ['Costuri implicite (pază, pe oră)', 'Echipament, uniformă, dotare', 'lei/oră', 'numar'],
        'cost_paza.dispecerat_ora' => ['Costuri implicite (pază, pe oră)', 'Dispecerat și echipaj de intervenție', 'lei/oră', 'numar'],
        'cost_paza.management_pct' => ['Costuri implicite (pază, pe oră)', 'Management și cheltuieli indirecte', '%', 'numar'],
        'cost_paza.profit_pct' => ['Costuri implicite (pază, pe oră)', 'Profit dorit (pentru prețul recomandat)', '%', 'numar'],

        'praguri.termen_ore' => ['Pragurile verificărilor', 'Avertisment când până la depunere sunt mai puțin de', 'ore', 'numar'],
        'praguri.onrc_zile' => ['Pragurile verificărilor', 'Certificatul ONRC e prea vechi după', 'zile', 'numar'],
        'praguri.garantie_max_pct' => ['Pragurile verificărilor', 'Garanția de participare e suspect de mare peste', '% din valoarea estimată', 'numar'],
        'praguri.copiere_cuvinte' => ['Pragurile verificărilor', 'Pasaj copiat din caiet de la', 'cuvinte la rând', 'numar'],
        'praguri.expira_curand_zile' => ['Pragurile verificărilor', 'Document al firmei „expiră curând” sub', 'zile', 'numar'],

        'campuri_critice' => ['Fișa procedurii', 'Câmpuri critice (trebuie confirmate de om)', '', 'lista'],

        'radar.domenii' => ['Radar licitații', 'Domenii urmărite pe licitatiipublice.ro, câte unul pe rând: id-ul și denumirea (ex. „33 Pază și protecție”)', '', 'lista_text'],
        'radar.cuvinte_excluse' => ['Radar licitații', 'Ignoră automat titlurile care conțin unul din cuvintele (câte unul pe rând)', '', 'lista_text'],
        'radar.email_alerta' => ['Radar licitații', 'Trimite alerta și pe email la (adrese separate prin virgulă)', '', 'text'],
    ];

    /** Aplică setările salvate peste config. Apelat la pornire; tolerant dacă tabelul nu există încă. */
    public static function aplica(): void
    {
        try {
            if (! Schema::hasTable('setari')) {
                return;
            }
            foreach (Setare::query()->get() as $s) {
                if (array_key_exists($s->cheie, self::DEFINITII)) {
                    config(["ofertare.{$s->cheie}" => $s->valoare]);
                }
            }
        } catch (\Throwable) {
            // baza de date indisponibilă (ex. la instalare): rămân valorile din config
        }
    }

    public static function valoare(string $cheie): mixed
    {
        return config("ofertare.$cheie");
    }

    /** Salvează doar valorile care diferă de cele din fișierul config (restul rămân implicite). */
    public static function salveaza(array $valori): void
    {
        $implicite = require config_path('ofertare.php');
        foreach (self::DEFINITII as $cheie => [, , , $tip]) {
            if (! array_key_exists($cheie, $valori)) {
                continue;
            }
            $v = $valori[$cheie];
            $v = match ($tip) {
                'numar' => $v === null || $v === '' ? null : (float) $v,
                'lista', 'lista_text' => array_values(array_filter((array) $v)),
                default => $v === null ? null : (string) $v,
            };
            if ($v === null || $v === data_get($implicite, $cheie)) {
                Setare::query()->whereKey($cheie)->delete();
            } else {
                Setare::query()->updateOrCreate(['cheie' => $cheie], ['valoare' => $v]);
            }
            config(["ofertare.$cheie" => $v ?? data_get($implicite, $cheie)]);
        }
    }
}
