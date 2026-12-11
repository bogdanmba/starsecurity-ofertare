<?php

namespace App\Http\Controllers\Ofertare;

use App\Http\Controllers\Controller;
use App\Models\TemplateFile;
use App\Models\TemplateSet;
use App\Services\Ofertare\ExtractorAI;
use App\Services\Ofertare\Sabloane;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SabloaneController extends Controller
{
    /** Câmpurile pe care aplicația le știe completa; restul se semnalează la încărcare. */
    private function campuriCunoscute(): array
    {
        $prefixe = ['firma_', 'rand_', 'bloc_', '/bloc_'];
        $simple = array_merge(array_keys(ExtractorAI::CAMPURI), [
            'plafon_orar', 'pret_unitar', 'valoare_totala', 'valoare_totala_litere', 'valoare_tva', 'tva_cota',
            'salariu_minim', 'salariu_minim_act', 'data_oferta', 'informatii_confidentiale', 'aprobat_de', 'aprobat_la',
            'garantie_instructiuni', 'amplasament', 'normare_text', 'persoane_decizie',
            'vulnerabilitate', 'obiectiv', 'consemn', 'verificare',
        ]);

        return compact('prefixe', 'simple');
    }

    public function index(): Response
    {
        ['prefixe' => $prefixe, 'simple' => $simple] = $this->campuriCunoscute();

        return Inertia::render('sabloane/Index', [
            'seturi' => TemplateSet::query()->with('files')->get()->map(fn ($s) => [
                'id' => $s->id, 'nume' => $s->nume, 'descriere' => $s->descriere,
                'fisiere' => $s->files->map(fn (TemplateFile $f) => [
                    'id' => $f->id, 'ordine' => $f->ordine, 'document' => $f->document, 'sectiune_seap' => $f->sectiune_seap,
                    'versiune' => $f->versiune, 'actualizat' => $f->updated_at->timezone('Europe/Bucharest')->format('d.m.Y H:i'),
                    'nr_campuri' => count($f->campuri ?? []),
                    'necunoscute' => array_values(array_filter($f->campuri ?? [], fn ($c) => ! in_array($c, $simple, true)
                        && ! collect($prefixe)->contains(fn ($p) => str_starts_with($c, $p)))),
                ]),
            ]),
        ]);
    }

    public function descarca(TemplateFile $fisier): StreamedResponse
    {
        return Storage::disk(config('ofertare.storage_disk'))->download($fisier->path, basename($fisier->path));
    }

    /** Încarcă o versiune nouă a unui șablon (editat în Word). */
    public function versiuneNoua(Request $r, TemplateFile $fisier, Sabloane $sabloane): RedirectResponse
    {
        $r->validate(['fisier' => ['required', 'file', 'mimes:docx', 'max:20480']]);
        $sabloane->adaugaFisier($fisier->set, $r->file('fisier')->getRealPath(), [
            'ordine' => $fisier->ordine, 'document' => $fisier->document, 'sectiune_seap' => $fisier->sectiune_seap,
            'se_depune' => $fisier->se_depune, 'nume_fisier' => basename($fisier->path),
        ]);

        return back()->with('success', 'Versiunea nouă a fost încărcată.');
    }
}
