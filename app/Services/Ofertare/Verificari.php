<?php

namespace App\Services\Ofertare;

use App\Models\CompanyDocument;
use App\Models\RegulaVerificare;
use App\Models\Tender;

/**
 * Verificările automate dinaintea aprobării. Fiecare rezultat:
 * ['cod', 'nivel' => blocant|avertisment|ok, 'titlu', 'detaliu'].
 * Pachetul nu se poate valida cât timp există un rezultat blocant.
 */
class Verificari
{
    public function __construct(private ValoriSablon $valori) {}

    /** Verificări pe date, înainte de generarea documentelor. */
    public function peDate(Tender $t): array
    {
        $r = [];
        $c = $this->valori->cifre($t);
        $calc = $c['calcul'];

        // Câmpuri critice
        $goale = array_filter(config('ofertare.campuri_critice'), fn ($k) => in_array($k, ['garantie_participare'], true) ? false : $t->field($k) === null);
        $r[] = $goale
            ? $this->rez('campuri_goale', 'blocant', 'Câmpuri critice necompletate', implode(', ', $goale))
            : $this->rez('campuri_goale', 'ok', 'Câmpuri critice completate', '');
        $neconf = $t->unconfirmedCritical();
        $r[] = $neconf
            ? $this->rez('neconfirmate', 'blocant', 'Valori critice neconfirmate de om', implode(', ', $neconf))
            : $this->rez('neconfirmate', 'ok', 'Valorile critice au fost confirmate', '');

        // Textele propunerii tehnice (goale după extragerea prin reguli sau dacă AI-ul nu le-a găsit)
        $ct = $t->continut ?? [];
        $sectiuni = [
            'amplasament' => 'Amplasamentul obiectivului (2.1)', 'vulnerabilitati' => 'Punctele vulnerabile (2.2)',
            'obiective' => 'Obiectivele serviciului (3)', 'posturi' => 'Posturile de pază (tabelul 4.1)',
            'consemne' => 'Consemnele posturilor (4.2)', 'normare_text' => 'Programul și normarea (4.1)',
            'cerinte' => 'Formularul 2 – cerințele caietului de sarcini',
        ];
        $goaleT = array_values(array_filter($sectiuni, fn ($_, $k) => empty($ct[$k]), ARRAY_FILTER_USE_BOTH));
        $r[] = $goaleT
            ? $this->rez('texte', 'blocant', 'Secțiuni ale propunerii tehnice necompletate', implode(', ', $goaleT))
            : $this->rez('texte', 'ok', 'Secțiunile propunerii tehnice sunt completate', '');

        // Preț
        if ($c['pret_unitar'] === null) {
            $r[] = $this->rez('pret_lipsa', 'blocant', 'Prețul unitar nu a fost ales', 'Prețul final îl alege omul, în calculatorul de preț.');
        } else {
            $p = $c['pret_unitar'];
            if ($c['plafon_orar'] !== null) {
                $r[] = $p > $c['plafon_orar']
                    ? $this->rez('peste_plafon', 'blocant', 'Preț peste plafon', sprintf('%s lei/oră > %s lei/oră', Format::numar($p, 2), Format::numar($c['plafon_orar'], 2)))
                    : $this->rez('peste_plafon', 'ok', 'Prețul se încadrează în plafon', sprintf('%s ≤ %s lei/oră', Format::numar($p, 2), Format::numar($c['plafon_orar'], 2)));
            }
            $r[] = $p < $calc['cost_minim_legal']
                ? $this->rez('sub_minim', 'blocant', 'Preț sub costul salarial minim legal', sprintf('%s < %s lei/oră (salariu minim + spor de noapte + CAM)', Format::numar($p, 2), Format::numar($calc['cost_minim_legal'], 2)))
                : $this->rez('sub_minim', 'ok', 'Prețul acoperă costul salarial minim legal', sprintf('minim %s lei/oră', Format::numar($calc['cost_minim_legal'], 2)));
            if ($p < $calc['cost_complet']) {
                // Nota de fundamentare s-ar depune cu profit negativ: nu se poate trimite așa.
                $r[] = $this->rez('sub_complet', 'blocant', 'Preț sub costul complet calculat (profit negativ în nota de fundamentare)', sprintf('%s < %s lei/oră. Ajustează în calculator costurile reale ale firmei sau prețul', Format::numar($p, 2), Format::numar($calc['cost_complet'], 2)));
            }
            // Total și litere (recalculate independent)
            $total = round($p * $c['ore_total'], 2);
            $ok = abs($total - (float) $c['valoare_totala']) < 0.01
                && SumaInLitere::lei($total) === SumaInLitere::lei($c['valoare_totala']);
            $r[] = $ok
                ? $this->rez('total', 'ok', 'Total corect', sprintf('%s × %s ore = %s lei', Format::numar($p, 2), Format::numar($c['ore_total']), Format::numar($total, 2)))
                : $this->rez('total', 'blocant', 'Total greșit', 'Preț unitar × ore ≠ valoarea totală');
            if ($c['valoare_estimata'] && $total > $c['valoare_estimata']) {
                $r[] = $this->rez('total_peste', 'blocant', 'Valoarea totală depășește valoarea estimată', Format::numar($total, 2).' > '.Format::numar($c['valoare_estimata'], 2).' lei');
            }
        }

        // Termene
        $termen = Format::data($t->field('termen_depunere'));
        if ($termen) {
            $ore = now('Europe/Bucharest')->diffInHours($termen, false);
            if ($ore < 0) {
                $r[] = $this->rez('termen', 'blocant', 'Termenul de depunere a trecut', $termen->format('d.m.Y H:i'));
            } elseif ($ore < ($prag = (int) config('ofertare.praguri.termen_ore', 48))) {
                $r[] = $this->rez('termen', 'avertisment', "Mai puțin de $prag de ore până la depunere", $termen->format('d.m.Y H:i'));
            }
        } elseif ($t->field('termen_depunere')) {
            $r[] = $this->rez('termen', 'avertisment', 'Termenul de depunere nu a putut fi citit ca dată', (string) $t->field('termen_depunere'));
        }

        // Garanție
        $gar = Format::parse($t->field('garantie_participare'));
        $estim = $c['valoare_estimata'];
        if ($gar) {
            $detaliu = sprintf('%s lei', Format::numar($gar, 2));
            $pragGar = (float) config('ofertare.praguri.garantie_max_pct', 2);
            if ($estim && $gar > $estim * $pragGar / 100) {
                $detaliu .= " (peste {$pragGar}% din valoarea estimată – verifică fișa de date)";
            }
            $gz = (int) $t->field('garantie_valabilitate_zile');
            $vz = (int) $t->field('valabilitate_oferta_zile');
            if ($gz && $vz && $gz < $vz) {
                $detaliu .= "; valabilitatea garanției ($gz zile) e mai mică decât a ofertei ($vz zile)";
            }
            $r[] = $this->rez('garantie', 'avertisment', 'Garanție de participare de constituit', $detaliu);
        }

        // Verificările proprii ale firmei (din Configurare → Verificări)
        $r = array_merge($r, $this->reguliProprii($t, $c));

        // Documentele firmei
        $necesare = ['onrc', 'igpr', 'rof_dispecerat'];
        $docs = CompanyDocument::query()->get()->groupBy('tip');
        $valabilPana = $termen?->copy()->addDays((int) ($t->field('valabilitate_oferta_zile') ?: 0));
        foreach ($necesare as $tip) {
            $d = $docs->get($tip)?->sortByDesc('expira_la')->first();
            $nume = CompanyDocument::TIPURI[$tip];
            if (! $d) {
                $r[] = $this->rez("doc_$tip", 'avertisment', "Lipsește din profil: $nume", 'Încarcă documentul în Profilul firmei.');

                continue;
            }
            if ($d->expira_la && $termen && $d->expira_la->lt($termen->copy()->startOfDay())) {
                $r[] = $this->rez("doc_$tip", 'blocant', "Document expirat la termenul de depunere: $nume", 'expiră la '.$d->expira_la->format('d.m.Y'));
            } elseif ($d->expira_la && $valabilPana && $d->expira_la->lt($valabilPana)) {
                $r[] = $this->rez("doc_$tip", 'avertisment', "Expiră în perioada de valabilitate a ofertei: $nume", 'expiră la '.$d->expira_la->format('d.m.Y'));
            }
            $zileOnrc = (int) config('ofertare.praguri.onrc_zile', 30);
            if ($tip === 'onrc' && $d->emis_la && $termen && $d->emis_la->lt($termen->copy()->subDays($zileOnrc))) {
                $r[] = $this->rez('doc_onrc_vechime', 'avertisment', "Certificatul O.N.R.C. e mai vechi de $zileOnrc de zile", 'emis la '.$d->emis_la->format('d.m.Y').'; verifică cerința din fișa de date');
            }
        }

        return $r;
    }

