<?php

namespace App\Services\Ofertare;

use App\Models\Tender;
use Illuminate\Support\Facades\Storage;

/**
 * Pasul 2 din flux: AI-ul citește documentația și completează fișa procedurii
 * (fiecare valoare cu documentul și pagina-sursă), apoi redactează conținutul
 * specific obiectivului pentru propunerea tehnică.
 * Datele personale ale firmei NU se trimit la AI; se completează local, în document.
 */
class ExtractorAI
{
    /** Câmpurile fișei procedurii, cu instrucțiunea pentru AI. */
    public const CAMPURI = [
        'autoritate' => 'Denumirea completă a autorității/entității contractante (cu subunitatea, dacă e cazul)',
        'autoritate_adresa' => 'Adresa autorității contractante',
        'autoritate_cif' => 'CIF/CUI-ul autorității contractante',
        'obiect' => 'Obiectul contractului, exact ca în anunț',
        'obiect_scurt' => 'Formă scurtă a obiectului, max. 60 de caractere (ex. „Servicii de Pază Depoul CF Pitești”)',
        'obiectiv_denumire' => 'Denumirea obiectivului păzit, fără „Servicii de pază la” (ex. „Depoul CF Pitești”)',
        'cpv' => 'Codul CPV principal, ex. 79713000-5',
        'cpv_denumire' => 'Denumirea codului CPV',
        'procedura_tip' => 'Tipul procedurii, ex. „Licitație deschisă, online” sau „Procedură simplificată”',
        'procedura_nr' => 'Numărul procedurii din SEAP (ex. RO11054545_2026_PAAPD1584008), cu numărul intern în paranteză dacă există',
        'anunt_nr' => 'Numărul și data anunțului de participare (ex. CN1094326/10.07.2026)',
        'caiet_nr' => 'Numărul și data caietului de sarcini',
        'legislatie' => 'Legile aplicabile procedurii, ex. „Legea nr. 99/2016, Legea nr. 101/2016, HG nr. 394/2016”',
        'lege_principala' => 'Legea principală a achizițiilor: „Legea nr. 98/2016” sau „Legea nr. 99/2016”',
        'criteriu' => 'Criteriul de atribuire, ex. „Prețul cel mai scăzut”',
        'valoare_estimata' => 'Valoarea estimată fără TVA, în lei, DOAR cifre cu punct zecimal (ex. 524374.00). Dacă clarificările o modifică, folosește valoarea din clarificări.',
        'ore_total' => 'Numărul total de ore de pază pe durata contractului, DOAR cifre (ex. 17520)',
        'nr_posturi' => 'Numărul de posturi de pază, DOAR cifre',
        'durata_luni' => 'Durata contractului în luni, DOAR cifre',
        'garantie_participare' => 'Valoarea garanției de participare în lei, DOAR cifre cu punct zecimal (gol dacă nu se cere)',
        'garantie_valabilitate_zile' => 'Valabilitatea minimă a garanției de participare, în zile, DOAR cifre',
        'garantie_cont' => 'Contul autorității pentru garanția de participare prin virament: IBAN și banca (ex. „RO33BTRLRONCRT0318099602, Banca Transilvania Craiova”); gol dacă nu e indicat',
        'garantie_buna_executie_pct' => 'Garanția de bună execuție, procent din valoarea contractului fără TVA, DOAR cifre',
        'valabilitate_oferta_zile' => 'Perioada de valabilitate a ofertei, în zile, DOAR cifre',
        'termen_clarificari' => 'Data-limită pentru solicitarea clarificărilor, format ZZ.LL.AAAA ora HH:MM dacă există',
        'termen_depunere' => 'Data și ora-limită de depunere a ofertelor, format ZZ.LL.AAAA HH:MM',
        'interventie_minute' => 'Timpul maxim de intervenție al echipajului mobil cerut, în minute, DOAR cifre (gol dacă nu se cere)',
        'interventie_zona' => 'Localitatea/zona pe raza căreia trebuie să existe echipaje de intervenție (ex. „municipiul Pitești”)',
        'politie_competenta' => 'Structura de poliție competentă pentru obiectiv (ex. „Poliția Transporturi Feroviare”, „IPJ Argeș”)',
        'um' => 'Unitatea de măsură a prețului din formularul financiar (ex. „Oră/agent”)',
        'serviciu_denumire' => 'Denumirea serviciului din anexa la formularul de ofertă (ex. „Pază”)',
    ];

    public function __construct(private ClaudeClient $claude) {}

