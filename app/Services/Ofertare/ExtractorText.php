<?php

namespace App\Services\Ofertare;

use Illuminate\Support\Facades\Process;
use RuntimeException;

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

        $pdf = $ext === 'pdf' ? $path : $this->inPdf($path);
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

    /** Convertește un document Office în PDF; întoarce calea PDF-ului. */
    public function inPdf(string $path, ?string $outDir = null): string
    {
        $outDir ??= sys_get_temp_dir().'/ofertare-pdf-'.bin2hex(random_bytes(4));
        @mkdir($outDir, 0775, true);
        // Profil LibreOffice separat, ca procesele paralele din coadă să nu se blocheze reciproc.
        $profile = 'file://'.sys_get_temp_dir().'/lo-profile-'.getmypid();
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