    /**
     * Verificări pe documentele generate.
     *
     * @param  array<string,string>  $texte  nume fișier => text
     * @param  string  $textCaiet  textul documentației (pentru anti-copiere)
     */
    public function peDocumente(Tender $t, array $texte, string $textCaiet): array
    {
        $r = [];

        // câmp lipsă => în câte documente apare
        $lipsa = [];
        foreach ($texte as $txt) {
            if (preg_match_all('/\[de completat:?\s*([^\]]*)\]|(\$\{[^}]+\})|(\[_{3,}\])|(\[ZZ\.LL)/u', $txt, $m, PREG_SET_ORDER)) {
                foreach (array_unique(array_map(fn ($x) => preg_replace('/#\d+$/', '', trim($x[1] ?? '') ?: $x[0]), $m)) as $camp) {
                    $lipsa[$camp] = ($lipsa[$camp] ?? 0) + 1;
                }
            }
        }
        $r[] = $lipsa
            ? $this->rez('necompletate', 'blocant', 'Câmpuri necompletate în documente', collect($lipsa)
                ->map(fn ($n, $c) => $c.($n > 1 ? " ($n documente)" : ''))->implode(', ').$this->undeSeCompleteaza(array_keys($lipsa)))
            : $this->rez('necompletate', 'ok', 'Toate câmpurile documentelor sunt completate', '');

        // Consecvență: numărul procedurii și denumirea firmei în fiecare document care le folosește
        $proc = (string) $t->field('procedura_nr');
        $lipsa = [];
        foreach ($texte as $nume => $txt) {
            if ($proc !== '' && ! str_contains($this->norm($txt), $this->norm($proc))) {
                $lipsa[] = $nume;
            }
        }
        $r[] = $lipsa
            ? $this->rez('consecventa', 'blocant', 'Date inconsecvente între documente', 'Numărul procedurii lipsește din: '.implode(', ', $lipsa))
            : $this->rez('consecventa', 'ok', 'Datele procedurii sunt identice în documente', '');

        // Spații rămase necompletate în textele inserate din bibliotecă: [adresa], {camp}
        $ct = $t->continut ?? [];
        $redactate = collect(['amplasament', 'normare_text'])->map(fn ($k) => $ct[$k] ?? '')
            ->merge($ct['vulnerabilitati'] ?? [])->merge($ct['obiective'] ?? [])->merge($ct['consemne'] ?? [])->implode("\n");
        if (preg_match_all('/\[(?!de completat)[^\]\n]{1,60}\]|\{[a-z][a-z0-9_]*\}/u', $redactate, $m)) {
            $r[] = $this->rez('spatii_text', 'blocant', 'Spații necompletate în textele propunerii tehnice', implode(', ', array_slice(array_unique($m[0]), 0, 8)));
        }

        // Cerințe din caiet fără răspuns în propunerea tehnică
        $tehnic = $this->norm(collect($texte)->first(fn ($_, $k) => str_starts_with($k, '01_')) ?? '');
        $faraRaspuns = [];
        foreach ($t->continut['cerinte'] ?? [] as $c) {
            $cheie = $this->norm($c['cheie'] ?? '');
            if ($cheie !== '' && ! str_contains($tehnic, $cheie)) {
                $faraRaspuns[] = '„'.$c['cerinta'].'” (cheie: '.$c['cheie'].')';
            }
        }
        if ($faraRaspuns) {
            $r[] = $this->rez('cerinte', 'avertisment', 'Cerințe din caietul de sarcini fără răspuns vizibil', implode('; ', $faraRaspuns));
        }

        // Anti-copiere: secvențe de 15 cuvinte din textele redactate (nu din textul fix al șablonului,
        // care citează legi) identice cu documentația
        $redactat = collect(['amplasament', 'normare_text'])->map(fn ($k) => $t->continut[$k] ?? '')
            ->merge($t->continut['vulnerabilitati'] ?? [])->merge($t->continut['obiective'] ?? [])->merge($t->continut['consemne'] ?? [])
            ->implode(' ');
        $n = max(5, (int) config('ofertare.praguri.copiere_cuvinte', 15));
        $copii = $this->secventeComune($this->norm($redactat), $this->norm($textCaiet), $n);
        if ($copii) {
            $r[] = $this->rez('copiere', 'avertisment', 'Pasaje identice cu caietul de sarcini', count($copii)." secvențe de $n+ cuvinte, ex.: „".mb_substr($copii[0], 0, 120).'…”');
        }

        return $r;
    }