    public function extrageFisa(Tender $tender): array
    {
        $valoare = [
            'type' => 'object',
            'properties' => [
                'value' => ['type' => ['string', 'null']],
                'doc' => ['type' => ['string', 'null'], 'description' => 'Numele documentului-sursă'],
                'page' => ['type' => ['integer', 'null'], 'description' => 'Pagina-sursă (marcajul [pagina N])'],
                'quote' => ['type' => ['string', 'null'], 'description' => 'Fragmentul exact din document, max. 200 de caractere'],
            ],
            'required' => ['value', 'doc', 'page', 'quote'],
        ];

        $schema = [
            'type' => 'object',
            'properties' => [
                'campuri' => [
                    'type' => 'object',
                    // câmpurile predefinite plus câmpurile proprii ale firmei
                    'properties' => array_map(fn ($d) => $valoare + ['description' => $d], Campuri::descrieri()),
                    'required' => array_keys(Campuri::descrieri()),
                ],
                'posturi' => [
                    'type' => 'array',
                    'description' => 'Posturile de pază din caietul de sarcini',
                    'items' => ['type' => 'object', 'properties' => [
                        'nume' => ['type' => 'string', 'description' => 'ex. „Postul 1”'],
                        'tip' => ['type' => 'string', 'description' => 'Fix/mobil și amplasarea'],
                        'program' => ['type' => 'string', 'description' => 'ex. „24/24 h, 365 zile”'],
                        'rol' => ['type' => 'string', 'description' => 'Rolul principal, o frază'],
                        'atributii' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Atribuțiile specifice postului din caiet'],
                    ], 'required' => ['nume', 'tip', 'program', 'rol', 'atributii']],
                ],
                'cerinte' => [
                    'type' => 'array',
                    'description' => 'Cerințele caietului de sarcini, pe capitole, pentru Formularul 2 (corespondența cerință–propunere)',
                    'items' => ['type' => 'object', 'properties' => [
                        'cerinta' => ['type' => 'string', 'description' => 'Titlul scurt al cerinței/capitolului'],
                        'referinta' => ['type' => 'string', 'description' => 'Capitolul sau articolul din caiet, ex. „Cap. IV”'],
                        'cheie' => ['type' => 'string', 'description' => 'Cuvânt-cheie verificabil în propunere (ex. „5 minute”, „alcooltest”)'],
                    ], 'required' => ['cerinta', 'referinta', 'cheie']],
                ],
                'grila_diminuare' => [
                    'type' => 'array',
                    'description' => 'Grila de penalități/diminuare a plății din caiet sau contract (gol dacă nu există)',
                    'items' => ['type' => 'object', 'properties' => [
                        'procent' => ['type' => 'string', 'description' => 'ex. „– 5%”'],
                        'situatie' => ['type' => 'string'],
                    ], 'required' => ['procent', 'situatie']],
                ],
                'cerinte_calificare' => [
                    'type' => 'array', 'items' => ['type' => 'string'],
                    'description' => 'Cerințele de calificare din fișa de date (licențe, experiență similară, cifră de afaceri etc.)',
                ],
                'observatii' => [
                    'type' => 'array', 'items' => ['type' => 'string'],
                    'description' => 'Neconcordanțe între documente, valori modificate prin clarificări, cerințe neobișnuite',
                ],
            ],
            'required' => ['campuri', 'posturi', 'cerinte', 'grila_diminuare', 'cerinte_calificare', 'observatii'],
        ];

        $system = <<<'TXT'
Ești specialist în achiziții publice din România și citești documentația unei licitații de servicii de pază.
Extragi datele EXACT cum apar în documente. Nu inventa: dacă o valoare nu apare, pune null la value.
Pentru fiecare valoare indică documentul și pagina (marcajele [pagina N]) și un fragment scurt citat exact.
Dacă clarificările sau o erată modifică o valoare, folosește valoarea nouă și menționează asta în observatii.
Numerele cerute „DOAR cifre” se scriu fără separator de mii, cu punct zecimal.
TXT;

        $r = $this->claude->structured(
            $system,
            [...$this->blocuriDocumente($tender), ['type' => 'text', 'text' => 'Completează fișa procedurii pentru documentația de mai sus.']],
            'fisa_procedurii',
            'Fișa procedurii extrasă din documentație, cu sursa fiecărei valori.',
            $schema,
            'fisa_'.$this->fixtureKey($tender),
        );
        $this->adunaConsum($tender);

        return $r;
    }

    public function redacteazaContinut(Tender $tender, array $extras): array
    {
        $schema = [
            'type' => 'object',
            'properties' => [
                'amplasament' => ['type' => 'string', 'description' => 'Paragraful 2.1: amplasament, suprafață, împrejmuire, vecinătăți, destinație, bunurile păzite. 120–220 de cuvinte, reformulat, nu copiat.'],
                'vulnerabilitati' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => '3–6 puncte vulnerabile, fiecare cu modul de tratare (o frază lungă: „Zona X – risc Y; se acoperă prin Z.”)'],
                'obiective' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Obiectivele serviciului de pază stabilite de autoritate, reformulate, 3–7 elemente, fără numerotare'],
                'consemne' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Câte un paragraf pentru fiecare post: „Postul nr. 1 – Control acces: agentul ... ” cu atribuțiile din caiet, reformulate'],
                'normare_text' => ['type' => 'string', 'description' => 'O frază: programul fiecărui post și calculul orelor (ex. „fiecare post funcționează 24 h/zi × 365 zile = 8.760 ore/an, total 17.520 ore pentru 2 posturi”)'],
                'f2_capitole' => [
                    'type' => 'array',
                    'description' => 'Pentru fiecare cerință primită, în aceeași ordine: capitolele din Propunerea Tehnică (structura dată) unde e tratată',
                    'items' => ['type' => 'string'],
                ],
            ],
            'required' => ['amplasament', 'vulnerabilitati', 'obiective', 'consemne', 'normare_text', 'f2_capitole'],
        ];

