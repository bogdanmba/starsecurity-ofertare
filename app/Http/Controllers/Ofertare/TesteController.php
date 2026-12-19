<?php

namespace App\Http\Controllers\Ofertare;

use App\Http\Controllers\Controller;
use App\Models\Tender;
use App\Services\Ofertare\ExtractorText;
use App\Services\Ofertare\TesteExtragere;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Pagina „Teste extragere”: seturile de test, importul lor ca licitații și scorurile. */
class TesteController extends Controller
{
    public function index(TesteExtragere $teste): Response
    {
        return Inertia::render('teste/Index', [
            'seturi' => $teste->seturi(),
            'directoare' => config('ofertare.teste.directoare'),
            'ocr' => ExtractorText::ocrDisponibil(),
        ]);
    }

    /** Pornește importul unui set; pagina îl urmărește prin stare() și le ia pe rând. */
    public function importa(Request $r, TesteExtragere $teste): JsonResponse
    {
        $cheie = $r->validate(['cheie' => ['required', 'string', 'max:200']])['cheie'];
        try {
            $t = $teste->importa($cheie, $r->user()->id);
        } catch (\RuntimeException $e) {
            return response()->json(['eroare' => $e->getMessage()], 422);
        }

        return response()->json(TesteExtragere::stare($t));
    }

    public function stare(Tender $licitatie): JsonResponse
    {
        return response()->json(TesteExtragere::stare($licitatie));
    }
}
