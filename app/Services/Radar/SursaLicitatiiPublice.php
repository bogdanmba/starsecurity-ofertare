<?php

namespace App\Services\Radar;

use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Citește lista publică de achiziții de pe licitatiipublice.ro, fără cont.
 *
 * Site-ul ține criteriile de căutare în sesiune: întâi se trimit paginarea, domeniul,
 * filtrele și ordonarea (câte un POST), apoi lista_ajax.jsp întoarce pagina de rezultate
 * (50 de anunțuri). Fără cont, titlul e trunchiat și autoritatea e ascunsă; restul
 * (procedură, județ, termen, valoare, fișierele documentației) e vizibil.
 */
class SursaLicitatiiPublice
{
    public const PE_PAGINA = 50;

    private const LUNI = ['ian' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mai' => 5, 'iun' => 6,
        'iul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'noi' => 11, 'nov' => 11, 'dec' => 12];

    private ?PendingRequest $http = null;

    /** @return list<array<string,mixed>> toate anunțurile active din domeniu */
    public function lista(int $idDomeniu): array
    {
        $toate = [];
        $maxPagini = (int) config('ofertare.radar.max_pagini', 10);
        for ($pg = 0; $pg < $maxPagini; $pg++) {
            $html = $this->paginaLista($idDomeniu, $pg);
            ['anunturi' => $anunturi, 'total' => $total] = self::parseazaLista($html);
            $toate = [...$toate, ...$anunturi];
            if (! $anunturi || count($toate) >= $total) {
                break;
            }
            $this->pauza();
        }

        return $toate;
    }

    /** @return array<string,mixed> */
    public function detalii(string $cod): array
    {
        $this->pauza();
        $r = $this->http()->get('module/achizitii/vizualizare_anunt.jsp', ['ch' => $cod]);
        if (! $r->successful()) {
            throw new RuntimeException("Fișa anunțului $cod nu s-a putut citi (HTTP {$r->status()}).");
        }

        return self::parseazaDetalii($r->body());
    }

    public function url(string $cod): string
    {
        return rtrim((string) config('ofertare.radar.url'), '/').'/module/achizitii/vizualizare_anunt.jsp?ch='.$cod;
    }

    private function paginaLista(int $idDomeniu, int $pg): string
    {
        $h = $this->http();
        foreach ([
            ['module/cautare/setare_valori_paginare.jsp', ['pg' => $pg]],
            ['module/cautare/setare_criterii_cautare.jsp', ['idp' => $idDomeniu]],
            ['module/cautare/setare_valori_filtre.jsp', ['action' => 'reset']],
            ['module/cautare/setare_valori_ordonare.jsp', ['orderby' => 0, 'mode' => 'desc']],
        ] as [$cale, $date]) {
            $h->asForm()->post($cale, $date)->throw();
        }
        $r = $h->asForm()->post('module/achizitii/lista_ajax.jsp')->throw();

        return $r->body();
    }

    private function http(): PendingRequest
    {
        if (! $this->http) {
            $this->http = Http::baseUrl(rtrim((string) config('ofertare.radar.url'), '/').'/')
                ->timeout((int) config('ofertare.radar.timeout', 30))
                ->retry(2, 2000, throw: false)
                ->withUserAgent('Mozilla/5.0 (compatible; StarSecurity-Ofertare/1.0)')
                ->withOptions(['cookies' => new CookieJar]);
            // prima vizită deschide sesiunea în care site-ul păstrează criteriile de căutare
            $this->http->get('module/achizitii/');
        }

        return $this->http;
    }

    private function pauza(): void
    {
        $ms = (int) config('ofertare.radar.pauza_ms', 0);
        if ($ms > 0) {
            usleep($ms * 1000);
        }
    }

    // ---------------------------------------------------------------- parsare

    /** @return array{anunturi: list<array<string,mixed>>, total: int} */
    public static function parseazaLista(string $html): array
    {
        $x = self::xpath($html);
        $anunturi = [];
        foreach ($x->query("//div[contains(concat(' ', normalize-space(@class), ' '), ' item ')][@aria-valuenow]") as $item) {
            /** @var DOMElement $item */
            $cod = trim($item->getAttribute('aria-valuenow'));
            if ($cod === '') {
                continue;
            }
            $anunturi[] = [
                'cod_extern' => $cod,
                'titlu' => self::text($x, ".//a[contains(@class,'titlu')]", $item),
                'termen_limita' => self::dataLista(self::valoareDupa($x, $item, 'Termen limita')),
                'localizare' => self::valoareDupa($x, $item, 'Localizare'),
                'data_publicare' => self::dataLista(self::valoareDupa($x, $item, 'Data publicare')),
                ...self::valoare(self::text($x, ".//span[contains(@class,'estimated-value')]", $item)),
            ];
        }
        $total = preg_match('/\(\s*[\d-]+\s*\/\s*(\d+)\s*\)/', $html, $m) ? (int) $m[1] : count($anunturi);

        return ['anunturi' => $anunturi, 'total' => $total];
    }

    /** @return array<string,mixed> */
    public static function parseazaDetalii(string $html): array
    {
        $x = self::xpath($html);
        $info = [];
        foreach ($x->query("//div[contains(@class,'info-line')]") as $linie) {
            $eticheta = self::text($x, ".//span[contains(@class,'info') and not(contains(@class,'info-value'))]", $linie);
            $valoare = self::text($x, ".//span[contains(@class,'info-value')]", $linie);
            if ($eticheta !== '' && $valoare !== '') {
                $info[rtrim($eticheta, ': ')] ??= $valoare;
            }
        }
        $documente = [];
        foreach ($x->query("//span[contains(@class,'section-title')][contains(normalize-space(.),'Documentatie')]/ancestor::div[contains(@class,'col-lg-12')][1]//a[contains(@class,'info-value')]") as $a) {
            $nume = self::curata($a->textContent);
            if ($nume !== '') {
                $documente[] = $nume;
            }
        }
        $termen = self::dataDetaliu($info['Data limita'] ?? '');

        return array_filter([
            'titlu' => self::text($x, "//span[contains(@class,'big-title')]"),
            'tip_procedura' => $info['Tip procedura'] ?? null,
            'localizare' => $info['Localizare'] ?? null,
            'data_publicare' => self::dataDetaliu($info['Data publicare'] ?? '')['data'] ?? null,
            'termen_limita' => $termen['data'] ?? null,
            'termen_are_ora' => $termen['are_ora'] ?? null,
            ...self::valoare($info['Valoare estimata'] ?? ''),
            'documente' => $documente,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** „14 Dec 2026” → dată (ora României, 00:00). */
    public static function dataLista(string $s): ?CarbonImmutable
    {
        if (! preg_match('/(\d{1,2})\s+([A-Za-zăâî]{3})[a-zăâî]*\.?\s+(\d{4})/u', $s, $m)) {
            return null;
        }
        $luna = self::LUNI[mb_strtolower(mb_substr($m[2], 0, 3))] ?? null;

        return $luna ? CarbonImmutable::create((int) $m[3], $luna, (int) $m[1], 0, 0, 0, 'Europe/Bucharest') : null;
    }

    /** „15-12-2026 14:00” sau „15-12-2026” → ['data' => ..., 'are_ora' => bool] */
    public static function dataDetaliu(string $s): array
    {
        if (! preg_match('/(\d{1,2})-(\d{1,2})-(\d{4})(?:\D+(\d{1,2}):(\d{2}))?/u', $s, $m)) {
            return [];
        }
        $areOra = isset($m[4]) && $m[4] !== '';

        return [
            'data' => CarbonImmutable::create((int) $m[3], (int) $m[2], (int) $m[1], $areOra ? (int) $m[4] : 0, $areOra ? (int) $m[5] : 0, 0, 'Europe/Bucharest'),
            'are_ora' => $areOra,
        ];
    }

    /** „1.141.200 RON” → ['valoare_estimata' => 1141200.0, 'moneda' => 'RON'] */
    public static function valoare(string $s): array
    {
        if (! preg_match('/([\d.]+(?:,\d+)?)\s*([A-Z]{3})?/', $s, $m) || $m[1] === '.') {
            return [];
        }

        return ['valoare_estimata' => (float) str_replace(['.', ','], ['', '.'], $m[1]), 'moneda' => $m[2] ?? 'RON'];
    }

    private static function xpath(string $html): DOMXPath
    {
        $doc = new DOMDocument;
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();

        return new DOMXPath($doc);
    }

    private static function text(DOMXPath $x, string $q, ?\DOMNode $ctx = null): string
    {
        $n = $x->query($q, $ctx)->item(0);

        return $n ? self::curata($n->textContent) : '';
    }

    /** Valoarea din span-ul care urmează etichetei („Localizare: ” → „Timis”). */
    private static function valoareDupa(DOMXPath $x, DOMElement $item, string $eticheta): string
    {
        $n = $x->query(".//span[contains(normalize-space(.), '$eticheta')]/following-sibling::span[1]", $item)->item(0);

        return $n ? self::curata($n->textContent) : '';
    }

    private static function curata(string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', str_replace("\u{a0}", ' ', $s)));
    }
}
