<?php

namespace App\Services\Ofertare;

use App\Models\Tender;

/**
 * Extragere fără AI, prin reguli (expresii regulate), folosită cât timp nu există ANTHROPIC_API_KEY.
 * Găsește datele cu format previzibil (numere de procedură, CPV, valori, termene, garanții) și le
 * întoarce în același format ca ExtractorAI: valoare + document + pagină + citat.
 * Textele specifice obiectivului (amplasament, vulnerabilități, consemne) NU se pot redacta prin reguli:
 * rămân goale, iar verificările cer completarea lor de către om.
 */
class ExtractorReguli
{
    /** câmp => listă de [regex, grupul cu valoarea, transformare opțională] */
    private function reguli(): array
    {
        // Sume: 1.234.567,89 / 1 234 567 / 1234567 / 1234567,89 (cel puțin 4 cifre, ca să nu prindă „1%”).
        // (un an ca 2026 nu e sumă: „valoarea estimată … în anul 2026”)
        $suma = '(\d{1,3}(?:[.\s]\d{3})+(?:,\d{1,2})?|(?!(?:19|20)\d{2}\b)\d{4,}(?:,\d{1,2})?)';
        $sumaMica = '(\d{1,3}(?:[.\s]\d{3})+(?:,\d{1,2})?|\d+(?:,\d{1,2})?)';
        $luni = 'ianuarie|februarie|martie|aprilie|mai|iunie|iulie|august|septembrie|octombrie|noiembrie|decembrie';
        // Dată: 14.12.2026 / 14/12/2026 / 14 decembrie 2026, urmată opțional de oră (10:00, 10.00).
        $data = '(\d{1,2}[.\/]\d{1,2}[.\/]\d{4}|\d{1,2}\s+(?:'.$luni.')\s+\d{4})(?:[^\d\n]{1,14}(\d{1,2}[:.]\d{2}))?';
        $paranteza = '(?:\s*\([^)\n]{1,30}\))?';   // „12 (douăsprezece) luni”, „5 (cinci) minute”

        return [
            'procedura_nr' => [['/\b(RO\d{6,10}_\d{4}_[A-Z]{3,8}\d{5,9})\b/u', 1]],
            'anunt_nr' => [['/\b((?:CN|SCN|ADV|CAN)\s?\d{6,9}(?:\s*(?:\/|din)\s*\d{2}\.\d{2}\.\d{4})?)/u', 1, 'anunt']],
            'cpv' => [['/\b(79713000-5)\b/u', 1], ['/\bCPV[^\d\n]{0,20}(\d{8}-\d)\b/iu', 1]],
            'valoare_estimata' => [
                // la acord-cadru contează valoarea maximă
                ['/valoare\w*\s+estimat\w*\s+maxim\w*[^\d]{0,80}?'.$suma.'/iu', 1, 'suma'],
                // „Valoarea estimată fără TVA: RON 946944”
                ['/valoare\w*\s+(?:total[ăa]\s+)?estimat\w*(?!\s+minim)[^\d]{0,80}?(?:lei|RON)\s+'.$suma.'/iu', 1, 'suma'],
                // forma obișnuită; valoarea poate fi și pe rândul următor sau în celula de alături
                ['/valoare\w*\s+(?:total[ăa]\s+)?estimat\w*(?!\s+minim)[^\d]{0,120}?'.$suma.'/iu', 1, 'suma'],
            ],
            'garantie_participare' => [
                ['/garan[tț]i[ae]\s+de\s+participare[^\n]{0,140}?(?<![\d.,])'.$suma.'\s*(?:lei|RON)/iu', 1, 'suma'],
                ['/garan[tț]i[ae]\s+de\s+participare[^\d\n]{0,60}?'.$suma.'/iu', 1, 'suma'],
            ],
            'garantie_valabilitate_zile' => [
                ['/valabilit\w*\s+(?:a\s+)?garan[tț]i\w*\s+de\s+participare[^\d\n]{0,60}(\d{2,3})\s*(?:de\s+)?zile/iu', 1],
                ['/garan[tț]i\w*\s+de\s+participare[\s\S]{0,250}?valabil\w*[^\d]{0,60}?(\d{2,3})\s*(?:de\s+)?zile/iu', 1],
            ],
            'garantie_buna_executie_pct' => [['/bun[ăa]\s+execu[tț]ie[^%\n]{0,120}?(\d{1,2})\s*%/iu', 1]],
            'valabilitate_oferta_zile' => [
                ['/valabilitate\w*\s+(?:minim[ăa]\s+)?(?:a\s+)?ofert\w*[^\d\n]{0,80}?(\d{2,3})\s*(?:de\s+)?zile/iu', 1],
                ['/ofert\w*[^\d\n.]{0,40}?valabil\w*[^\d\n]{0,40}?(\d{2,3})\s*(?:de\s+)?zile/iu', 1],
                // SEAP IV.2.6: „ofertantul trebuie să își mențină oferta: Durata în luni: 4”
                ['/men[tț]in[aă]\s+oferta[^\d]{0,40}?(?:durata\s+[iî]n\s+luni\s*:?\s*)(\d{1,2})/iu', 1, 'luni_in_zile'],
                ['/(?:valabilitate\w*\s+(?:a\s+)?ofert\w*|men[tț]in[aă]\s+oferta)[^\d\n]{0,60}?(\d{1,2})\s*luni/iu', 1, 'luni_in_zile'],
                ['/men[tț]in[aă]\s+oferta[^\d]{0,60}?(\d{2,3})\s*(?:de\s+)?zile/iu', 1],
            ],
            'nr_posturi' => [
                ['/\b(\d{1,2})\s*(?:\(\w+\)\s*)?posturi/iu', 1],
                ['/\b(un|unu|1)\s+post\b(?!ul)/iu', 1, 'unu'],
            ],
            'ore_total' => [
                ['/total[^\d\n]{0,60}?(\d{1,3}(?:\.\d{3})+|\d{4,6})\s*(?:de\s+)?ore/iu', 1, 'intreg'],
                ['/(\d{1,3}(?:\.\d{3})+|\d{4,6})\s*(?:de\s+)?ore\s*(?:\/\s*an|anual|total|în\s+total)/iu', 1, 'intreg'],
                ['/(\d{1,3}(?:\.\d{3})+|\d{4,6})\s*(?:de\s+)?ore\s+pe\s+an/iu', 1, 'ore_an'],
            ],
            'durata_luni' => [
                ['/durat[aă][^\d\n]{0,80}?(\d{1,2})'.$paranteza.'\s*(?:de\s+)?luni/iu', 1],
                ['/(?:perioad[ăa]|deruleaz[ăa])[^\d\n]{0,40}?(\d{1,2})'.$paranteza.'\s*(?:de\s+)?luni/iu', 1],
                // SEAP II.2.7: „Durata contractului … Durata în luni: 12”
                ['/durata\s+contractului[\s\S]{0,200}?durata\s+[iî]n\s+luni\s*:?\s*(\d{1,3})/iu', 1],
            ],
            'termen_depunere' => [
                ['/(?:termen\w*|data)[\s-]+limit[ăa]\w*\s+(?:de\s+|pentru\s+)?(?:depunere|primire)\w*[^\d]{0,80}'.$data.'/iu', 'data'],
                ['/termen\w*\s+(?:de\s+)?depunere\w*(?:\s+a)?(?:\s+ofert\w*)?[^\d\n]{0,40}'.$data.'/iu', 'data'],
                ['/(?:se\s+depun|depunerea\s+ofertelor)[^\d\n]{0,50}'.$data.'/iu', 'data'],
            ],
            'termen_clarificari' => [['/clarific\w+[^\n]{0,100}?(?:p[aâ]n[ăa]\s+la|termen\w*)[^\d\n]{0,40}'.$data.'/iu', 'data']],
            'autoritate_cif' => [['/(?:C\.?I\.?F\.?|C\.?U\.?I\.?|cod\s+fiscal|cod\s+de\s+identificare\s+fiscal[ăa])[\s:]*((?:RO\s?)?\d{4,10})/iu', 1]],
            'criteriu' => [['/(pre[tț]ul\s+cel\s+mai\s+sc[aă]zut|cel\s+mai\s+bun\s+raport\s+calitate[\s-]+pre[tț]|cel\s+mai\s+bun\s+raport\s+calitate[\s-]+cost)/iu', 1, 'ucfirst']],
            'lege_principala' => [['/Leg(?:ea|ii|e)\s+(?:nr\.\s*)?(98|99)\s*\/\s*2016/iu', 1, 'lege']],
            'procedura_tip' => [['/(licita[tț]ie\s+deschis[aă](?:,?\s*online)?|procedur[aă]\s+simplificat[aă]|negociere\s+(?:f[aă]r[aă]|competitiv)\w*[^,.;\n]{0,30}|achizi[tț]ie\s+direct[aă])/iu', 1, 'ucfirst']],
            'interventie_minute' => [['/interven[tț]i\w*[^.\n]{0,100}?(?:maxim(?:um)?|cel\s+mult|în\s+(?:max\.?\s*)?)\s*(\d{1,2})'.$paranteza.'\s*min/iu', 1]],
            'caiet_nr' => [['/caiet(?:ul)?\s+de\s+sarcini\s+nr\.?\s*([A-Z0-9][A-Z0-9\/.\-]{2,40}(?:\s*(?:din|\/)\s*\d{2}\.\d{2}\.\d{4})?)/iu', 1]],
            'obiect' => [['/(?:obiectul\s+(?:contractului|achizi[tț]iei)|denumire\s+contract|titlu(?:l)?\s+(?:contractului|achizi[tț]iei))\s*(?:este\s*[„"«]?|[:–-]\s*[„"«]?|[„"«])\s*([^"”»\n]{10,160})/iu', 1, 'trim']],
            'autoritate' => [['/(?:autoritate|entitate)\s+contractant[ăa]\s*(?::|–|-|este)\s*([^\n,;(]{5,150})/iu', 1, 'trim']],
        ];
    }

