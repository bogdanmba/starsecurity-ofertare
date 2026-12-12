<?php

namespace App\Http\Controllers\Ofertare;

use App\Http\Controllers\Controller;
use App\Models\TemplateSet;
use App\Services\Ofertare\Binare;
use App\Services\Ofertare\CalculatorPret;
use App\Services\Ofertare\ExtractorAI;
use Inertia\Inertia;
use Inertia\Response;

/** Pagina de ajutor: modul de folosire și cum funcționează aplicația, cu starea reală a sistemului. */
class AjutorController extends Controller
{
    public function __invoke(CalculatorPret $calc): Response
    {
        $ai = (bool) config('ofertare.anthropic.api_key');
        $demo = (bool) config('ofertare.anthropic.fake');

        return Inertia::render('ajutor/Index', [
            'stare' => [
                'extragere' => $demo ? 'demo' : ($ai ? 'ai' : 'reguli'),
                'model_ai' => config('ofertare.anthropic.model'),
                'libreoffice' => Binare::exista('soffice'),
                'pdftotext' => Binare::exista('pdftotext', '-v'),
                'baza_date' => config('database.default'),
                'coada' => config('queue.default'),
                'php' => PHP_VERSION,
                'laravel' => app()->version(),
                'sabloane' => TemplateSet::query()->withCount('files')->get(['id', 'nume'])
                    ->map(fn ($s) => $s->nume.' ('.$s->files_count.' documente)'),
            ],
            'legal' => config('ofertare.legal'),
            'parametri' => $calc->parametriImpliciti(),
            'critice' => config('ofertare.campuri_critice'),
            'campuri' => ExtractorAI::CAMPURI,
        ]);
    }
}