    /** Câmpurile calculate pe care le pot folosi regulile proprii, pe lângă cele din fișă. */
    public const CAMPURI_CALCULATE = [
        'pret_unitar' => 'Prețul unitar ofertat (lei/oră)',
        'plafon_orar' => 'Plafonul (valoare estimată ÷ ore)',
        'valoare_totala' => 'Valoarea totală a ofertei (lei)',
    ];

    private function reguliProprii(Tender $t, array $c): array
    {
        $r = [];
        $reguli = RegulaVerificare::query()->where('activ', true)
            ->where(fn ($q) => $q->whereNull('template_set_id')->orWhere('template_set_id', $t->template_set_id))->get();
        foreach ($reguli as $regula) {
            $valoare = array_key_exists($regula->camp, self::CAMPURI_CALCULATE) ? ($c[$regula->camp] ?? null) : $t->field($regula->camp);
            if ($this->incalca($regula->operator, $valoare, (string) $regula->valoare)) {
                $r[] = $this->rez('regula_'.$regula->id, $regula->nivel, $regula->mesaj,
                    $regula->camp.': '.(($valoare === null || $valoare === '') ? 'necompletat' : (is_float($valoare) ? Format::numar($valoare, 2) : (string) $valoare)));
            }
        }

        return $r;
    }

