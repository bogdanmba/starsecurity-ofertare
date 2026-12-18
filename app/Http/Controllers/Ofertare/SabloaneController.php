<?php

namespace App\Http\Controllers\Ofertare;

use App\Http\Controllers\Controller;
use App\Models\TemplateFile;
use App\Models\TemplateSet;
use App\Services\Ofertare\Campuri;
use App\Services\Ofertare\Sabloane;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SabloaneController extends Controller
{
    /** Câmpurile pe care aplicația le știe completa; restul se semnalează la încărcare. */
    private function campuriCunoscute(): array
    {
        $prefixe = ['firma_', 'rand_', 'bloc_', '/bloc_'];
        $simple = array_merge(array_keys(Campuri::toate()), [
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
            'seturi' => TemplateSet::query()->with('files')->withCount('tenders')->orderBy('id')->get()->map(fn ($s) => [
                'id' => $s->id, 'nume' => $s->nume, 'descriere' => $s->descriere, 'tip_procedura' => $s->tip_procedura,
                'documente_firma' => $s->documenteFirma(), 'nr_licitatii' => $s->tenders_count,
                'fisiere' => $s->files->map(fn (TemplateFile $f) => [
                    'id' => $f->id, 'ordine' => $f->ordine, 'document' => $f->document, 'sectiune_seap' => $f->sectiune_seap, 'se_depune' => $f->se_depune,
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

    // ---------- Tipuri de ofertă (seturi de șabloane) ----------

    /** Tip de ofertă nou: gol sau copiat dintr-unul existent (cu toate șabloanele). */
    public function creeazaSet(Request $r): RedirectResponse
    {
        $data = $r->validate([
            'nume' => ['required', 'string', 'max:255'],
            'tip_procedura' => ['nullable', 'string', 'max:255'],
            'copiaza_din' => ['nullable', 'exists:template_sets,id'],
        ]);
        $sursa = isset($data['copiaza_din']) ? TemplateSet::with('files')->find($data['copiaza_din']) : null;
        $set = TemplateSet::create([
            'slug' => Str::slug($data['nume']).'-'.Str::lower(Str::random(4)),
            'nume' => $data['nume'],
            'tip_procedura' => $data['tip_procedura'] ?? $sursa?->tip_procedura,
            'model_cost' => $sursa?->model_cost ?? 'ora',
            'descriere' => $sursa ? 'Copiat din „'.$sursa->nume.'”.' : null,
            'documente_firma' => $sursa?->documenteFirma(),
        ]);
        $disk = Storage::disk(config('ofertare.storage_disk'));
        foreach ($sursa?->files ?? [] as $f) {
            $rel = "sabloane/{$set->slug}/v1/".basename($f->path);
            $disk->copy($f->path, $rel);
            $set->files()->create($f->only(['ordine', 'document', 'sectiune_seap', 'se_depune', 'conditie', 'campuri']) + ['path' => $rel, 'versiune' => 1]);
        }

        return back()->with('success', 'Tipul de ofertă „'.$set->nume.'” a fost creat.');
    }

    public function actualizeazaSet(Request $r, TemplateSet $set): RedirectResponse
    {
        $data = $r->validate([
            'nume' => ['required', 'string', 'max:255'],
            'descriere' => ['nullable', 'string', 'max:2000'],
            'tip_procedura' => ['nullable', 'string', 'max:255'],
            'documente_firma' => ['array'],
            'documente_firma.*.document' => ['required', 'string', 'max:255'],
            'documente_firma.*.sectiune' => ['nullable', 'string', 'max:255'],
        ]);
        $data['documente_firma'] = array_values($data['documente_firma'] ?? []);
        $set->update($data);

        return back()->with('success', 'Tipul de ofertă a fost salvat.');
    }

    public function stergeSet(TemplateSet $set): RedirectResponse
    {
        if ($set->tenders()->exists()) {
            return back()->withErrors(['set' => 'Tipul de ofertă e folosit de licitații existente și nu poate fi șters.']);
        }
        Storage::disk(config('ofertare.storage_disk'))->deleteDirectory("sabloane/{$set->slug}");
        $set->delete();

        return back();
    }

    /** Document nou într-un tip de ofertă (ex. un formular propriu al autorității). */
    public function adaugaFisier(Request $r, TemplateSet $set, Sabloane $sabloane): RedirectResponse
    {
        $data = $r->validate([
            'fisier' => ['required', 'file', 'mimes:docx', 'max:20480'],
            'document' => ['required', 'string', 'max:255'],
            'ordine' => ['required', 'integer', 'min:0', 'max:99', Rule::unique('template_files', 'ordine')->where('template_set_id', $set->id)],
            'sectiune_seap' => ['nullable', 'string', 'max:255'],
            'se_depune' => ['boolean'],
        ], ['ordine.unique' => 'Există deja un document cu acest număr în opis.']);
        $nume = sprintf('%02d_%s.docx', $data['ordine'], Str::of($data['document'])->ascii()->replaceMatches('/[^A-Za-z0-9]+/', '_')->trim('_')->limit(50, ''));
        $sabloane->adaugaFisier($set, $r->file('fisier')->getRealPath(), [
            'ordine' => $data['ordine'], 'document' => $data['document'], 'sectiune_seap' => $data['sectiune_seap'] ?? null,
            'se_depune' => $data['se_depune'] ?? true, 'nume_fisier' => $nume,
        ]);

        return back()->with('success', 'Documentul a fost adăugat.');
    }

    public function actualizeazaFisier(Request $r, TemplateFile $fisier): RedirectResponse
    {
        $fisier->update($r->validate([
            'document' => ['required', 'string', 'max:255'],
            'sectiune_seap' => ['nullable', 'string', 'max:255'],
            'se_depune' => ['boolean'],
        ]));

        return back()->with('success', 'Documentul a fost salvat.');
    }

    public function stergeFisier(TemplateFile $fisier): RedirectResponse
    {
        $fisier->delete(); // fișierul rămâne pe disc, ca istoric

        return back();
    }
}
