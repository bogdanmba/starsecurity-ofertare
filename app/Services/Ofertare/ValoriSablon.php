<?php

namespace App\Services\Ofertare;

use App\Models\CompanyProfile;
use App\Models\ExperienceContract;
use App\Models\TemplateSet;
use App\Models\Tender;

/**
 * Construiește, determinist, toate valorile pentru șabloane dintr-o licitație:
 * câmpuri simple, rânduri de tabel (cloneRow) și blocuri repetabile (cloneBlock).
 */
class ValoriSablon
{
    public function __construct(private CalculatorPret $calculator) {}

    /** Numerele de lucru ale ofertei (folosite și de verificări). */
    public function cifre(Tender $t): array
    {
        $valoare = Format::parse($t->field('valoare_estimata'));
        $ore = Format::parse($t->field('ore_total'));
        $plafon = ($valoare && $ore) ? floor($valoare / $ore * 100) / 100 : null;
        $pret = $t->pret_unitar !== null ? (float) $t->pret_unitar : null;
        $total = ($pret !== null && $ore) ? round($pret * $ore, 2) : null;
        $tvaPct = (float) config('ofertare.legal.tva_pct');

        return [
            'valoare_estimata' => $valoare,
            'ore_total' => $ore,
            'plafon_orar' => $plafon,
            'pret_unitar' => $pret,
            'valoare_totala' => $total,
            'tva_pct' => $tvaPct,
            'valoare_tva' => $total !== null ? round($total * $tvaPct / 100, 2) : null,
            'calcul' => $this->calculator->calculeaza($t->pret['parametri'] ?? [], $plafon, $pret),
        ];
    }

    /**
     * @return array{simple: array<string,string>, randuri: array<string, list<array>>, blocuri: array<string, list<array>>}
     */
    public function construieste(Tender $t, CompanyProfile $firma, array $verificari = [], ?string $aprobatDe = null): array
    {
        $c = $this->cifre($t);
        $s = [];

        foreach (Campuri::toate() as $k => $def) {
            $v = $t->field($k, $def['implicit'] ?? '');
            // câmpurile proprii de tip sumă/număr apar în document în format românesc
            if ($def['propriu'] && in_array($def['tip'], ['suma', 'numar'], true) && ($n = Format::parse($v)) !== null) {
                $v = Format::numar($n, $def['tip'] === 'suma' ? 2 : null);
            }
            $s[$k] = (string) $v;
        }
        foreach ($firma->templateValues() as $k => $v) {
            $s[$k] = (string) $v;
        }

        $s['valoare_estimata'] = Format::numar($c['valoare_estimata']);
        $s['ore_total'] = Format::numar($c['ore_total']);
        $s['plafon_orar'] = Format::numar($c['plafon_orar'], 2);
        $s['pret_unitar'] = Format::numar($c['pret_unitar'], 2);
        $s['valoare_totala'] = Format::numar($c['valoare_totala'], 2);
        $s['valoare_totala_litere'] = $c['valoare_totala'] !== null ? SumaInLitere::lei($c['valoare_totala']) : '';
        $s['valoare_tva'] = Format::numar($c['valoare_tva'], 2);
        $s['tva_cota'] = Format::numar($c['tva_pct']);
        $s['garantie_participare'] = Format::numar(Format::parse($t->field('garantie_participare')), 2);
        $s['salariu_minim'] = Format::numar(config('ofertare.legal.salariu_minim'));
        $s['salariu_minim_act'] = (string) config('ofertare.legal.salariu_minim_act');
        $s['lege_principala'] = $s['lege_principala'] ?: 'Legea nr. 98/2016';
        $s['um'] = $s['um'] ?: 'Oră/agent';
        $s['serviciu_denumire'] = $s['serviciu_denumire'] ?: 'Pază';
        $s['interventie_minute'] = $s['interventie_minute'] ?: '—';
        $s['data_oferta'] = now('Europe/Bucharest')->format('d.m.Y');
        $s['informatii_confidentiale'] = $t->continut['informatii_confidentiale'] ?? 'Nu este cazul.';
        $s['aprobat_de'] = $aprobatDe ?? 'CIORNĂ – neaprobat încă';
        $s['aprobat_la'] = now('Europe/Bucharest')->format('d.m.Y H:i');
        $s['garantie_instructiuni'] = $this->instructiuniGarantie($t);
        $s['garantie_cont'] = ($s['garantie_cont'] ?? '') ?: 'contul indicat în fișa de date';
        $s['garantie_valabilitate_zile'] = ($s['garantie_valabilitate_zile'] ?? '') ?: ($s['valabilitate_oferta_zile'] ?? '');
        $s['garantie_valabila_pana_la'] = $this->garantieValabilaPanaLa($t);

        $continut = $t->continut ?? [];
        $s['amplasament'] = $continut['amplasament'] ?? '';
        $s['normare_text'] = $continut['normare_text'] ?? '';

        $randuri = [
            'rand_post_nume' => $this->posturi($continut),
            'rand_dim_procent' => $this->grila($continut),
            'rand_exp_nr' => $this->experienta(),
            'rand_f2_nr' => $this->formular2($continut),
            'rand_cost_element' => $this->cost($c),
            'rand_opis_nr' => $this->opis($t),
        ];

        $blocuri = [
            'bloc_vulnerabilitati' => array_map(fn ($v) => ['vulnerabilitate' => $v], $continut['vulnerabilitati'] ?? []),
            'bloc_obiective' => array_map(fn ($v) => ['obiectiv' => $v], $continut['obiective'] ?? []),
            'bloc_consemne' => array_map(fn ($v) => ['consemn' => $v], $continut['consemne'] ?? []),
            'bloc_verificari' => $verificari
                ? array_map(fn ($v) => ['verificare' => self::eticheta($v['nivel']).': '.$v['titlu'].' – '.$v['detaliu']], $verificari)
                : [['verificare' => 'Verificările rulează la generare.']],
        ];

        return ['simple' => $s, 'randuri' => $randuri, 'blocuri' => $blocuri];
    }

