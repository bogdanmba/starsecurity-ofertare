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
 * Un PDF scanat (fără text) se marchează, iar la extragere se trimite AI-ului ca PDF.
 */
class ExtractorText
{
    public const EXTENSII = ['pdf', 'docx', 'doc', 'odt', 'rtf'];

    /** @return array{text: string, pagini: int, scanat: bool} */
    public function extrage(string $path): array
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (! in_array($ext, self::EXTENSII, true)) {
            throw new RuntimeException("Format neacceptat: .$ext");
        }

        if ($ext !== 'pdf' && ! Binare::exista('soffice')) {
            return $this->textOfficeFaraLibreOffice($path);
        }
        $pdf = $ext === 'pdf' ? $path : $this->inPdf($path);
        if (! Binare::exista('pdftotext', '-v')) {
            return $this->textPdfInPhp($pdf);
        }
        $out = tempnam(sys_get_temp_dir(), 'txt');
        $r = Process::timeout(120)->run([config('ofertare.pdftotext'), '-layout', '-enc', 'UTF-8', $pdf, $out]);
        if (! $r->successful()) {
            throw new RuntimeException('pdftotext a eșuat: '.$r->errorOutput());
        }
        $text = rtrim((string) file_get_contents($out), "\f");
        @unlink($out);

        $pagini = substr_count($text, "\f") + 1;
        $caractere = mb_strlen(preg_replace('/\s+/u', '', $text));
        // Sub ~40 de caractere pe pagină: aproape sigur scanat.
        $scanat = $caractere < 40 * $pagini;

        return ['text' => $text, 'pagini' => $pagini, 'scanat' => $scanat, 'pdf' => $pdf];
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

        return ['text' => $text, 'pagini' => max(1, count($pagini)), 'scanat' => $caractere < 40 * max(1, count($pagini)), 'pdf' => $pdf];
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

        return ['text' => $text, 'pagini' => 1, 'scanat' => mb_strlen(trim($text)) < 40, 'pdf' => $path];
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
