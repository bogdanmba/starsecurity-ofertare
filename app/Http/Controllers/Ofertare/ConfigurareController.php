<?php

namespace App\Http\Controllers\Ofertare;

use App\Http\Controllers\Controller;
use App\Models\CampPropriu;
use App\Models\EtichetaExtragere;
use App\Models\RegulaVerificare;
use App\Models\TemplateSet;
use App\Models\TextBlock;
use App\Services\Ofertare\Campuri;
use App\Services\Ofertare\ExtractorAI;
use App\Services\Ofertare\Setari;
use App\Services\Ofertare\Verificari;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Tot ce poate parametra firma singură: setări, bibliotecă de texte, câmpuri, extragere, verificări. */
class ConfigurareController extends Controller
{
    // ---------- Setări ----------

    public function setari(): Response
    {
        $implicite = require config_path('ofertare.php');
        $grupuri = [];
        foreach (Setari::DEFINITII as $cheie => [$grup, $eticheta, $unitate, $tip]) {
            $grupuri[$grup][] = [
                'cheie' => $cheie, 'eticheta' => $eticheta, 'unitate' => $unitate, 'tip' => $tip,
                'valoare' => Setari::valoare($cheie), 'implicit' => data_get($implicite, $cheie),
            ];
        }

        return Inertia::render('configurare/Setari', [
            'grupuri' => $grupuri,
            'campuri' => Campuri::descrieri(),
        ]);
    }

    public function salveazaSetari(Request $r): RedirectResponse
    {
        // Cheile conțin puncte („legal.salariu_minim”), deci le validăm direct, nu prin reguli Laravel.
        $valori = (array) $r->input('valori', []);
        $erori = [];
        foreach ($valori as $cheie => $v) {
            $def = Setari::DEFINITII[$cheie] ?? null;
            if (! $def) {
                unset($valori[$cheie]);

                continue;
            }
            [, $eticheta, , $tip] = $def;
            if ($tip === 'numar' && $v !== null && $v !== '' && (! is_numeric($v) || $v < 0 || $v > 1000000)) {
                $erori["valori.$cheie"] = "$eticheta: trebuie să fie un număr pozitiv.";
            }
            if ($tip === 'lista') {
                $valori[$cheie] = array_values(array_intersect((array) $v, array_keys(Campuri::toate())));
            }
            if ($tip === 'lista_text') {
                $linii = is_array($v) ? $v : preg_split('/\R/u', (string) $v);
                $valori[$cheie] = array_slice(array_values(array_filter(array_map(fn ($l) => mb_substr(trim((string) $l), 0, 200), $linii), 'strlen')), 0, 50);
                if ($cheie === 'radar.domenii' && collect($valori[$cheie])->contains(fn ($l) => ! preg_match('/^\d+/', $l))) {
                    $erori["valori.$cheie"] = "$eticheta: fiecare rând trebuie să înceapă cu id-ul domeniului (ex. 33).";
                }
            }
            if ($tip === 'text' && mb_strlen((string) $v) > 500) {
                $erori["valori.$cheie"] = "$eticheta: prea lung.";
            }
        }
        if ($erori) {
            return back()->withErrors($erori);
        }
        Setari::salveaza($valori);

        return back()->with('success', 'Setările au fost salvate.');
    }

    // ---------- Biblioteca de texte ----------

    public function biblioteca(): Response
    {
        return Inertia::render('configurare/Biblioteca', [
            'texte' => TextBlock::query()->orderBy('categorie')->orderBy('ordine')->orderBy('id')->get(),
            'categorii' => TextBlock::CATEGORII,
            'campuri' => array_keys(Campuri::toate()),
        ]);
    }

    public function salveazaText(Request $r, ?TextBlock $text = null): RedirectResponse
    {
        $data = $r->validate([
            'categorie' => ['required', Rule::in(array_keys(TextBlock::CATEGORII))],
            'titlu' => ['required', 'string', 'max:255'],
            'continut' => ['required', 'string', 'max:10000'],
            'ordine' => ['nullable', 'integer', 'min:0'],
        ]);
        $data['ordine'] ??= 0;
        $text?->exists ? $text->update($data) : TextBlock::create($data);

        return back()->with('success', 'Textul a fost salvat în bibliotecă.');
    }

    public function stergeText(TextBlock $text): RedirectResponse
    {
        $text->delete();

        return back();
    }

    // ---------- Câmpuri proprii și etichete de extragere ----------