        $structura = <<<'TXT'
Structura Propunerii Tehnice a firmei (capitolele fixe):
1. Introducere și prezentarea ofertantului
2. Înțelegerea obiectului contractului și a obiectivului păzit (2.1 amplasament, 2.2 puncte vulnerabile)
3. Obiectivele serviciului de pază
4. Organizarea dispozitivului de pază (structură, consemne particulare, prevederi comune)
5. Resurse umane. Personalul de pază
6. Dotarea și echipamentul agenților
7. Dispecerat de monitorizare și intervenție rapidă
8. Licența de funcționare și Planul de pază
9. Proceduri operaționale (acces, evenimente, urgențe)
10. SSM, situații de urgență, protecția mediului și protecția datelor
11. Instruirea personalului și continuitatea serviciului
12. Cooperarea cu beneficiarul și controlul calității
13. Managementul riscurilor Prestatorului
14. Experiența similară
15. Asumarea documentelor și concluzii
TXT;

        $system = <<<'TXT'
Redactezi capitolele variabile ale unei propuneri tehnice pentru servicii de pază, în limba română, în numele
ofertantului („Ofertantul”, „Prestatorul”). Ton profesional, concret, la persoana a treia.
Reguli: urmezi cerințele caietului de sarcini, dar NU copiezi fraze din el (reformulezi complet și arăți cum
le îndeplinește ofertantul); nu inventezi date care nu apar în documentație (dimensiuni, nume, numere);
nu menționezi prețuri.
TXT;

        $cerinte = collect($extras['cerinte'] ?? [])->map(fn ($c, $i) => ($i + 1).'. '.$c['cerinta'].' ('.$c['referinta'].')')->implode("\n");
        $posturi = json_encode($extras['posturi'] ?? [], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        $r = $this->claude->structured(
            $system,
            [
                ...$this->blocuriDocumente($tender),
                ['type' => 'text', 'text' => "$structura\n\nPosturile extrase:\n$posturi\n\nCerințele pentru Formularul 2:\n$cerinte\n\nRedactează conținutul cerut."],
            ],
            'continut_propunere',
            'Textele variabile ale propunerii tehnice.',
            $schema,
            'continut_'.$this->fixtureKey($tender),
        );
        $this->adunaConsum($tender);

        return $r;
    }

    /** Documentele ca blocuri de mesaj: text cu marcaje de pagină, sau PDF-ul însuși dacă e scanat. */
    private function blocuriDocumente(Tender $tender): array
    {
        $blocuri = [];
        foreach ($tender->files as $f) {
            $pagini = $f->pages();
            if (! $f->scanat) {
                $txt = "=== DOCUMENT: {$f->nume_original} ===\n";
                foreach ($pagini as $i => $p) {
                    $txt .= '[pagina '.($i + 1)."]\n".trim($p)."\n";
                }
                $blocuri[] = ['type' => 'text', 'text' => $txt];
            } else {
                $pdfPath = $f->pdf_path ?: $f->path;
                $blocuri[] = [
                    'type' => 'document',
                    'title' => $f->nume_original,
                    'source' => [
                        'type' => 'base64',
                        'media_type' => 'application/pdf',
                        'data' => base64_encode(Storage::disk(config('ofertare.storage_disk'))->get($pdfPath)),
                    ],
                ];
            }
        }

        return $blocuri;
    }

    private function adunaConsum(Tender $tender): void
    {
        $u = $tender->ai_usage ?? ['input_tokens' => 0, 'output_tokens' => 0, 'apeluri' => 0];
        $u['input_tokens'] += $this->claude->usage['input_tokens'];
        $u['output_tokens'] += $this->claude->usage['output_tokens'];
        $u['apeluri'] = ($u['apeluri'] ?? 0) + 1;
        $tender->ai_usage = $u;
    }

    private function fixtureKey(Tender $tender): string
    {
        // Mod demo (ANTHROPIC_FAKE): răspunsuri salvate pentru licitația cu acest id, altfel modelul Pitești.
        return is_file(storage_path("app/fixtures/fisa_{$tender->id}.json")) ? (string) $tender->id : 'pitesti';
    }

    /** Transformă răspunsul AI în fișa salvată pe licitație (cu confirmed=false). */
    public static function inFisa(array $extras): array
    {
        $fisa = [];
        foreach (Campuri::toate() as $k => $def) {
            $c = $extras['campuri'][$k] ?? [];
            $v = isset($c['value']) ? trim((string) $c['value']) : null;
            $fisa[$k] = [
                'value' => ($v === null || $v === '') ? $def['implicit'] : $v,
                'doc' => $c['doc'] ?? null,
                'page' => $c['page'] ?? null,
                'quote' => $c['quote'] ?? null,
                'confirmed' => false,
            ];
        }

        return $fisa;
    }
}
