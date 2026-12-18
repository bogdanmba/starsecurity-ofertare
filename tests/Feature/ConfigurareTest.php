<?php

use App\Models\RegulaVerificare;
use App\Models\Setare;
use App\Models\TemplateSet;
use App\Models\Tender;
use App\Models\TextBlock;
use App\Models\User;
use App\Services\Ofertare\CalculatorPret;
use App\Services\Ofertare\Setari;
use App\Services\Ofertare\Verificari;
use Database\Seeders\OfertareSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config(['ofertare.anthropic.fake' => false, 'ofertare.anthropic.api_key' => null]);
    config(['inertia.testing.page_paths' => [resource_path('js/pages')]]);
    Storage::fake('local');
    $this->seed(OfertareSeeder::class);
    $this->actingAs(User::factory()->create());
});

function licitatiePitesti($test): Tender
{
    $fisiere = collect(['00_Ghid_Completare_Depunere.pdf', '01_Propunere_Tehnica.pdf', '03_Propunere_Financiara.pdf'])
        ->map(fn ($f) => new UploadedFile(base_path("tests/fixtures/$f"), $f, 'application/pdf', null, true))->all();
    $test->post(route('licitatii.store'), ['template_set_id' => TemplateSet::first()->id, 'fisiere' => $fisiere])->assertRedirect();

    return Tender::latest('id')->firstOrFail();
}

it('afișează toate paginile de configurare', function (string $ruta, string $pagina) {
    $this->get(route($ruta))->assertOk()->assertInertia(fn ($p) => $p->component($pagina));
})->with([
    ['configurare.setari', 'configurare/Setari'],
    ['configurare.biblioteca', 'configurare/Biblioteca'],
    ['configurare.campuri', 'configurare/Campuri'],
    ['configurare.verificari', 'configurare/Verificari'],
    ['sabloane.index', 'sabloane/Index'],
]);

it('setările salvate din interfață schimbă calculul și verificările', function () {
    $this->put(route('configurare.setari.update'), ['valori' => [
        'legal.salariu_minim' => 5000, 'cost_paza.echipament_ora' => 1.5, 'praguri.termen_ore' => 72,
        'campuri_critice' => ['procedura_nr', 'valoare_estimata'],
    ]])->assertSessionHasNoErrors();

    Setari::aplica();
    $p = app(CalculatorPret::class)->parametriImpliciti();
    expect((float) $p['salariu_minim'])->toBe(5000.0)
        ->and((float) $p['echipament_ora'])->toBe(1.5)
        ->and(config('ofertare.praguri.termen_ore'))->toEqual(72)
        ->and(config('ofertare.campuri_critice'))->toBe(['procedura_nr', 'valoare_estimata']);

    // revenirea la valoarea implicită șterge suprascrierea
    $this->put(route('configurare.setari.update'), ['valori' => ['legal.salariu_minim' => 4325]]);
    expect(Setare::find('legal.salariu_minim'))->toBeNull();
});

it('respinge setări invalide', function () {
    $this->put(route('configurare.setari.update'), ['valori' => ['legal.cam_pct' => 'abc']])->assertSessionHasErrors();
});

it('câmp propriu cu etichetă: se extrage fără AI și ajunge în fișă', function () {
    $this->post(route('configurare.campuri.store'), [
        'cheie' => 'nr_garantie_pct', 'eticheta' => 'Procent garanție', 'tip' => 'numar', 'critic' => true,
    ])->assertSessionHasNoErrors();
    $this->post(route('configurare.etichete.store'), ['camp' => 'nr_garantie_pct', 'eticheta' => 'Garanție de bună execuție'])->assertSessionHasNoErrors();
    // etichetă proprie și pentru un câmp predefinit
    $this->post(route('configurare.etichete.store'), ['camp' => 'durata_luni', 'eticheta' => 'Durată contract'])->assertSessionHasNoErrors();

    $t = licitatiePitesti($this);
    expect($t->field('nr_garantie_pct'))->toBe('10')
        ->and($t->fisa['nr_garantie_pct']['quote'])->toContain('bună execuție')
        ->and($t->field('durata_luni'))->toBe('12')
        ->and(config('ofertare.campuri_critice'))->toContain('nr_garantie_pct');
});

it('refuză chei de câmp care ar strica șabloanele', function (string $cheie) {
    $this->post(route('configurare.campuri.store'), ['cheie' => $cheie, 'eticheta' => 'X', 'tip' => 'text'])->assertSessionHasErrors('cheie');
})->with(['firma_x', 'rand_y', '1abc', 'procedura_nr', 'cu spatii']);