    /** @return array același format ca ExtractorAI::extrageFisa */
    public function extrage(Tender $tender): array
    {
        $campuri = [];
        $definitii = Campuri::toate();
        foreach ($definitii as $k => $_) {
            $campuri[$k] = ['value' => null, 'doc' => null, 'page' => null, 'quote' => null];
        }

        // 1. Etichetele definite de firmă au prioritate: „valoarea vine după textul X”.
        foreach (Campuri::etichete() as $camp => $etichete) {
            if (! isset($definitii[$camp])) {
                continue;
            }
            foreach ([true, false] as $modificari) {
                foreach ($etichete as $eticheta) {
                    if ($gasit = $this->cauta($tender, $this->regulaDinEticheta($eticheta, $definitii[$camp]['tip']), $modificari)) {
                        $campuri[$camp] = $gasit;
                        break 2;
                    }
                }
            }
        }

        // 2. Regulile predefinite, pentru ce n-a fost găsit încă. Orice potrivire dintr-o clarificare
        //    sau erată bate o potrivire din fișa de date inițială.
        foreach ($this->reguli() as $camp => $variante) {
            if ($campuri[$camp]['value'] !== null) {
                continue;
            }
            foreach ([true, false] as $modificari) {
                foreach ($variante as $regula) {
                    if ($gasit = $this->cauta($tender, $regula, $modificari)) {
                        $campuri[$camp] = $gasit;
                        break 2;
                    }
                }
            }
        }

        // „8.760 ore pe an” → total pe durata contractului
        if (str_starts_with((string) $campuri['ore_total']['value'], 'AN:')) {
            $peAn = (int) substr($campuri['ore_total']['value'], 3);
            $luniContract = (int) ($campuri['durata_luni']['value'] ?: 12);
            $campuri['ore_total']['value'] = (string) (int) round($peAn * $luniContract / 12);
            $campuri['ore_total']['quote'] .= " (× $luniContract luni / 12)";
        }

        $dinModificari = array_keys(array_filter($campuri, fn ($c) => $c['doc'] && self::esteModificare($c['doc'])));

        // Valori derivate, marcate ca atare (fără sursă: trebuie verificate de om).
        if ($campuri['cpv']['value'] === '79713000-5') {
            $campuri['cpv_denumire']['value'] = 'Servicii de pază (Rev.2)';
        }
        if ($campuri['lege_principala']['value']) {
            $campuri['legislatie']['value'] = $campuri['lege_principala']['value'] === 'Legea nr. 99/2016'
                ? 'Legea nr. 99/2016, Legea nr. 101/2016, HG nr. 394/2016, Legea nr. 333/2003'
                : 'Legea nr. 98/2016, Legea nr. 101/2016, HG nr. 395/2016, Legea nr. 333/2003';
        }
        if ($campuri['obiect']['value']) {
            $campuri['obiect_scurt']['value'] = mb_strimwidth($campuri['obiect']['value'], 0, 60, '…');
        }
        if ($campuri['nr_posturi']['value'] && ! $campuri['ore_total']['value'] && ($d = (int) $campuri['durata_luni']['value'])) {
            // posturi 24/7: 8.760 ore/an pe post
            $campuri['ore_total']['value'] = (string) round((int) $campuri['nr_posturi']['value'] * 8760 * $d / 12);
            $campuri['ore_total']['quote'] = 'calculat: posturi × 24 h × 365 zile × durată (presupune posturi permanente)';
        }

        return [
            'campuri' => $campuri,
            'posturi' => [],
            'cerinte' => [],
            'grila_diminuare' => [],
            'cerinte_calificare' => [],
            'observatii' => array_values(array_filter([
                'Extragere prin reguli (fără AI): verifică fiecare valoare cu sursa. Posturile, cerințele pentru Formularul 2 '
                .'și textele specifice obiectivului trebuie completate manual sau cu AI, după configurarea cheii API.',
                $dinModificari ? 'Luate din clarificări/erate (au prioritate față de fișa de date): '.implode(', ', $dinModificari).'.' : null,
            ])),
        ];
    }