    /** true dacă valoarea ÎNCALCĂ regula („trebuie să fie …”), adică verificarea trebuie raportată. */
    public function incalca(string $operator, mixed $valoare, string $prag): bool
    {
        $gol = $valoare === null || $valoare === '';
        $n = $gol ? null : Format::parse($valoare);
        $p = Format::parse($prag);

        return match ($operator) {
            'lipsa' => $gol,                                       // „nu trebuie să lipsească”
            'completat' => ! $gol,                                 // „nu trebuie să fie completat”
            '>=' => ! $gol && $n !== null && $p !== null && $n < $p,
            '<=' => ! $gol && $n !== null && $p !== null && $n > $p,
            '>' => ! $gol && $n !== null && $p !== null && $n <= $p,
            '<' => ! $gol && $n !== null && $p !== null && $n >= $p,
            '=' => ! $gol && ($n !== null && $p !== null ? abs($n - $p) > 0.0001 : mb_strtolower(trim((string) $valoare)) !== mb_strtolower(trim($prag))),
            '!=' => ! $gol && ($n !== null && $p !== null ? abs($n - $p) < 0.0001 : mb_strtolower(trim((string) $valoare)) === mb_strtolower(trim($prag))),
            'contine' => $gol || ! str_contains(mb_strtolower((string) $valoare), mb_strtolower($prag)),
            'nu_contine' => ! $gol && str_contains(mb_strtolower((string) $valoare), mb_strtolower($prag)),
            'zile_pana_la' => ! $gol && ($d = Format::data((string) $valoare)) !== null && now('Europe/Bucharest')->diffInDays($d, false) < (int) $p,
            default => false,
        };
    }

    public static function areBlocante(array $verificari): bool
    {
        return collect($verificari)->contains(fn ($v) => $v['nivel'] === 'blocant');
    }

    private function rez(string $cod, string $nivel, string $titlu, string $detaliu): array
    {
        return compact('cod', 'nivel', 'titlu', 'detaliu');
    }

    private function norm(string $s): string
    {
        $s = mb_strtolower($s);
        $s = strtr($s, ['ş' => 'ș', 'ţ' => 'ț', '„' => '"', '”' => '"']);

        return trim(preg_replace('/\s+/u', ' ', $s));
    }

    /** @return list<string> */
    private function secventeComune(string $a, string $b, int $n): array
    {
        // cuvinte de cel puțin 2 litere (inițialele din „S.N.T.F.C.” nu contează ca text copiat)
        $cuvinte = fn ($s) => array_values(array_filter(
            preg_split('/\s+/u', preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $s), -1, PREG_SPLIT_NO_EMPTY),
            fn ($w) => mb_strlen($w) > 1
        ));
        $wa = $cuvinte($a);
        $wb = $cuvinte($b);
        if (count($wa) < $n || count($wb) < $n) {
            return [];
        }
        $set = [];
        for ($i = 0; $i + $n <= count($wb); $i++) {
            $set[implode(' ', array_slice($wb, $i, $n))] = true;
        }
        $gasite = [];
        $ultim = -$n;
        for ($i = 0; $i + $n <= count($wa); $i++) {
            $g = implode(' ', array_slice($wa, $i, $n));
            if (isset($set[$g]) && $i >= $ultim + $n) {
                $gasite[] = $g;
                $ultim = $i;
            }
        }

        return $gasite;
    }

    /** Unde se completează câmpurile lipsă: în fișa licitației sau în Profilul firmei. */
    private function undeSeCompleteaza(array $campuri): string
    {
        $fisa = array_intersect($campuri, array_keys(Campuri::descrieri()));
        $parti = [];
        if ($fisa) {
            $parti[] = 'în Fișa procedurii ('.implode(', ', $fisa).')';
        }
        if (count($fisa) < count($campuri)) {
            $parti[] = 'în Profilul firmei (datele firmei)';
        }

        return '. Se completează '.implode(' și ', $parti).'.';
    }
}
