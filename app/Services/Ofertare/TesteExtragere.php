<?php

namespace App\Services\Ofertare;

use App\Jobs\ExtrageLicitatie;
use App\Models\TemplateSet;
use App\Models\Tender;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Seturile de test ale extragerii: foldere cu documentația unei licitații și asteptat.json
 * (valorile corecte, completate de om). Se pot rula în consolă (ofertare:evalueaza, fără urme în bază)
 * sau importa în aplicație, ca licitații obișnuite marcate „test”, cu scorul afișat în listă și în fișă.
 */
class TesteExtragere
{
    /** @return array<string, string> eticheta sursei => folder */
    public function radacini(): array
    {
        return array_filter(config('ofertare.teste.directoare', []), fn ($d) => is_dir($d));
    }

    /** @return list<array{cheie: string, sursa: string, descriere: string, campuri: int, fisiere: int, licitatie: ?array}> */
    public function seturi(): array
    {
        $importate = Tender::query()->whereNotNull('test_set')->get()->keyBy('test_set');
        $seturi = [];
        foreach ($this->radacini() as $sursa => $dir) {
            foreach (glob($dir.'/*/asteptat.json') ?: [] as $f) {
                $cheie = $sursa.'/'.basename(dirname($f));
                $a = json_decode((string) file_get_contents($f), true) ?: [];
                $t = $importate->get($cheie);
                $seturi[] = [
                    'cheie' => $cheie,
                    'sursa' => $sursa,
                    'descriere' => $a['descriere'] ?? basename(dirname($f)),
                    'campuri' => count($a['campuri'] ?? []),
                    'fisiere' => count($this->fisiere(dirname($f))),
                    'licitatie' => $t ? ['id' => $t->id, 'status' => $t->status] + self::scor($t) : null,
                ];
            }
        }

        return $seturi;
    }

    /**
     * Importă un set: licitație nouă, documentele și pornește extragerea (în fundal; pagina urmărește progresul
     * prin stare()). Un import repetat o înlocuiește pe cea veche.
     */
    public function importa(string $cheie, ?int $userId = null): Tender
    {
        [$sursa, $nume] = array_pad(explode('/', $cheie, 2), 2, '');
        $dir = ($this->radacini()[$sursa] ?? null).'/'.basename($nume);
        if (! is_file($dir.'/asteptat.json')) {
            throw new RuntimeException("Setul de test „{$cheie}” nu există.");
        }
        $a = json_decode((string) file_get_contents($dir.'/asteptat.json'), true) ?: [];

        foreach (Tender::query()->where('test_set', $cheie)->get() as $vechi) {
            Storage::disk(config('ofertare.storage_disk'))->deleteDirectory('licitatii/'.$vechi->id);
            $vechi->delete();
        }

        $t = Tender::create([
            'user_id' => $userId,
            'template_set_id' => TemplateSet::query()->value('id'),
            'titlu' => 'TEST · '.self::titlu($a['descriere'] ?? $nume),
            'test_set' => $cheie,
            'test_asteptat' => $a['campuri'] ?? [],
        ]);
        $incarcare = app(IncarcareDocumentatie::class);
        foreach ($this->fisiere($dir) as $f) {
            $incarcare->salveaza($t, $f, basename($f));
        }
        $t->update(['status' => 'extragere', 'etapa_lucru' => 'Pregătesc citirea documentelor…']);
        @set_time_limit(0); // cu coada sincronă (teste automate) extragerea rulează chiar aici
        ExtrageLicitatie::dispatch($t);

        return $t->refresh();
    }

    /** Starea unui import, pentru pagina Teste: mesajul de progres sau, la final, scorul. */
    public static function stare(Tender $t): array
    {
        $gata = $t->status !== 'extragere';

        return ['id' => $t->id, 'status' => $t->status, 'gata' => $gata, 'etapa_lucru' => $t->etapa_lucru, 'eroare' => $t->eroare]
            + ($gata ? self::scor($t) : []);
    }

    /** Documentele setului (cu subfoldere, ex. un ZIP deja despachetat). */
    private function fisiere(string $dir): array
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        $f = [];
        foreach ($it as $x) {
            if ($x->isFile() && preg_match('/\.(pdf|docx?|odt|rtf)$/i', $x->getFilename())) {
                $f[] = $x->getPathname();
            }
        }
        sort($f);

        return $f;
    }

    /** „Gorj – Consiliul Județean, CMJ: cerere de ofertă, …” → partea dinaintea două-punctelor. */
    private static function titlu(string $descriere): string
    {
        return mb_strimwidth(trim(explode(':', $descriere)[0]), 0, 90, '…');
    }

    /** @return array{corecte: int, total: int, campuri: array<string, array{asteptat: mixed, gasit: mixed, ok: bool}>} */
    public static function scor(Tender $t): array
    {
        $campuri = [];
        foreach ($t->test_asteptat ?? [] as $camp => $corect) {
            $gasit = $t->fisa[$camp]['value'] ?? null;
            $campuri[$camp] = ['asteptat' => $corect, 'gasit' => $gasit, 'ok' => self::egal($camp, $gasit, $corect)];
        }

        return ['corecte' => count(array_filter($campuri, fn ($c) => $c['ok'])), 'total' => count($campuri), 'campuri' => $campuri];
    }

    /** Comparație tolerantă: numere ca numere, termene ca dată+oră, text fără diacritice/majuscule. */
    public static function egal(string $camp, mixed $gasit, mixed $corect): bool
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