    public static function eticheta(string $nivel): string
    {
        return ['blocant' => 'BLOCANT', 'avertisment' => 'Avertisment', 'ok' => 'OK'][$nivel] ?? $nivel;
    }

    private function posturi(array $continut): array
    {
        return array_map(fn ($p) => [
            'rand_post_nume' => $p['nume'] ?? '',
            'rand_post_tip' => $p['tip'] ?? '',
            'rand_post_program' => $p['program'] ?? '',
            'rand_post_rol' => $p['rol'] ?? '',
        ], $continut['posturi'] ?? []);
    }

    private function grila(array $continut): array
    {
        $g = $continut['grila_diminuare'] ?? [];
        if (! $g) {
            return [['rand_dim_procent' => '—', 'rand_dim_situatie' => 'Conform modelului de contract și caietului de sarcini.']];
        }

        return array_map(fn ($r) => ['rand_dim_procent' => $r['procent'], 'rand_dim_situatie' => $r['situatie']], $g);
    }

    private function experienta(): array
    {
        $rows = ExperienceContract::query()->orderByDesc('id')->get();
        if ($rows->isEmpty()) {
            // Rămâne marcat, iar verificarea „câmpuri necompletate” îl prinde.
            return [['rand_exp_nr' => '1', 'rand_exp_obiect' => '[de completat: experiență similară]', 'rand_exp_contract' => '[de completat: experiență similară]',
                'rand_exp_valoare' => '[de completat: experiență similară]', 'rand_exp_perioada' => '[de completat: experiență similară]', 'rand_exp_calitate' => '[de completat: experiență similară]']];
        }

        return $rows->values()->map(fn ($e, $i) => [
            'rand_exp_nr' => (string) ($i + 1),
            'rand_exp_obiect' => $e->obiect.' / '.$e->beneficiar,
            'rand_exp_contract' => (string) $e->contract_nr,
            'rand_exp_valoare' => Format::numar($e->valoare, 2),
            'rand_exp_perioada' => (string) $e->perioada,
            'rand_exp_calitate' => (string) $e->calitate,
        ])->all();
    }