it('verificarea proprie se raportează când regula nu e respectată', function () {
    RegulaVerificare::create(['camp' => 'valabilitate_oferta_zile', 'operator' => '>=', 'valoare' => '150', 'nivel' => 'blocant', 'mesaj' => 'Valabilitate sub 150 zile']);
    RegulaVerificare::create(['camp' => 'valabilitate_oferta_zile', 'operator' => '>=', 'valoare' => '90', 'nivel' => 'blocant', 'mesaj' => 'Valabilitate sub 90 zile']);
    RegulaVerificare::create(['camp' => 'pret_unitar', 'operator' => 'lipsa', 'nivel' => 'avertisment', 'mesaj' => 'Fără preț', 'activ' => false]);
    $t = licitatiePitesti($this);

    $v = collect($this->getJson(route('licitatii.verifica', $t))->json())->pluck('titlu');
    expect($v)->toContain('Valabilitate sub 150 zile')
        ->not->toContain('Valabilitate sub 90 zile')
        ->not->toContain('Fără preț');
});

it('operatorii verificărilor proprii', function (string $op, mixed $val, string $prag, bool $incalca) {
    expect(app(Verificari::class)->incalca($op, $val, $prag))->toBe($incalca);
})->with([
    ['lipsa', null, '', true], ['lipsa', 'x', '', false],
    ['>=', '120', '90', false], ['>=', '60', '90', true], ['<=', '29,95', '29,93', true],
    ['contine', 'Prețul cel mai scăzut', 'cel mai scăzut', false], ['contine', 'Calitate-preț', 'cel mai scăzut', true],
    ['=', 'Legea nr. 99/2016', 'legea nr. 99/2016', false],
    ['zile_pana_la', now()->addDays(2)->format('d.m.Y'), '5', true], ['zile_pana_la', now()->addDays(20)->format('d.m.Y'), '5', false],
]);

it('biblioteca: textele vin în licitație cu câmpurile completate', function () {
    $t = licitatiePitesti($this);
    $this->get(route('licitatii.show', $t))->assertInertia(fn ($p) => $p->where('biblioteca.normare.0.text', fn ($x) => str_contains($x, '17.520 ore pentru 2 posturi')));
});

it('blochează pachetul cu spații necompletate din textele bibliotecii', function () {
    $t = licitatiePitesti($this);
    $t->update(['continut' => array_merge($t->continut, ['amplasament' => 'Obiectivul este situat la [adresa].'])]);
    $v = collect($this->getJson(route('licitatii.verifica', $t))->json());
    // verificarea pe texte rulează la generare (pe documente); o simulăm direct
    $r = app(Verificari::class)->peDocumente($t->fresh(), [], '');
    expect(collect($r)->firstWhere('cod', 'spatii_text')['nivel'])->toBe('blocant');
});

it('CRUD bibliotecă de texte', function () {
    $this->post(route('configurare.biblioteca.store'), ['categorie' => 'consemn', 'titlu' => 'Post nou', 'continut' => 'Text {obiectiv_denumire}'])->assertSessionHasNoErrors();
    $b = TextBlock::where('titlu', 'Post nou')->firstOrFail();
    $this->put(route('configurare.biblioteca.update', $b), ['categorie' => 'consemn', 'titlu' => 'Post modificat', 'continut' => 'X'])->assertSessionHasNoErrors();
    expect($b->fresh()->titlu)->toBe('Post modificat');
    $this->delete(route('configurare.biblioteca.destroy', $b));
    expect(TextBlock::find($b->id))->toBeNull();
});

it('tip de ofertă nou, copiat, cu document propriu și documente ale firmei configurabile', function () {
    $sursa = TemplateSet::first();
    $this->post(route('sabloane.store'), ['nume' => 'Monitorizare – licitație', 'copiaza_din' => $sursa->id])->assertSessionHasNoErrors();
    $set = TemplateSet::where('nume', 'Monitorizare – licitație')->firstOrFail();
    expect($set->files)->toHaveCount(10)
        ->and($set->files->firstWhere('ordine', 2)->conditie)->toBe('garantie_participare');
    foreach ($set->files as $f) {
        Storage::disk('local')->assertExists($f->path);
    }

    $docx = new UploadedFile(database_path('seeders/sabloane/paza-umana/04_Formular_4_Acceptare_conditii_contractuale.docx'), 'f7.docx', null, null, true);
    $this->post(route('sabloane.fisiere.store', $set), ['fisier' => $docx, 'document' => 'Formular 7 – test', 'ordine' => 7, 'sectiune_seap' => 'Documente de calificare'])->assertSessionHasNoErrors();
    $this->post(route('sabloane.fisiere.store', $set), ['fisier' => $docx, 'document' => 'Dublură', 'ordine' => 7])->assertSessionHasErrors('ordine');
    expect($set->fresh()->files)->toHaveCount(11);

    $this->put(route('sabloane.update', $set), ['nume' => 'Monitorizare', 'documente_firma' => [['document' => 'Doar DUAE', 'sectiune' => 'DUAE']]])->assertSessionHasNoErrors();
    expect($set->fresh()->documenteFirma())->toBe([['document' => 'Doar DUAE', 'sectiune' => 'DUAE']]);

    $this->delete(route('sabloane.destroy', $set))->assertSessionHasNoErrors();
    expect(TemplateSet::find($set->id))->toBeNull();
});

it('nu șterge un tip de ofertă folosit de licitații', function () {
    licitatiePitesti($this);
    $this->delete(route('sabloane.destroy', TemplateSet::first()))->assertSessionHasErrors('set');
});
