<?php

namespace App\Services\Ofertare;

use Illuminate\Support\Facades\Process;
use PhpOffice\PhpWord\IOFactory;
use RuntimeException;
use Smalot\PdfParser\Parser;

/**
 * Scoate textul din documentația licitației, pagină cu pagină (separator \f),
 * ca AI-ul să poată indica pagina-sursă a fiecărei valori.
 * DOCX/DOC/ODT/RTF se convertesc întâi în PDF cu LibreOffice, ca paginile să corespundă.
 * Un PDF scanat (fără text) se marchează. Dacă Tesseract e instalat, paginile fără text se citesc
 * prin OCR (rezultatul se păstrează în cache, după conținutul fișierului); cu AI, PDF-ul scanat
 * se trimite oricum și ca imagine.
 */
class ExtractorText
{
    public const EXTENSII = ['pdf', 'docx', 'doc', 'odt', 'rtf'];

    /** Sub atâtea caractere (fără spații), pagina e considerată imagine. */
    private const MIN_CARACTERE_PAGINA = 40;

    /** Primește mesaje despre ce face acum (pentru bara de progres din pagină). */
    public ?\Closure $progres = null;

    private function raporteaza(string $mesaj): void
    {
        if ($this->progres) {
            ($this->progres)($mesaj);
        }
    }

    /** @return array{text: string, pagini: int, scanat: bool, ocr: bool, pdf: string} */
    public function extrage(string $path): array
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (! in_array($ext, self::EXTENSII, true)) {
            throw new RuntimeException("Format neacceptat: .$ext");
        }

        if ($ext !== 'pdf' && ! Binare::exista('soffice')) {
            return $this->textOfficeFaraLibreOffice($path);
        }
        if ($ext !== 'pdf') {
            $this->raporteaza('transform documentul în PDF (LibreOffice)…');
        }
        $pdf = $ext === 'pdf' ? $path : $this->inPdf($path);
        $this->raporteaza('citesc textul…');
        if (! Binare::exista('pdftotext', '-v')) {
            return $this->textPdfInPhp($pdf);
        }
        $out = tempnam(sys_get_temp_dir(), 'txt');
        $r = Process::timeout(120)->run([config('ofertare.pdftotext'), '-layout', '-enc', 'UTF-8', $pdf, $out]);
        if (! $r->successful()) {
            throw new RuntimeException('pdftotext a eșuat: '.$r->errorOutput());
        }
        // pdftotext pune \f după fiecare pagină; se scoate doar ultimul (un PDF scanat dă doar „\f\f\f”,
        // iar rtrim pe toate l-ar reduce la o singură pagină)
        $text = (string) file_get_contents($out);
        if (str_ends_with($text, "\f")) {
            $text = substr($text, 0, -1);
        }
        @unlink($out);

        $pagini = substr_count($text, "\f") + 1;
        $caractere = mb_strlen(preg_replace('/\s+/u', '', $text));
        // Sub ~40 de caractere pe pagină: aproape sigur scanat.
        $scanat = $caractere < self::MIN_CARACTERE_PAGINA * $pagini;
        $ocr = false;
        if ($scanat && self::ocrDisponibil()) {
            $text = $this->cuOcr($pdf, explode("\f", $text));
            $ocr = true;
        }

