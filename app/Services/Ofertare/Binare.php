<?php

namespace App\Services\Ofertare;

use Illuminate\Support\Facades\Process;

/**
 * Verifică dacă programele externe (LibreOffice, pdftotext) sunt disponibile.
 * Pe un calculator Windows fără ele, aplicația merge mai departe cu variantele PHP
 * (text din PDF cu smalot/pdfparser, pachet fără PDF-uri) și spune asta în verificări.
 */
class Binare
{
    private static array $cache = [];

    public static function exista(string $cheieConfig, string $argVersiune = '--version'): bool
    {
        $cmd = (string) config("ofertare.$cheieConfig");
        if (array_key_exists($cmd, self::$cache)) {
            return self::$cache[$cmd];
        }
        // O cale completă (ex. C:\Program Files\LibreOffice\program\soffice.exe) se verifică pe disc:
        // pe Windows, „soffice --version” poate porni LibreOffice și bloca cererea.
        if (str_contains($cmd, '/') || str_contains($cmd, '\\')) {
            return self::$cache[$cmd] = is_file($cmd);
        }
        try {
            $ok = Process::timeout(60)->run([$cmd, $argVersiune])->successful();
        } catch (\Throwable) {
            $ok = false;
        }

        return self::$cache[$cmd] = $ok;
    }

    /** URI file:// valid și pe Windows (C:\x → file:///C:/x). */
    public static function uriFisier(string $cale): string
    {
        $cale = str_replace('\\', '/', $cale);

        return 'file://'.(str_starts_with($cale, '/') ? '' : '/').$cale;
    }
}