    private function formular2(array $continut): array
    {
        $cerinte = $continut['cerinte'] ?? [];
        $capitole = $continut['f2_capitole'] ?? [];

        return array_map(fn ($c, $i) => [
            'rand_f2_nr' => (string) ($i + 1),
            'rand_f2_cerinta' => $c['cerinta'],
            'rand_f2_referinta' => $c['referinta'],
            'rand_f2_capitol' => ($capitole[$i] ?? '') ?: '[de completat: capitol F2]',
        ], $cerinte, array_keys($cerinte));
    }

    private function cost(array $c): array
    {
        if ($c['pret_unitar'] === null) {
            return [['rand_cost_element' => 'Preț unitar ofertat', 'rand_cost_valoare' => '[de completat: preț]']];
        }

        return array_map(fn ($r) => [
            'rand_cost_element' => $r['element'],
            'rand_cost_valoare' => Format::numar($r['valoare'], 2),
        ], $this->calculator->randuriNota($c['calcul'], $c['pret_unitar']));
    }

    private function opis(Tender $t): array
    {
        $rows = [];
        foreach ($t->templateSet?->files ?? [] as $f) {
            if (! $f->seAplica($t)) {
                continue;
            }
            $rows[] = [$f->document, $f->sectiune_seap ?: '— (document intern)', $f->se_depune ? 'P' : 'P (intern)'];
        }
        // Documentele aduse de firmă, configurabile pe tipul de ofertă (Configurare → Tipuri de ofertă).
        foreach ($t->templateSet?->documenteFirma() ?? TemplateSet::DOCUMENTE_FIRMA_IMPLICITE as $d) {
            $rows[] = [$d['document'], $d['sectiune'] ?? '', 'F'];
        }

        return array_map(fn ($r, $i) => [
            'rand_opis_nr' => (string) ($i + 1),
            'rand_opis_document' => $r[0],
            'rand_opis_sectiune' => $r[1],
            'rand_opis_sursa' => $r[2],
        ], $rows, array_keys($rows));
    }

    /** Termenul de depunere + valabilitatea garanției (sau a ofertei), ca dată; gol dacă lipsește ceva. */
    private function garantieValabilaPanaLa(Tender $t): string
    {
        $termen = Format::data((string) $t->field('termen_depunere'));
        $zile = (int) ($t->field('garantie_valabilitate_zile') ?: $t->field('valabilitate_oferta_zile'));

        return $termen && $zile ? $termen->copy()->addDays($zile)->format('d.m.Y') : '';
    }

    private function instructiuniGarantie(Tender $t): string
    {
        $val = Format::parse($t->field('garantie_participare'));
        if (! $val) {
            return 'Documentația nu cere garanție de participare (de confirmat în fișa de date).';
        }
        $zile = $t->field('garantie_valabilitate_zile') ?: $t->field('valabilitate_oferta_zile') ?: '—';
        $txt = sprintf(
            'Se constituie o garanție de participare de %s lei, valabilă cel puțin %s zile de la termenul de depunere, '.
            'prin instrument de garantare emis de o bancă sau de o societate de asigurări (Formular 1) ori prin virament (OP) '.
            'în contul indicat în fișa de date. Dovada se încarcă în S.E.A.P. până la termenul de depunere.',
            Format::numar($val, 2), $zile
        );
        if ($val < config('ofertare.legal.numerar_garantie_max')) {
            $txt .= ' Fiind sub 5.000 lei, garanția se poate depune și în numerar la casieria autorității.';
        }

        return $txt;
    }
}