    /**
     * Clarificările, eratele și răspunsurile modifică documentația: valorile din ele au prioritate,
     * iar dintre ele contează cea mai recentă (ultima după nume: „nr. 2” înaintea lui „nr. 1”).
     */
    private function ordineFisiere(Tender $tender)
    {
        $esteModificare = fn ($f) => (bool) preg_match('/clarific|r[ăa]spuns|erat|modific|rectific/iu', $f->nume_original);

        return $tender->files->filter($esteModificare)->sortByDesc(fn ($f) => $f->nume_original, SORT_NATURAL)
            ->concat($tender->files->reject($esteModificare))->values();
    }

    public static function esteModificare(string $nume): bool
    {
        return (bool) preg_match('/clarific|r[ăa]spuns|erat|modific|rectific/iu', $nume);
    }

    /** „14 decembrie 2026” / „14/12/2026” → „14.12.2026”. */
    public static function dataNormala(string $d): string
    {
        $luni = ['ianuarie' => 1, 'februarie' => 2, 'martie' => 3, 'aprilie' => 4, 'mai' => 5, 'iunie' => 6, 'iulie' => 7,
            'august' => 8, 'septembrie' => 9, 'octombrie' => 10, 'noiembrie' => 11, 'decembrie' => 12];
        if (preg_match('/^(\d{1,2})\s+(\p{L}+)\s+(\d{4})$/u', trim($d), $m) && isset($luni[mb_strtolower($m[2])])) {
            return sprintf('%02d.%02d.%s', $m[1], $luni[mb_strtolower($m[2])], $m[3]);
        }
        if (preg_match('/^(\d{1,2})[.\/](\d{1,2})[.\/](\d{4})$/', trim($d), $m)) {
            return sprintf('%02d.%02d.%s', $m[1], $m[2], $m[3]);
        }

        return $d;
    }