    public function campuri(): Response
    {
        return Inertia::render('configurare/Campuri', [
            'predefinite' => collect(Campuri::toate())->filter(fn ($c) => ! $c['propriu'])
                ->map(fn ($c, $k) => ['cheie' => $k, 'descriere' => $c['descriere'], 'tip' => $c['tip']])->values(),
            'proprii' => Campuri::proprii(),
            'etichete' => EtichetaExtragere::query()->orderBy('id')->get(['id', 'camp', 'eticheta']),
            'tipuri' => CampPropriu::TIPURI,
            'critice' => config('ofertare.campuri_critice'),
        ]);
    }

    public function salveazaCamp(Request $r, ?CampPropriu $camp = null): RedirectResponse
    {
        $data = $r->validate([
            'cheie' => ['required', 'string', 'max:41', Rule::unique('campuri_proprii', 'cheie')->ignore($camp?->id)],
            'eticheta' => ['required', 'string', 'max:255'],
            'descriere' => ['nullable', 'string', 'max:1000'],
            'tip' => ['required', Rule::in(array_keys(CampPropriu::TIPURI))],
            'critic' => ['boolean'],
            'valoare_implicita' => ['nullable', 'string', 'max:1000'],
        ]);
        $data['cheie'] = strtolower($data['cheie']);
        if (! Campuri::cheieValida($data['cheie']) || (array_key_exists($data['cheie'], ExtractorAI::CAMPURI))) {
            return back()->withErrors(['cheie' => 'Cheia: litere mici, cifre și _, începe cu o literă, nu începe cu firma_, rand_ sau bloc_ și nu e un câmp predefinit.']);
        }
        $vechi = $camp?->cheie;
        $camp?->exists ? $camp->update($data) : $camp = CampPropriu::create($data);
        $this->marcheazaCritic($data['cheie'], (bool) ($data['critic'] ?? false), $vechi);

        return back()->with('success', 'Câmpul a fost salvat. Îl poți folosi în șabloane ca ${'.$data['cheie'].'}.');
    }

    public function stergeCamp(CampPropriu $camp): RedirectResponse
    {
        $this->marcheazaCritic($camp->cheie, false);
        EtichetaExtragere::query()->where('camp', $camp->cheie)->delete();
        $camp->delete();

        return back();
    }

    private function marcheazaCritic(string $cheie, bool $critic, ?string $vechi = null): void
    {
        $lista = array_values(array_diff(config('ofertare.campuri_critice'), array_filter([$cheie, $vechi])));
        if ($critic) {
            $lista[] = $cheie;
        }
        Setari::salveaza(['campuri_critice' => $lista]);
    }

    public function adaugaEticheta(Request $r): RedirectResponse
    {
        $data = $r->validate([
            'camp' => ['required', Rule::in(array_keys(Campuri::toate()))],
            'eticheta' => ['required', 'string', 'min:3', 'max:200'],
        ]);
        EtichetaExtragere::create($data);

        return back()->with('success', 'Eticheta a fost adăugată. Se folosește la următoarea extragere fără AI.');
    }

    public function stergeEticheta(EtichetaExtragere $eticheta): RedirectResponse
    {
        $eticheta->delete();

        return back();
    }

    // ---------- Verificări proprii ----------

    public function verificari(): Response
    {
        return Inertia::render('configurare/Verificari', [
            'reguli' => RegulaVerificare::query()->orderBy('id')->get(),
            'operatori' => RegulaVerificare::OPERATORI,
            'campuri' => array_merge(Campuri::descrieri(), Verificari::CAMPURI_CALCULATE),
            'seturi' => TemplateSet::query()->orderBy('nume')->get(['id', 'nume']),
        ]);
    }

    public function salveazaRegula(Request $r, ?RegulaVerificare $regula = null): RedirectResponse
    {
        $data = $r->validate([
            'camp' => ['required', Rule::in(array_keys(array_merge(Campuri::toate(), Verificari::CAMPURI_CALCULATE)))],
            'operator' => ['required', Rule::in(array_keys(RegulaVerificare::OPERATORI))],
            'valoare' => ['nullable', 'string', 'max:255'],
            'nivel' => ['required', Rule::in(['blocant', 'avertisment'])],
            'mesaj' => ['required', 'string', 'max:255'],
            'template_set_id' => ['nullable', 'exists:template_sets,id'],
            'activ' => ['boolean'],
        ]);
        $data['activ'] ??= true;
        $regula?->exists ? $regula->update($data) : RegulaVerificare::create($data);

        return back()->with('success', 'Verificarea a fost salvată. Se aplică la următoarea generare.');
    }

    public function stergeRegula(RegulaVerificare $regula): RedirectResponse
    {
        $regula->delete();

        return back();
    }
}
