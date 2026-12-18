<?php

namespace App\Services\Ofertare;

use App\Models\TemplateFile;
use App\Models\TemplateSet;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\TemplateProcessor;

/** Încărcarea șabloanelor DOCX: câmpurile ${...} se recunosc singure, fiecare încărcare e o versiune nouă. */
class Sabloane
{
    public function campuri(string $caleDocx): array
    {
        return array_values(array_unique((new TemplateProcessor($caleDocx))->getVariables()));
    }

    public function adaugaFisier(TemplateSet $set, string $caleDocx, array $atribute): TemplateFile
    {
        $versiune = 1 + (int) $set->files()->where('ordine', $atribute['ordine'])->max('versiune');
        $rel = "sabloane/{$set->slug}/v{$versiune}/".basename($atribute['nume_fisier'] ?? $caleDocx);
        Storage::disk(config('ofertare.storage_disk'))->put($rel, file_get_contents($caleDocx));

        // Versiunea veche rămâne pe disc (istoric), dar setul folosește doar cea mai nouă.
        $set->files()->where('ordine', $atribute['ordine'])->delete();

        return $set->files()->create([
            'ordine' => $atribute['ordine'],
            'document' => $atribute['document'],
            'sectiune_seap' => $atribute['sectiune_seap'] ?? null,
            'se_depune' => $atribute['se_depune'] ?? true,
            'conditie' => $atribute['conditie'] ?? null,
            'path' => $rel,
            'versiune' => $versiune,
            'campuri' => $this->campuri($caleDocx),
        ]);
    }
}
