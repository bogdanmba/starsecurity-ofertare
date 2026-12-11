<?php

namespace App\Services\Ofertare;

use App\Models\Tender;
use App\Models\TenderFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Pasul 1: salvează fișierele documentației. Arhivele ZIP se despachetează;
 * se păstrează doar formatele pe care aplicația le poate citi.
 */
class IncarcareDocumentatie
{
    /** @param  list<UploadedFile>  $fisiere */
    public function adauga(Tender $t, array $fisiere): int
    {
        $n = 0;
        foreach ($fisiere as $f) {
            $ext = strtolower($f->getClientOriginalExtension());
            if ($ext === 'zip') {
                $n += $this->dinZip($t, $f->getRealPath());
            } elseif (in_array($ext, ExtractorText::EXTENSII, true)) {
                $this->salveaza($t, $f->getRealPath(), $f->getClientOriginalName());
                $n++;
            }
        }

        return $n;
    }

    /** Adaugă un fișier aflat deja pe disc (folosit de comanda de test și de seed). */
    public function salveaza(Tender $t, string $caleSursa, string $numeOriginal): TenderFile
    {
        $disk = Storage::disk(config('ofertare.storage_disk'));
        $rel = 'licitatii/'.$t->id.'/documentatie/'.Str::random(8).'_'.Str::of($numeOriginal)->ascii()->replaceMatches('/[^A-Za-z0-9._-]+/', '_');
        $disk->put($rel, file_get_contents($caleSursa));

        return $t->files()->create([
            'nume_original' => $numeOriginal,
            'path' => $rel,
            'mime' => File::mimeType($caleSursa),
        ]);
    }

    private function dinZip(Tender $t, string $zipPath): int
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            return 0;
        }
        $tmp = storage_path('app/tmp/zip-'.Str::random(8));
        File::ensureDirectoryExists($tmp);
        $n = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nume = $zip->getNameIndex($i);
            $ext = strtolower(pathinfo($nume, PATHINFO_EXTENSION));
            // fără căi relative periculoase: citim conținutul, nu extragem pe disc cu numele din arhivă
            if (str_ends_with($nume, '/') || ! in_array($ext, ExtractorText::EXTENSII, true)) {
                continue;
            }
            $dest = $tmp.'/'.$i.'.'.$ext;
            file_put_contents($dest, $zip->getFromIndex($i));
            $this->salveaza($t, $dest, basename($nume));
            $n++;
        }
        $zip->close();
        File::deleteDirectory($tmp);

        return $n;
    }
}