        return ['text' => $text, 'pagini' => $pagini, 'scanat' => $scanat, 'ocr' => $ocr, 'pdf' => $pdf];
    }

    public static function ocrDisponibil(): bool
    {
        return (bool) config('ofertare.ocr.activ') && Binare::exista('tesseract') && Binare::exista('pdftoppm', '-v');
    }

    /** Folderul cu datele de limbă, dacă are toate limbile cerute (altfel Tesseract își folosește folderul lui). */
    private static function tessdata(string $limba): ?string
    {
        $dir = (string) config('ofertare.ocr.tessdata');
        foreach (explode('+', $limba) as $l) {
            if ($dir === '' || ! is_file($dir.'/'.$l.'.traineddata')) {
                return null;
            }
        }

        return $dir;
    }

    /**
     * OCR pe paginile fără text (celelalte rămân cum le-a dat pdftotext).
     * Durează ~1–2 s pe pagină, așa că rezultatul se păstrează după hash-ul fișierului.
     *
     * @param  list<string>  $pagini  textul existent, pe pagini
     */
    private function cuOcr(string $pdf, array $pagini): string
    {
        $limba = (string) config('ofertare.ocr.limba');
        $cache = storage_path('app/cache-ocr/'.sha1_file($pdf).'-'.preg_replace('/\W/', '', $limba).'-v2.txt');
        if (is_file($cache)) {
            return (string) file_get_contents($cache);
        }

        $dir = sys_get_temp_dir().'/ocr-'.bin2hex(random_bytes(4));
        @mkdir($dir, 0775, true);
        $total = count($pagini);
        try {
            foreach ($pagini as $i => $textPagina) {
                if (mb_strlen(preg_replace('/\s+/u', '', $textPagina)) >= self::MIN_CARACTERE_PAGINA) {
                    continue;
                }
                $nr = $i + 1;
                $this->raporteaza("document scanat: recunosc textul (OCR), pagina {$nr} din {$total}…");
                $png = $dir.'/p'.$nr;
                $r = Process::timeout(120)->run([config('ofertare.pdftoppm'), '-r', (string) config('ofertare.ocr.dpi'),
                    '-gray', '-png', '-singlefile', '-f', (string) $nr, '-l', (string) $nr, $pdf, $png]);
                if (! $r->successful() || ! is_file($png.'.png')) {
                    continue;
                }
                // rezultatul în fișier, nu pe stdout: pe Windows textul citit din pipe ieșea trunchiat
                $r = Process::timeout(180)->run(array_merge(
                    [config('ofertare.tesseract'), $png.'.png', $png, '-l', $limba],
                    self::tessdata($limba) ? ['--tessdata-dir', self::tessdata($limba)] : [],
                ));
                if ($r->successful() && is_file($png.'.txt')) {
                    $pagini[$i] = trim(str_replace("\r\n", "\n", (string) file_get_contents($png.'.txt')));
                }
                @unlink($png.'.png');
                @unlink($png.'.txt');
            }
        } finally {
            @rmdir($dir);
        }

        $text = implode("\f", $pagini);
        @mkdir(dirname($cache), 0775, true);
        file_put_contents($cache, $text);

        return $text;
    }

    /** Fără pdftotext (ex. Windows): text pe pagini cu smalot/pdfparser. */
    private function textPdfInPhp(string $pdf): array
    {
        $pagini = [];
        try {
            foreach ((new Parser)->parseFile($pdf)->getPages() as $p) {
                $pagini[] = $p->getText();
            }
        } catch (\Throwable) {
            $pagini = [''];
        }
        $text = implode("\f", $pagini ?: ['']);
        $caractere = mb_strlen(preg_replace('/\s+/u', '', $text));

        $scanat = $caractere < self::MIN_CARACTERE_PAGINA * max(1, count($pagini));
        $ocr = false;
        if ($scanat && self::ocrDisponibil()) {
            $text = $this->cuOcr($pdf, $pagini ?: ['']);
            $ocr = true;
        }

        return ['text' => $text, 'pagini' => max(1, count($pagini)), 'scanat' => $scanat, 'ocr' => $ocr, 'pdf' => $pdf];
    }

    /** Fără LibreOffice: textul DOCX citit cu PhpWord, ca o singură „pagină”. */
    private function textOfficeFaraLibreOffice(string $path): array
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $text = '';
        if (in_array($ext, ['docx', 'odt', 'rtf'], true)) {
            $tip = ['docx' => 'Word2007', 'odt' => 'ODText', 'rtf' => 'RTF'][$ext];
            $doc = IOFactory::load($path, $tip);
            $linii = [];
            $colecteaza = function ($el) use (&$colecteaza, &$linii) {
                if (method_exists($el, 'getText') && is_string($el->getText())) {
                    $linii[] = $el->getText();
                } elseif (method_exists($el, 'getElements')) {
                    $t = [];
                    foreach ($el->getElements() as $c) {
                        if (method_exists($c, 'getText') && is_string($c->getText())) {
                            $t[] = $c->getText();
                        } else {
                            $colecteaza($c);
                        }
                    }
                    if ($t) {
                        $linii[] = implode('', $t);
                    }
                } elseif (method_exists($el, 'getRows')) {
                    foreach ($el->getRows() as $r) {
                        foreach ($r->getCells() as $c) {
                            $colecteaza($c);
                        }
                    }
                }
            };
            foreach ($doc->getSections() as $s) {
                foreach ($s->getElements() as $el) {
                    $colecteaza($el);
                }
            }
            $text = implode("\n", $linii);
        }

        return ['text' => $text, 'pagini' => 1, 'scanat' => mb_strlen(trim($text)) < self::MIN_CARACTERE_PAGINA, 'ocr' => false, 'pdf' => $path];
    }

    /** Convertește mai multe documente într-o singură pornire LibreOffice (mult mai rapid pe Windows). */
    public function toateInPdf(array $cai, string $outDir): void
    {
        @mkdir($outDir, 0775, true);
        $profile = Binare::uriFisier(sys_get_temp_dir().'/lo-profile-'.getmypid());
        $r = Process::timeout(600)->run(array_merge(
            [config('ofertare.soffice'), '-env:UserInstallation='.$profile, '--headless', '--convert-to', 'pdf', '--outdir', $outDir],
            $cai,
        ));
        foreach ($cai as $c) {
            if (! is_file($outDir.'/'.pathinfo($c, PATHINFO_FILENAME).'.pdf')) {
                throw new RuntimeException('Conversia în PDF a eșuat pentru '.basename($c).': '.$r->errorOutput());
            }
        }
    }

    /** Convertește un document Office în PDF; întoarce calea PDF-ului. */
    public function inPdf(string $path, ?string $outDir = null): string
    {
        $outDir ??= sys_get_temp_dir().'/ofertare-pdf-'.bin2hex(random_bytes(4));
        @mkdir($outDir, 0775, true);
        // Profil LibreOffice separat, ca procesele paralele din coadă să nu se blocheze reciproc.
        $profile = Binare::uriFisier(sys_get_temp_dir().'/lo-profile-'.getmypid());
        $r = Process::timeout(180)->run([
            config('ofertare.soffice'), '-env:UserInstallation='.$profile, '--headless',
            '--convert-to', 'pdf', '--outdir', $outDir, $path,
        ]);
        $pdf = $outDir.'/'.pathinfo($path, PATHINFO_FILENAME).'.pdf';
        if (! $r->successful() || ! is_file($pdf)) {
            throw new RuntimeException('Conversia în PDF a eșuat pentru '.basename($path).': '.$r->errorOutput());
        }

        return $pdf;
    }
}
