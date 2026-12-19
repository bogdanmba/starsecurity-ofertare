<?php

namespace App\Jobs;

use App\Models\Tender;
use App\Services\Ofertare\ExtractorAI;
use App\Services\Ofertare\ExtractorReguli;
use App\Services\Ofertare\ExtractorText;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Pașii 2–3: text din documente, fișa procedurii (AI), conținutul redactat (AI). */
class ExtrageLicitatie implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(public Tender $tender) {}

    public function handle(ExtractorText $text, ExtractorAI $ai, ExtractorReguli $reguli): void
    {
        @set_time_limit(0); // local rulează sincron, în cererea web; LibreOffice poate dura
        $t = $this->tender;
        $disk = Storage::disk(config('ofertare.storage_disk'));

        $t->update(['status' => 'extragere', 'etapa_lucru' => 'Citesc documentele…', 'eroare' => null]);
        $deCitit = $t->files->whereNull('text')->values();
        foreach ($deCitit as $i => $f) {
            $prefix = 'Documentul '.($i + 1).' din '.$deCitit->count().' („'.$f->nume_original.'”): ';
            $t->update(['etapa_lucru' => $prefix.'încep citirea…']);
            $text->progres = fn (string $m) => $t->update(['etapa_lucru' => $prefix.$m]);
            $r = $text->extrage($disk->path($f->path));
            $text->progres = null;
            $pdfRel = null;
            if ($r['pdf'] !== $disk->path($f->path)) {
                $pdfRel = $f->path.'.pdf';
                $disk->put($pdfRel, file_get_contents($r['pdf']));
            }
            $f->update(['text' => $r['text'], 'pagini' => $r['pagini'], 'scanat' => $r['scanat'], 'ocr' => $r['ocr'] ?? false, 'pdf_path' => $pdfRel]);
        }
        $t->load('files');

        // Fără cheie API: extragere prin reguli (date cu format fix); textele rămân de scris de om.
        $cuAi = config('ofertare.anthropic.fake') || config('ofertare.anthropic.api_key');
        $t->update(['etapa_lucru' => $cuAi ? 'AI-ul completează fișa procedurii…' : 'Caut în documente datele licitației (procedură, valoare, ore, termen, garanție)…']);
        $extras = $cuAi ? $ai->extrageFisa($t) : $reguli->extrage($t);
        $t->fisa = ExtractorAI::inFisa($extras);
        $t->continut = [
            'posturi' => $extras['posturi'] ?? [],
            'cerinte' => $extras['cerinte'] ?? [],
            'grila_diminuare' => $extras['grila_diminuare'] ?? [],
            'cerinte_calificare' => $extras['cerinte_calificare'] ?? [],
            'observatii' => $extras['observatii'] ?? [],
            'metoda' => $cuAi ? 'ai' : 'reguli',
        ];
        $scanate = $t->files->where('scanat', true);
        $observatii = [];
        if ($citite = $scanate->where('ocr', true)->pluck('nume_original')->all()) {
            $observatii[] = 'Documente scanate, citite prin OCR (cifrele și diacriticele pot fi citite greșit; compară cu documentul): '.implode(', ', $citite).'.';
        }
        if (! $cuAi && ($necitite = $scanate->where('ocr', false)->pluck('nume_original')->all())) {
            $observatii[] = 'Documente scanate, fără text, care nu pot fi citite fără AI sau OCR: '.implode(', ', $necitite).'.';
        }
        if ($observatii) {
            $t->continut = array_merge($t->continut, ['observatii' => array_merge($t->continut['observatii'], $observatii)]);
        }
        // licitațiile de test își păstrează titlul „TEST · …”
        if (! $t->test_set && ($obiect = $t->field('obiect_scurt'))) {
            $t->titlu = $obiect;
        }
        $t->etapa_lucru = $cuAi ? 'AI-ul redactează capitolele specifice obiectivului…' : null;
        $t->save();

        if ($cuAi) {
            $t->continut = array_merge($t->continut, $ai->redacteazaContinut($t, $extras));
        }
        $t->status = 'ciorna';
        $t->etapa_lucru = null;
        $t->save();
    }

    public function failed(Throwable $e): void
    {
        $this->tender->update(['status' => 'ciorna', 'etapa_lucru' => null, 'eroare' => $e->getMessage()]);
    }
}