    /** Regula pentru „valoarea de după eticheta X”, după tipul câmpului. */
    public function regulaDinEticheta(string $eticheta, string $tip): array
    {
        $et = preg_replace('/\\s+/', '\\s+', preg_quote(trim($eticheta), '/'));
        $sep = '\s*[:\-–]?\s*';

        return match ($tip) {
            'suma' => ['/'.$et.'[^\d\n]{0,80}?(\d{1,3}(?:[.\s]\d{3})+(?:,\d{1,2})?|\d+(?:[.,]\d{1,2})?)/iu', 1, 'suma'],
            'numar' => ['/'.$et.'[^\d\n]{0,80}?(\d+(?:[.,]\d+)?)/iu', 1],
            'data' => ['/'.$et.'[^\d\n]{0,80}?(\d{2}\.\d{2}\.\d{4})(?:[^\d\n]{1,12}(\d{1,2}[:.]\d{2}))?/iu', 'data'],
            default => ['/'.$et.$sep.'([^\n]{2,200})/iu', 1, 'trim'],
        };
    }

    /** @param  bool|null  $modificari  true = doar clarificări/erate, false = doar restul, null = toate (clarificările primele) */
    private function cauta(Tender $tender, array $regula, ?bool $modificari = null): ?array
    {
        [$re, $grup] = $regula;
        $transf = $regula[2] ?? null;
        foreach ($this->ordineFisiere($tender) as $f) {
            if ($modificari !== null && self::esteModificare($f->nume_original) !== $modificari) {
                continue;
            }
            foreach ($f->pages() as $i => $pagina) {
                $text = preg_replace('/[ \t]+/u', ' ', $pagina);
                if (! preg_match($re, $text, $m)) {
                    continue;
                }
                $valoare = $grup === 'data'
                    ? self::dataNormala($m[1]).(isset($m[2]) && $m[2] !== '' ? ' '.str_pad(str_replace('.', ':', $m[2]), 5, '0', STR_PAD_LEFT) : '')
                    : trim($m[$grup]);
                $valoare = match ($transf) {
                    'suma' => ($n = Format::parse($valoare)) !== null ? number_format($n, 2, '.', '') : null,
                    'intreg' => ($n = Format::parse($valoare)) !== null ? (string) (int) round($n) : null,
                    'ore_an' => ($n = Format::parse($valoare)) !== null ? 'AN:'.(int) round($n) : null,
                    'unu' => '1',
                    'luni_in_zile' => (string) ((int) $valoare * 30),
                    'anunt' => preg_replace('/\s*(?:\/|din)\s*/u', '/', preg_replace('/^(S?CN|ADV|CAN)\s+/u', '$1', $valoare)),
                    'ucfirst' => mb_strtoupper(mb_substr(mb_strtolower($valoare), 0, 1)).mb_substr(mb_strtolower($valoare), 1),
                    'lege' => 'Legea nr. '.$valoare.'/2016',
                    'trim' => trim($valoare, " \t.,;:–-\"„”"),
                    default => $valoare,
                };
                if ($valoare === null || $valoare === '') {
                    continue;
                }

                return [
                    'value' => $valoare,
                    'doc' => $f->nume_original,
                    'page' => $i + 1,
                    'quote' => mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $m[0])), 0, 200, '…'),
                ];
            }
        }

        return null;
    }
}
