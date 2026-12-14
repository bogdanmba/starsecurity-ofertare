<?php

namespace App\Console\Commands;

use App\Jobs\ExtrageLicitatie;
use App\Models\TemplateSet;
use App\Models\Tender;
use App\Services\Ofertare\Format;
use App\Services\Ofertare\IncarcareDocumentatie;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Măsoară cât de bine extrage aplicația datele: rulează extragerea pe fiecare subfolder
 * (documentația unei licitații + asteptat.json cu valorile corecte) și compară câmp cu câmp.
 *
 *   php artisan ofertare:evalueaza tests/sintetice            (reguli, fără AI)
 *   php artisan ofertare:evalueaza tests/sintetice --ai       (cu cheia API din .env)
 *
 * Nu lasă nimic în baza de date: totul rulează într-o tranzacție anulată la final.
 * Pentru documente reale, pune lângă ele un asteptat.json completat de mână.
 */
class OfertareEvalueaza extends Command
{
    protected $signature = 'ofertare:evalueaza {director} {--ai : folosește Claude API (altfel doar reguli)} {--json= : scrie rezultatul și într-un fișier JSON}';

    protected $description = 'Evaluează extragerea pe seturi de documentație cu valori așteptate';

    public function handle(IncarcareDocumentatie $incarcare): int
    {
        if (! $this->option('ai')) {
            config(['ofertare.anthropic.api_key' => null, 'ofertare.anthropic.fake' => false]);
        }
        $radacina = rtrim($this->argument('director'), '/');
        $seturi = glob($radacina.'/*/asteptat.json');
        if (! $seturi) {
            $this->error("Niciun subfolder cu asteptat.json în $radacina");

            return self::FAILURE;
        }

        $rezultate = [];
        $totalOk = $totalCampuri = 0;
        foreach ($seturi as $fisierAsteptat) {
            $dir = dirname($fisierAsteptat);
            $asteptat = json_decode(file_get_contents($fisierAsteptat), true);
            $start = microtime(true);

            DB::beginTransaction();
            try {
                $t = Tender::create(['titlu' => basename($dir), 'template_set_id' => TemplateSet::query()->value('id')]);
                foreach (glob($dir.'/*') as $f) {
                    if (preg_match('/\.(pdf|docx?|odt|rtf)$/i', $f)) {
                        $incarcare->salveaza($t, $f, basename($f));
                    }
                }
                ExtrageLicitatie::dispatchSync($t);
                $t->refresh();
                $randuri = [];
                $ok = 0;
                foreach ($asteptat['campuri'] as $camp => $corect) {
                    $gasit = $t->fisa[$camp]['value'] ?? null;
                    $bun = $this->egal($camp, $gasit, $corect);
                    $ok += $bun ? 1 : 0;
                    $randuri[] = [$camp, (string) $corect, (string) ($gasit ?? '—'), $bun ? 'DA' : ($gasit === null || $gasit === '' ? 'lipsă' : 'GREȘIT'),
                        ($t->fisa[$camp]['doc'] ?? '').(isset($t->fisa[$camp]['page']) ? ' p.'.$t->fisa[$camp]['page'] : '')];
                }
                $scanate = $t->files->where('scanat', true)->where('ocr', false)->pluck('nume_original')->all();
                $ocr = $t->files->where('ocr', true)->pluck('nume_original')->all();
                $eroare = $t->eroare;
                Storage::disk(config('ofertare.storage_disk'))->deleteDirectory('licitatii/'.$t->id);
            } finally {
                DB::rollBack();
            }

            $n = count($asteptat['campuri']);
            $totalOk += $ok;
            $totalCampuri += $n;
            $rezultate[] = ['set' => basename($dir), 'descriere' => $asteptat['descriere'] ?? '', 'corecte' => $ok, 'total' => $n,
                'secunde' => round(microtime(true) - $start, 1), 'scanate' => $scanate, 'ocr' => $ocr, 'eroare' => $eroare, 'campuri' => $randuri];

            $this->newLine();
            $this->info(sprintf('%s – %d/%d corecte (%.1f s)', basename($dir), $ok, $n, microtime(true) - $start));
            $this->line('  '.($asteptat['descriere'] ?? ''));
            if ($ocr) {
                $this->line('  Citite prin OCR: '.implode(', ', $ocr));
            }
            if ($scanate) {
                $this->warn('  Scanate (fără text): '.implode(', ', $scanate));
            }
            if ($eroare) {
                $this->error('  Eroare: '.$eroare);
            }
            $this->table(['Câmp', 'Corect', 'Extras', 'OK', 'Sursa'], array_filter($randuri, fn ($r) => $r[3] !== 'DA' || $this->output->isVerbose()) ?: [['—', '', '', 'toate corecte', '']]);
        }

        $this->newLine();
        $this->info(sprintf('TOTAL: %d/%d câmpuri corecte (%.0f%%)', $totalOk, $totalCampuri, 100 * $totalOk / max(1, $totalCampuri)));
        if ($cale = $this->option('json')) {
            file_put_contents($cale, json_encode(['total_corecte' => $totalOk, 'total_campuri' => $totalCampuri, 'seturi' => $rezultate], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        return self::SUCCESS;
    }

    /** Comparație tolerantă: numere ca numere, termene ca dată+oră, text fără diacritice/majuscule. */
    private function egal(string $camp, mixed $gasit, mixed $corect): bool
    {
        if ($gasit === null || $gasit === '') {
            return false;
        }
        if (is_int($corect) || is_float($corect)) {
            $g = Format::parse($gasit);

            return $g !== null && abs($g - (float) $corect) < 0.01;
        }
        if (str_starts_with($camp, 'termen_')) {
            $a = Format::data((string) $gasit);
            $b = Format::data((string) $corect);

            return $a && $b && $a->format('Y-m-d H:i') === $b->format('Y-m-d H:i');
        }
        $n = fn ($s) => trim(preg_replace('/\s+/', ' ', mb_strtolower(strtr((string) $s, ['ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't', 'Ă' => 'a', 'Â' => 'a', 'Î' => 'i', 'Ș' => 's', 'Ț' => 't']))));

        return $n($gasit) === $n($corect) || str_starts_with($n($gasit), $n($corect));
    }
}
