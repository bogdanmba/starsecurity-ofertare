<?php

namespace App\Http\Controllers\Ofertare;

use App\Http\Controllers\Controller;
use App\Jobs\ExtrageLicitatie;
use App\Jobs\GenereazaPachet;
use App\Models\CompanyProfile;
use App\Models\RadarLicitatie;
use App\Models\TemplateSet;
use App\Models\Tender;
use App\Models\TextBlock;
use App\Services\Ofertare\CalculatorPret;
use App\Services\Ofertare\Campuri;
use App\Services\Ofertare\IncarcareDocumentatie;
use App\Services\Ofertare\TesteExtragere;
use App\Services\Ofertare\ValoriSablon;
use App\Services\Ofertare\Verificari;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LicitatiiController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('licitatii/Index', [
            'licitatii' => Tender::query()->latest()->get()->map(fn (Tender $t) => [
                'id' => $t->id,
                'titlu' => $t->titlu,
                'status' => $t->status,
                'status_eticheta' => Tender::STATUSURI[$t->status] ?? $t->status,
                'etapa_lucru' => $t->etapa_lucru,
                'autoritate' => $t->field('autoritate'),
                'termen' => $t->field('termen_depunere'),
                'pret_unitar' => $t->pret_unitar,
                'actualizat' => $t->updated_at->timezone('Europe/Bucharest')->format('d.m.Y H:i'),
                'test' => $t->test_set ? array_intersect_key(TesteExtragere::scor($t), ['corecte' => 1, 'total' => 1]) : null,
            ]),
        ]);
    }

    public function create(Request $r): Response
    {
        $radar = $r->integer('radar') ? RadarLicitatie::query()->whereNull('tender_id')->find($r->integer('radar')) : null;

        return Inertia::render('licitatii/Create', [
            'seturi' => TemplateSet::query()->orderBy('nume')->get(['id', 'nume']),
            // venit din Radar: titlul și linkul anunțului, ca utilizatorul să descarce documentația
            'radar' => $radar ? ['id' => $radar->id, 'titlu' => $radar->titlu, 'url' => $radar->url,
                'localizare' => $radar->localizare, 'documente' => $radar->documente ?? []] : null,
        ]);
    }

    public function store(Request $r, IncarcareDocumentatie $incarcare): RedirectResponse
    {
        $data = $r->validate([
            'titlu' => ['nullable', 'string', 'max:255'],
            'radar_id' => ['nullable', 'integer', 'exists:radar_licitatii,id'],
            'template_set_id' => ['required', 'exists:template_sets,id'],
            'fisiere' => ['required', 'array', 'min:1'],
            'fisiere.*' => ['file', 'max:51200', 'mimes:pdf,doc,docx,odt,rtf,zip'],
        ], self::mesajeFisiere(), self::numeFisiere($r));

        $t = Tender::create([
            'user_id' => $r->user()->id,
            'template_set_id' => $data['template_set_id'],
            'titlu' => ($data['titlu'] ?? null) ?: 'Licitație nouă – '.now('Europe/Bucharest')->format('d.m.Y H:i'),
        ]);
        if ($incarcare->adauga($t, $r->file('fisiere')) === 0) {
            $t->delete();

            return back()->withErrors(['fisiere' => 'Niciun fișier PDF, DOC/DOCX, ODT sau RTF găsit.']);
        }
        if (! empty($data['radar_id'])) {
            RadarLicitatie::query()->whereKey($data['radar_id'])->whereNull('tender_id')
                ->update(['tender_id' => $t->id, 'status' => 'preluata', 'vazuta_la' => now()]);
        }
        $t->update(['status' => 'extragere', 'etapa_lucru' => 'Pregătesc citirea documentelor…']);
        ExtrageLicitatie::dispatch($t);

        return to_route('licitatii.show', $t);
    }

    public function show(Tender $licitatie, ValoriSablon $valori, CalculatorPret $calc): Response
    {
        // O operație rămasă „în lucru” de peste 15 minute s-a întrerupt (ex. serverul a fost oprit).
        if ($licitatie->etapa_lucru && $licitatie->updated_at->lt(now()->subMinutes((int) config('ofertare.praguri.stale_minute', 15)))) {
            $licitatie->update(['etapa_lucru' => null, 'status' => $licitatie->status === 'extragere' ? 'ciorna' : $licitatie->status,
                'eroare' => 'Operația anterioară s-a întrerupt. Pornește-o din nou.']);
        }
        $t = $licitatie->load('files', 'templateSet.files');
        $c = $t->fisa ? $valori->cifre($t) : null;

        return Inertia::render('licitatii/Show', [
            'licitatie' => [
                'id' => $t->id,
                'titlu' => $t->titlu,
                'status' => $t->status,
                'status_eticheta' => Tender::STATUSURI[$t->status] ?? $t->status,
                'etapa_lucru' => $t->etapa_lucru,
                'etapa_secunde' => $t->etapa_lucru ? (int) $t->updated_at->diffInSeconds(now(), true) : null,
                'eroare' => $t->eroare,
                'fisa' => $t->fisa,
                'continut' => $t->continut,
                'pret' => $t->pret,
                'pret_unitar' => $t->pret_unitar,
                'verificari' => $t->verificari,
                'are_pachet' => (bool) $t->pachet_path,
                'aprobat' => $t->aprobat_la ? $t->aprobator?->name.', '.$t->aprobat_la->timezone('Europe/Bucharest')->format('d.m.Y H:i') : null,
                'comentariu_respingere' => $t->comentariu_respingere,
                'pachet_generat_la' => $t->pachet_generat_la?->timezone('Europe/Bucharest')->format('d.m.Y H:i'),
                'ai_usage' => $t->ai_usage,
                'set' => $t->templateSet?->nume,
                'test' => $t->test_set ? ['set' => $t->test_set] + TesteExtragere::scor($t) : null,
                'fisiere' => $t->files->map(fn ($f) => ['id' => $f->id, 'nume' => $f->nume_original, 'pagini' => $f->pagini, 'scanat' => $f->scanat, 'ocr' => $f->ocr]),
            ],
            'campuri' => Campuri::descrieri(),
            'critice' => config('ofertare.campuri_critice'),
            // câmpurile fișei folosite în documentele tipului de ofertă: goale, blochează pachetul
            'in_documente' => $t->templateSet?->files->flatMap(fn ($f) => $f->campuri ?? [])->unique()->values()->all() ?? [],
            'cifre' => $c,
            'parametri_impliciti' => $calc->parametriImpliciti(),
            'biblioteca' => $this->biblioteca($t, $valori),
        ]);
    }

    /** Textele din bibliotecă, cu {câmpurile} completate din această licitație. */
    private function biblioteca(Tender $t, ValoriSablon $valori): array
    {
        $simple = $t->fisa ? $valori->construieste($t, CompanyProfile::current())['simple'] : [];

        return TextBlock::query()->orderBy('ordine')->orderBy('id')->get()->groupBy('categorie')
            ->map(fn ($g) => $g->map(fn ($b) => ['id' => $b->id, 'titlu' => $b->titlu, 'text' => TextBlock::completeaza($b->continut, $simple)])->values())
            ->all();
    }

    /** Mesaje pe înțeles, cu numele fișierului: altfel un fișier respins de PHP nu lasă nicio urmă pe pagină. */
    private static function mesajeFisiere(): array
    {
        $limita = ini_get('upload_max_filesize');

        return [
            'fisiere.required' => 'Alege cel puțin un document al licitației.',
            'fisiere.*.uploaded' => "Fișierul „:attribute” nu a ajuns la server: depășește limita de încărcare a PHP ({$limita}). Pornește aplicația din nou cu porneste.bat, care ridică limita la 100 MB.",
            'fisiere.*.file' => "Fișierul „:attribute” nu a ajuns la server: depășește limita de încărcare a PHP ({$limita}). Pornește aplicația din nou cu porneste.bat, care ridică limita la 100 MB.",
            'fisiere.*.max' => 'Fișierul „:attribute” are peste 50 MB.',
            'fisiere.*.mimes' => 'Fișierul „:attribute” nu e PDF, DOC/DOCX, ODT, RTF sau ZIP.',
        ];
    }

    private static function numeFisiere(Request $r): array
    {
        $nume = [];
        foreach ((array) $r->file('fisiere', []) as $i => $f) {
            $nume["fisiere.$i"] = $f?->getClientOriginalName() ?: 'fișierul '.($i + 1);
        }

        return $nume;
    }

    public function adaugaFisiere(Request $r, Tender $licitatie, IncarcareDocumentatie $incarcare): RedirectResponse
    {
        $r->validate(['fisiere' => ['required', 'array'], 'fisiere.*' => ['file', 'max:51200', 'mimes:pdf,doc,docx,odt,rtf,zip']],
            self::mesajeFisiere(), self::numeFisiere($r));
        $incarcare->adauga($licitatie, $r->file('fisiere'));

        return back();
    }

    /** Re-rulează extragerea AI (ex. după ce s-au adăugat clarificări). */
    public function extrage(Tender $licitatie): RedirectResponse
    {
        $licitatie->update(['status' => 'extragere', 'etapa_lucru' => 'Pregătesc citirea documentelor…', 'eroare' => null]);
        ExtrageLicitatie::dispatch($licitatie);

        return back();
    }

    /** Salvează valorile fișei (editate de om) și confirmările. */
    public function actualizeazaFisa(Request $r, Tender $licitatie): RedirectResponse
    {
        $data = $r->validate(['fisa' => ['required', 'array'], 'fisa.*.value' => ['nullable', 'string', 'max:2000'], 'fisa.*.confirmed' => ['boolean']]);
        $fisa = $licitatie->fisa ?? [];
        foreach (Campuri::descrieri() as $k => $_) {
            if (! array_key_exists($k, $data['fisa'])) {
                continue;
            }
            $nou = $data['fisa'][$k];
            $vechi = $fisa[$k]['value'] ?? null;
            $fisa[$k] = array_merge($fisa[$k] ?? ['doc' => null, 'page' => null, 'quote' => null], [
                'value' => $nou['value'] ?? null,
                'confirmed' => (bool) ($nou['confirmed'] ?? false),
            ]);
            if (($nou['value'] ?? null) !== $vechi) {
                $fisa[$k]['editat_manual'] = true;
            }
        }
        $licitatie->update(['fisa' => $fisa, 'status' => $this->statusDupaModificare($licitatie)]);

        return back()->with('success', 'Fișa a fost salvată.');
    }

    public function actualizeazaContinut(Request $r, Tender $licitatie): RedirectResponse
    {
        $data = $r->validate([
            'amplasament' => ['nullable', 'string'],
            'normare_text' => ['nullable', 'string'],
            'vulnerabilitati' => ['array'], 'vulnerabilitati.*' => ['string'],
            'obiective' => ['array'], 'obiective.*' => ['string'],
            'consemne' => ['array'], 'consemne.*' => ['string'],
            'informatii_confidentiale' => ['nullable', 'string', 'max:2000'],
            'posturi' => ['array'],
            'posturi.*.nume' => ['required', 'string', 'max:100'],
            'posturi.*.tip' => ['nullable', 'string', 'max:255'],
            'posturi.*.program' => ['nullable', 'string', 'max:100'],
            'posturi.*.rol' => ['nullable', 'string', 'max:1000'],
            'cerinte' => ['array'],
            'cerinte.*.cerinta' => ['required', 'string', 'max:500'],
            'cerinte.*.referinta' => ['nullable', 'string', 'max:100'],
            'cerinte.*.cheie' => ['nullable', 'string', 'max:100'],
            'cerinte.*.capitol' => ['nullable', 'string', 'max:255'],
        ]);
        $cerinte = array_values($data['cerinte'] ?? []);
        $curata = fn ($l) => array_values(array_filter(array_map('trim', $l ?? []), fn ($x) => $x !== ''));
        $licitatie->update([
            'continut' => array_merge($licitatie->continut ?? [], [
                'amplasament' => $data['amplasament'] ?? '',
                'normare_text' => $data['normare_text'] ?? '',
                'vulnerabilitati' => $curata($data['vulnerabilitati'] ?? []),
                'obiective' => $curata($data['obiective'] ?? []),
                'consemne' => $curata($data['consemne'] ?? []),
                'informatii_confidentiale' => ($data['informatii_confidentiale'] ?? null) ?: 'Nu este cazul.',
                'posturi' => array_values(array_map(fn ($p) => [
                    'nume' => $p['nume'], 'tip' => $p['tip'] ?? '', 'program' => $p['program'] ?? '', 'rol' => $p['rol'] ?? '',
                    'atributii' => [],
                ], $data['posturi'] ?? [])),
                'cerinte' => array_map(fn ($c) => ['cerinta' => $c['cerinta'], 'referinta' => $c['referinta'] ?? '', 'cheie' => $c['cheie'] ?? ''], $cerinte),
                'f2_capitole' => array_map(fn ($c) => $c['capitol'] ?? '', $cerinte),
            ]),
            'status' => $this->statusDupaModificare($licitatie),
        ]);

        return back()->with('success', 'Textele au fost salvate.');
    }

    public function actualizeazaPret(Request $r, Tender $licitatie): RedirectResponse
    {
        $data = $r->validate([
            'parametri' => ['array'],
            'parametri.*' => ['nullable', 'numeric', 'min:0'],
            'pret_unitar' => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ]);
        $licitatie->update([
            'pret' => ['parametri' => $data['parametri'] ?? []],
            'pret_unitar' => isset($data['pret_unitar']) ? round((float) $data['pret_unitar'], 2) : null,
            'status' => $this->statusDupaModificare($licitatie),
        ]);

        return back()->with('success', 'Prețul a fost salvat.');
    }

    /** Calcul instant pentru calculatorul din pagină (fără salvare). */
    public function calculeaza(Request $r, Tender $licitatie, CalculatorPret $calc, ValoriSablon $valori): array
    {
        $c = $valori->cifre($licitatie);
        $pret = $r->input('pret_unitar');

        return $calc->calculeaza((array) $r->input('parametri', []), $c['plafon_orar'], $pret !== null && $pret !== '' ? (float) $pret : null);
    }

    /** Verificările pe date, fără generare (pentru afișare înainte de pasul 5). */
    public function verifica(Tender $licitatie, Verificari $v): array
    {
        return $v->peDate($licitatie);
    }

    public function genereaza(Tender $licitatie): RedirectResponse
    {
        if (! $licitatie->fisa) {
            return back()->withErrors(['genereaza' => 'Fișa procedurii nu e completă încă.']);
        }
        $licitatie->update(['etapa_lucru' => 'Pregătesc generarea pachetului…', 'eroare' => null]);
        GenereazaPachet::dispatch($licitatie);

        return back();
    }

    /** Aprobarea simplă: regenerează pachetul cu numele aprobatorului și îl marchează „Validată”. */
    public function aproba(Request $r, Tender $licitatie): RedirectResponse
    {
        if ($licitatie->status !== 'de_aprobat') {
            return back()->withErrors(['aprobare' => 'Se pot aproba doar pachetele „De aprobat” (generate, fără erori blocante).']);
        }
        $licitatie->update(['etapa_lucru' => 'Validez pachetul…']);
        GenereazaPachet::dispatch($licitatie, $r->user()->id);

        return back();
    }

    public function respinge(Request $r, Tender $licitatie): RedirectResponse
    {
        $data = $r->validate(['comentariu' => ['required', 'string', 'max:2000']]);
        $licitatie->update(['status' => 'ciorna', 'comentariu_respingere' => $data['comentariu'], 'aprobat_de' => null, 'aprobat_la' => null]);

        return back()->with('success', 'Pachetul a fost respins și s-a întors la ciornă.');
    }

    public function descarca(Tender $licitatie): StreamedResponse
    {
        abort_unless($licitatie->pachet_path, 404);

        return Storage::disk(config('ofertare.storage_disk'))->download($licitatie->pachet_path, basename($licitatie->pachet_path));
    }

    public function destroy(Tender $licitatie): RedirectResponse
    {
        Storage::disk(config('ofertare.storage_disk'))->deleteDirectory('licitatii/'.$licitatie->id);
        Storage::disk(config('ofertare.storage_disk'))->deleteDirectory('pachete/'.$licitatie->id);
        $licitatie->delete();

        return to_route('licitatii.index');
    }

    /** Orice modificare după generare invalidează pachetul: se regenerează. */
    private function statusDupaModificare(Tender $t): string
    {
        if (in_array($t->status, ['de_aprobat', 'validata'], true)) {
            $t->aprobat_de = null;
            $t->aprobat_la = null;

            return 'ciorna';
        }

        return $t->status;
    }
}
