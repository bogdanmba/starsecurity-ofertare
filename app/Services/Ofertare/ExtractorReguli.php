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
        $data = '(\d{1,2}[.\/]\d{1,2}[.\/]\d{4}|\d{1,2}\s+(?:'.$luni.')\s+\d{4})(?:[^\d\n]{1,14}(\d{1,2}[:.]\d{2})|[^\d\n]{0,6}\bora\s+(\d{1,2})\b(?![:.,]\d))?';
        // capăt de interval fără an: „1 ianuarie – 31 decembrie 2027”
        $dataInterval = '(\d{1,2}[.\/]\d{1,2}(?:[.\/]\d{4})?|\d{1,2}\s+(?:'.$luni.')(?:\s+\d{4})?)';
        $paranteza = '(?:\s*\([^)\n]{1,30}\))?';   // „12 (douăsprezece) luni”, „5 (cinci) minute”
        // praguri și comparații din textul legal („valoarea estimată este mai mică decât 40.000.000 lei”,
        // „forța majoră … o perioadă mai mare de 6 luni”): nu sunt valoarea căutată
        $comparatie = '/mai\s+mic|mai\s+mare|egal[aă]\s+cu|inferioar|superioar|dep[aă][sș]e[sș]te|\bprag|\bpeste\b|\bsub\b|cel\s+pu[tț]in|forț|forta/iu';

        return [
            'procedura_nr' => [['/\b(RO\d{6,10}_\d{4}_[A-Z]{3,8}\d{5,9})\b/u', 1]],
            'anunt_nr' => [['/\b((?:CN|SCN|ADV|CAN)\s?\d{6,9}(?:\s*(?:\/|din)\s*\d{2}\.\d{2}\.\d{4})?)/u', 1, 'anunt']],
            // (stratul de text al unui scan poate da „79713000-s”)
            'cpv' => [['/\b(79713000-[5sS])\b/u', 1, 'cpv'], ['/\bCPV[^\d\n]{0,20}(\d{8}-[\dsS])\b/iu', 1, 'cpv']],
            'valoare_estimata' => [
                // la acord-cadru contează valoarea maximă
                ['/valoare\w*\s+estimat\w*\s+maxim\w*[^\d]{0,80}?'.$suma.'/iu', 1, 'suma', $comparatie],
                // „Valoarea estimată fără TVA: RON 946944”
                ['/valoare\w*\s+(?:total[ăa]\s+)?estimat\w*(?!\s+minim)[^\d]{0,80}?(?:lei|RON)\s+'.$suma.'/iu', 1, 'suma', $comparatie],
                // forma obișnuită; valoarea poate fi și pe rândul următor sau în celula de alături
                ['/valoare\w*\s+(?:total[ăa]\s+)?estimat\w*(?!\s+minim)[^\d]{0,120}?'.$suma.'/iu', 1, 'suma', $comparatie],
            ],
            'garantie_participare' => [
                ['/garan[tț]i\w*\s+de\s+participare[^\n]{0,140}?(?<![\d.,])'.$suma.'\s*(?:lei|RON)/iu', 1, 'suma'],
                ['/garan[tț]i\w*\s+de\s+participare[^\d\n]{0,60}?'.$suma.'/iu', 1, 'suma'],
            ],
            'garantie_valabilitate_zile' => [
                ['/valabilit\w*\s+(?:a\s+)?garan[tț]i\w*\s+de\s+participare[^\d\n]{0,60}(\d{2,3})\s*(?:de\s+)?zile/iu', 1],
                ['/garan[tț]i\w*\s+de\s+participare[\s\S]{0,250}?valabil\w*[^\d]{0,60}?(\d{2,3})\s*(?:de\s+)?zile/iu', 1],
                // „Perioada de valabilitate: … respectiv 4 luni de la termenul-limită”
                ['/garan[tț]i\w*\s+de\s+participare[\s\S]{0,250}?valabil\w*[^\d]{0,90}?(\d{1,2})\s*luni/iu', 1, 'luni_in_zile'],
            ],
            // (procentul poate fi pe rândul următor: „… garanției de bună execuție a contractului, în\ncuantum de 10% din …”)
            // IBAN-ul autorității pentru garanție, cu banca dacă e scrisă lângă („… deschis la Banca X”)
            'garantie_cont' => [
                ['/(?i:garan[tț]i\w*)[^\n]{0,250}?\b(RO\s?\d{2}\s?[A-Z]{4}(?:\s?[A-Z0-9]{4}){4})\b(?:[^\n]{0,25}?(?i:deschis\w*\s+la)\s+([^,;\n()]{3,60}))?/u', 0, 'iban'],
                ['/(?i:\bcont\w*)\s+(?:IBAN\s*:?\s*)?(RO\s?\d{2}\s?[A-Z]{4}(?:\s?[A-Z0-9]{4}){4})\b(?:[^\n]{0,25}?(?i:deschis\w*\s+la)\s+([^,;\n()]{3,60}))?/u', 0, 'iban'],
            ],
            'garantie_buna_executie_pct' => [['/bun[ăa]\s+execu[tț]i\w*[^%]{0,150}?(\d{1,2})\s*%/iu', 1]],
            'valabilitate_oferta_zile' => [
                ['/valabilitate\w*\s+(?:minim[ăa]\s+)?(?:a\s+)?ofert\w*[^\d\n]{0,80}?(\d{2,3})\s*(?:de\s+)?zile/iu', 1],
                ['/ofert\w*[^\d\n.]{0,40}?valabil\w*[^\d\n]{0,40}?(\d{2,3})\s*(?:de\s+)?zile/iu', 1],
                // SEAP IV.2.6: „ofertantul trebuie să își mențină oferta: Durata în luni: 4”
                ['/men[tț]in[aă]\s+oferta[^\d]{0,40}?(?:durata\s+[iî]n\s+luni\s*:?\s*)(\d{1,2})/iu', 1, 'luni_in_zile'],
                ['/(?:valabilitate\w*\s+(?:a\s+)?ofert\w*|men[tț]in[aă]\s+oferta)[^\d\n]{0,60}?(\d{1,2})\s*luni/iu', 1, 'luni_in_zile'],
                ['/men[tț]in[aă]\s+oferta[^\d]{0,60}?(\d{2,3})\s*(?:de\s+)?zile/iu', 1],
                // anunțul SEAP vechi: „… să își mențină oferta: durata în zile: 90”
                ['/men[tț]in[aă]\s+oferta[^\d]{0,60}?durata\s+[iî]n\s+zile\s*:?\s*(\d{2,3})/iu', 1],
            ],
            'nr_posturi' => [
                // „Paza … se va asigura prin două posturi astfel: un post fix … un post mobil”
                ['/\b(dou[aă]|trei|patru|cinci|[sș]ase|[sș]apte|opt)\s+posturi/iu', 1, 'numar_cuvant'],
                ['/\b(\d{1,2})\s*(?:\(\w+\)\s*)?posturi/iu', 1],
                ['/\b(un|unu|1)\s+post\b(?!ul)/iu', 1, 'unu'],
            ],
            'ore_total' => [
                ['/total[^\d\n]{0,60}?(\d{1,3}(?:\.\d{3})+|\d{4,6})\s*(?:de\s+)?ore/iu', 1, 'intreg'],
                ['/(\d{1,3}(?:\.\d{3})+|\d{4,6})\s*(?:de\s+)?ore\s*(?:total|în\s+total)/iu', 1, 'intreg'],
                // „(8760 ore /an)” e volumul pe un an, nu totalul
                ['/(\d{1,3}(?:\.\d{3})+|\d{4,6})\s*(?:de\s+)?ore\s*(?:\/\s*an|anual)/iu', 1, 'ore_an'],
                ['/(\d{1,3}(?:\.\d{3})+|\d{4,6})\s*(?:de\s+)?ore\s+pe\s+an/iu', 1, 'ore_an'],
                ['/(?:volum\w*|num[aă]r\w*)\s+anual\w*[^\d\n]{0,30}(\d{1,3}(?:\.\d{3})+|\d{4,6})\s*(?:de\s+)?ore/iu', 1, 'ore_an'],
                // „30 lei/oră x 365 de zile x 24 ore” = un post permanent, un an
                ['/(365\s*(?:de\s+)?zile\s*[x×*]\s*24\s*(?:de\s+)?ore|24\s*(?:de\s+)?ore\s*[x×*]\s*365\s*(?:de\s+)?zile)/iu', 1, 'an_permanent'],
                // orice număr cu separator de mii urmat de „ore”: „4.567 ore”, „(26.304 ore)”
                ['/(?<![\d.,])(\d{1,3}(?:\.\d{3})+)\s*(?:de\s+)?ore\b/iu', 1, 'intreg'],
            ],
            'durata_luni' => [
                // (nu „oferta valabilă pentru o durată de 4 luni”)
                ['/(?<!valabil[aă] pentru o )durat[aă](?!\s+[iî]n\s+luni\s*:?\s*\d{1,2}\s*\(de\s+la\s+termen)[^\d\n]{0,80}?(\d{1,2})'.$paranteza.'\s*(?:de\s+)?luni/iu', 1, null, $comparatie],
                ['/(?:perioad[ăa]|deruleaz[ăa])[^\d\n]{0,40}?(\d{1,2})'.$paranteza.'\s*(?:de\s+)?luni/iu', 1, null, $comparatie],
                // SEAP II.2.7: „Durata contractului … Durata în luni: 12”
                ['/durata\s+contractului[\s\S]{0,200}?durata\s+[iî]n\s+luni\s*:?\s*(\d{1,3})/iu', 1],
                // „acord-cadru cu durata de 3 ani”
                ['/durat[aă][^\d\n]{0,80}?(\d{1,2})'.$paranteza.'\s*(?:de\s+)?ani\b/iu', 1, 'ani_in_luni', $comparatie],
                // „Durata prestării serviciilor: 1 ianuarie – 31 decembrie 2027”, „Perioada: 01.01.2027-31.12.2027”
                ['/(?:durat\w*|perioad\w*)[^\n]{0,60}?'.$dataInterval.'\s*[-–—]+\s*'.$dataInterval.'/iu', 'interval'],
            ],
            'termen_depunere' => [
                // „… se prelungește …, respectiv până la data de 16.12.2026, ora 12.00”
                ['/prelunge\w*[^\n]{0,160}?p[aâ]n[ăa]\s+la\s+(?:data\s+de\s+)?'.$data.'/iu', 'data'],
                ['/(?:termen\w*|data)[\s-]+limit[ăa]\w*\s+(?:de\s+|pentru\s+)?(?:depunere|primire)\w*[^\d]{0,80}'.$data.'/iu', 'data'],
                ['/termen\w*[\s-]+limit[ăa]\w*\s*(?:este|:)[^\d\n]{0,20}'.$data.'/iu', 'data'],
                ['/termen\w*\s+maxim\w*\s+(?:de\s+)?depunere\w*[^\d\n]{0,40}'.$data.'/iu', 'data'],
                ['/termen\w*\s+(?:de\s+)?depunere\w*(?:\s+a)?(?:\s+ofert\w*)?[^\d\n]{0,40}'.$data.'/iu', 'data'],
                ['/(?:se\s+depun|depunerea\s+ofertelor)[^\d\n]{0,50}'.$data.'/iu', 'data'],
            ],
            'termen_clarificari' => [['/clarific\w+[^\n]{0,100}?(?:p[aâ]n[ăa]\s+la|termen\w*)[^\d\n]{0,40}'.$data.'/iu', 'data']],
            'autoritate_cif' => [['/(?:C\.?I\.?F\.?|C\.?U\.?I\.?|cod\s+fiscal|cod\s+de\s+identificare\s+fiscal[ăa])[\s:]*((?:RO\s?)?\d{4,10})/iu', 1]],
            'criteriu' => [['/(pre[tț]ul\s+(?:total\s+)?(?:f[aă]r[aă]\s+TVA\s+)?cel\s+mai\s+sc[aă]zut|cel\s+mai\s+bun\s+raport\s+calitate\s*-?\s*(?:pre[tț]|cost))/iu', 1, 'criteriu']],
            'lege_principala' => [['/Leg(?:ea|ii|e)\s+(?:nr\.\s*)?(98|99)\s*\/\s*2016/iu', 1, 'lege']],
            'procedura_tip' => [['/(licita[tț]ie\s+deschis[aă](?:,?\s*online)?|procedur[aă]\s+simplificat[aă]|negociere\s+(?:f[aă]r[aă]|competitiv)\w*[^,.;\n]{0,30}|achizi[tț]ie\s+direct[aă])/iu', 1, 'ucfirst']],
            'interventie_minute' => [
                // „echipaj mobil de intervenție … să se deplaseze în max. 5 minute” (și cu greșeli de OCR: „intreventie”, „ninute”)
                ['/(?:interven|intreven|deplas)\w*[^\n]{0,80}?(?:maxim(?:um)?|max\.|cel\s+mult)\s*(\d{1,2})'.$paranteza.'(?:\s*de)?\s*[mn]inut/iu', 1],
                ['/(?:timp|termen|durat)\w*\s+(?:maxim\w*\s+)?de\s+interven\w*[^\d\n]{0,60}?(\d{1,2})'.$paranteza.'(?:\s*de)?\s*[mn]in/iu', 1],
                ['/interven\w*[^.\n]{0,100}?(?:maxim(?:um)?|cel\s+mult|în\s+(?:max\.?\s*)?)\s*(\d{1,2})'.$paranteza.'(?:\s*de)?\s*[mn]in/iu', 1],
            ],
            'caiet_nr' => [['/caiet(?:ul)?\s+de\s+sarcini\s+nr\.?\s*([A-Z0-9][A-Z0-9\/.\-]{2,40}(?:\s*(?:din|\/)\s*\d{2}\.\d{2}\.\d{4})?)/iu', 1]],
            // fișa de date din SEAP: „II.1.1 Titlu:” pe un rând, titlul pe următorul
            'obiect' => [['/II\.1\.1\)?\s*Titlu\s*:?[ \t]*\n?[ \t]*([^\n]{10,200})/iu', 1, 'trim'],
                // (nu „obiectul contractului: tariful orar × 26.304 ore” dintr-o formulă de preț)
                ['/(?:obiectul\s+(?:contractului|achizi[tț]iei)|denumire\s+contract|titlu(?:l)?\s+(?:contractului|achizi[tț]iei))\s*(?:este\s*[„"«]?|[:–-]\s*[„"«]?|[„"«])\s*([^"”»\n]{10,160})/iu', 1, 'trim', '/[:„"«]\s*(?:tarif|pre[tț]|valoare|suma)|×/iu']],
            'autoritate' => [['/I\.1\)?\s*Denumire\s+(?:[sș]i|şi)\s+adres[ea]\s*:?[ \t]*\n[ \t]*([^\n]{5,150})/iu', 1, 'trim'],
                ['/(?:autoritate|entitate)\s+contractant[ăa]\s*(?::|–|-|este)\s*([^\n,;(]{5,150})/iu', 1, 'trim']],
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
            // 8.760 (8.784) ore pe an înseamnă un singur post permanent: cu mai multe posturi, e volumul unui post
            $posturi = (int) ($campuri['nr_posturi']['value'] ?: 1);
            if ($posturi > 1 && in_array($peAn, [8760, 8784], true)) {
                $peAn *= $posturi;
                $campuri['ore_total']['quote'] .= " (× $posturi posturi)";
            }
            $luniContract = (int) ($campuri['durata_luni']['value'] ?: 12);
            $campuri['ore_total']['value'] = (string) (int) round($peAn * $luniContract / 12);
            $campuri['ore_total']['quote'] .= " (× $luniContract luni / 12)";
        }

        // Termen găsit fără oră: ora apare de obicei lângă aceeași dată în alt document (anunțul).
        if (($termen = $campuri['termen_depunere']['value']) && preg_match('/^\d{2}\.\d{2}\.\d{4}$/', $termen)) {
            [$z, $l, $a] = explode('.', $termen);
            $dataRe = '0?'.(int) $z.'[.\/]0?'.(int) $l.'[.\/]'.$a;
            if ($cuOra = $this->cauta($tender, ['/(?:depunere|primire|limit)\w*[^\n]{0,80}?('.$dataRe.')[^\d\n]{1,14}(\d{1,2}[:.]\d{2})/iu', 'data'])) {
                $campuri['termen_depunere'] = $cuOra;
            }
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
        $modificari = $tender->files->filter(fn ($f) => self::esteModificare($f->nume_original))
            ->sortByDesc(fn ($f) => $f->nume_original, SORT_NATURAL);
        // apoi după tipul documentului; la egalitate, ordinea încărcării
        $restul = $tender->files->reject(fn ($f) => self::esteModificare($f->nume_original))->values()
            ->sortBy(fn ($f, $i) => [self::rangDocument($f->nume_original), $i]);

        return $modificari->concat($restul)->values();
    }

    public static function esteModificare(string $nume): bool
    {
        return (bool) preg_match('/clarific|r[ăa]spuns|\berat[aăe]|\bmodific[aă]r|rectific|prelungi|amânare|amanare/iu', $nume);
    }

    /**
     * Unde se caută întâi: anunțul și fișa de date au datele procedurii; caietul de sarcini pe cele
     * tehnice; formularele și modelul de contract au text-tip („valabilă … ___ zile”) și vin la final.
     */
    public static function rangDocument(string $nume): int
    {
        $n = mb_strtolower(str_replace(['_', '-'], ' ', $nume));

        return match (true) {
            (bool) preg_match('/anun[tț]|fi[sș]a?\s+(de\s+)?date|fisadate|instruc[tț]iun|invita[tț]i|transparen[tț]/u', $n) => 1,
            (bool) preg_match('/caiet|specifica[tț]i|referat|nota\s+justificativ/u', $n) => 2,
            (bool) preg_match('/formular|model|contract|duae|declara[tț]i|acord\s+cadru/u', $n) => 4,
            default => 3,
        };
    }

    /** OCR-ul dă ţ/ş cu sedilă, liniuțe lungi și spații în plus; regulile lucrează pe forma normalizată. */
    public static function textNormal(string $t): string
    {
        $t = strtr($t, ['ţ' => 'ț', 'ş' => 'ș', 'Ţ' => 'Ț', 'Ş' => 'Ș', '—' => '-', '–' => '-', '‐' => '-', '’' => "'"]);
        // OCR citește uneori cifra 1 ca „|”, „l” sau „I” înaintea unei luni: „| ianuarie” → „1 ianuarie”
        $t = preg_replace('/(?<![\p{L}\d])[|lI](?=\s+(?:ianuarie|februarie|martie|aprilie|mai|iunie|iulie|august|septembrie|octombrie|noiembrie|decembrie)\b)/u', '1', $t);

        return preg_replace('/[ \t]+/u', ' ', $t);
    }

    /** Luni între două date (inclusiv capetele): „1 ianuarie” – „31 decembrie 2027” → 12. */
    public static function luniInterval(string $de, string $pana): ?int
    {
        $an = preg_match('/(\d{4})\s*$/', $pana, $m) ? $m[1] : null;
        $d1 = self::dataNormala(preg_match('/\d{4}\s*$/', $de) || ! $an ? $de : trim($de).(preg_match('/^\d{1,2}[.\/]\d{1,2}$/', trim($de)) ? '.'.$an : ' '.$an));
        $d2 = self::dataNormala($pana);
        $a = \DateTime::createFromFormat('!d.m.Y', $d1);
        $b = \DateTime::createFromFormat('!d.m.Y', $d2);
        if (! $a || ! $b || $b < $a) {
            return null;
        }
        $zile = $a->diff($b)->days + 1;

        return max(1, (int) round($zile / 30.44));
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
        $respinge = $regula[3] ?? null;
        foreach ($this->ordineFisiere($tender) as $f) {
            if ($modificari !== null && self::esteModificare($f->nume_original) !== $modificari) {
                continue;
            }
            foreach ($f->pages() as $i => $pagina) {
                $text = self::textNormal($pagina);
                if (! preg_match_all($re, $text, $toate, PREG_SET_ORDER)) {
                    continue;
                }
                foreach ($toate as $m) {
                    if ($respinge && preg_match($respinge, $m[0])) {
                        continue;
                    }
                    $ora = ($m[2] ?? '') !== '' ? $m[2] : (($m[3] ?? '') !== '' ? $m[3].':00' : '');
                    $valoare = match ($grup) {
                        'data' => self::dataNormala($m[1]).($ora !== '' ? ' '.str_pad(str_replace('.', ':', $ora), 5, '0', STR_PAD_LEFT) : ''),
                        'interval' => (string) self::luniInterval($m[1], $m[2]),
                        default => trim($m[$grup]),
                    };
                    $valoare = match ($transf) {
                        'suma' => ($n = Format::parse($valoare)) !== null ? number_format($n, 2, '.', '') : null,
                        'intreg' => ($n = Format::parse($valoare)) !== null ? (string) (int) round($n) : null,
                        'ore_an' => ($n = Format::parse($valoare)) !== null ? 'AN:'.(int) round($n) : null,
                        'unu' => '1',
                        'luni_in_zile' => (string) ((int) $valoare * 30),
                        'an_permanent' => 'AN:8760',
                        'iban' => trim(preg_replace('/\s+/', '', $m[1]).(($m[2] ?? '') !== '' ? ', '.trim($m[2]) : '')),
                        'cpv' => preg_replace('/-[sS]$/', '-5', $valoare),
                        'numar_cuvant' => (string) (['doua' => 2, 'două' => 2, 'trei' => 3, 'patru' => 4, 'cinci' => 5, 'sase' => 6, 'șase' => 6, 'sapte' => 7, 'șapte' => 7, 'opt' => 8][mb_strtolower($valoare)] ?? $valoare),
                        'ani_in_luni' => (string) ((int) $valoare * 12),
                        'criteriu' => match (true) {
                            (bool) preg_match('/sc[aă]zut/iu', $valoare) => 'Prețul cel mai scăzut',
                            (bool) preg_match('/cost/iu', $valoare) => 'Cel mai bun raport calitate-cost',
                            default => 'Cel mai bun raport calitate-preț',
                        },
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
        }

        return null;
    }
}
