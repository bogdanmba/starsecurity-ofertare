<?php

use App\Models\CompanyDocument;
use App\Models\CompanyProfile;
use App\Models\ExperienceContract;
use App\Models\Setare;
use App\Models\TemplateSet;
use App\Models\Tender;
use App\Models\User;
use App\Services\Ofertare\Format;
use App\Services\Ofertare\GeneratorPachet;
use Database\Seeders\OfertareSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config(['ofertare.anthropic.fake' => true]);
    Storage::fake('local');
    $this->seed(OfertareSeeder::class);
    $this->user = User::factory()->create();
});

function incarcaPitesti($test): Tender
{
    $fisiere = collect(['00_Ghid_Completare_Depunere.pdf', '01_Propunere_Tehnica.pdf', '03_Propunere_Financiara.pdf'])
        ->map(fn ($f) => new UploadedFile(base_path("tests/fixtures/$f"), $f, 'application/pdf', null, true))->all();
    $test->actingAs($test->user)->post(route('licitatii.store'), [
        'template_set_id' => TemplateSet::first()->id,
        'fisiere' => $fisiere,
    ])->assertRedirect();

    return Tender::firstOrFail();
}

function completeazaFirma(): void
{
    CompanyProfile::current()->update([
        'sediu' => 'TEST Sediu', 'reprezentant' => 'TEST Reprezentant', 'iban' => 'RO49AAAA1B31007593840000',
        'banca' => 'TEST Banca', 'email' => 'test@example.com', 'telefon' => '0700000000',
        'licenta_igpr' => 'TEST 1/2006', 'licenta_ancom' => 'TEST 2/2010', 'persoane_decizie' => 'TEST',
    ]);
    ExperienceContract::create(['obiect' => 'Servicii de pază', 'beneficiar' => 'TEST', 'contract_nr' => '1/2025', 'valoare' => 100000, 'perioada' => '2025']);
    foreach (['onrc', 'igpr', 'rof_dispecerat'] as $tip) {
        CompanyDocument::create(['tip' => $tip, 'denumire' => $tip, 'emis_la' => now(), 'expira_la' => now()->addYears(2)]);
    }
}

it('extrage fișa procedurii cu sursa fiecărei valori', function () {
    $t = incarcaPitesti($this);
    expect($t->status)->toBe('ciorna')
        ->and($t->files)->toHaveCount(3)
        ->and($t->files->first()->pagini)->toBeGreaterThan(0)
        ->and($t->field('procedura_nr'))->toBe('RO11054545_2026_PAAPD1584008 (15/2026)')
        ->and($t->fisa['valoare_estimata']['page'])->toBe(1)
        ->and($t->fisa['valoare_estimata']['confirmed'])->toBeFalse()
        ->and($t->continut['consemne'])->toHaveCount(2)
        ->and($t->titlu)->toBe('Servicii de Pază Depoul CF Pitești');

    $this->get(route('licitatii.show', $t))->assertOk();
});

it('blochează pachetul cât timp valorile critice nu sunt confirmate și prețul lipsește', function () {
    $t = incarcaPitesti($this);
    $v = collect($this->getJson(route('licitatii.verifica', $t))->json())->keyBy('cod');
    expect($v['neconfirmate']['nivel'])->toBe('blocant')
        ->and($v['pret_lipsa']['nivel'])->toBe('blocant');
});

it('respinge prețul peste plafon și sub costul minim legal', function () {
    $t = incarcaPitesti($this);
    $this->put(route('licitatii.pret', $t), ['pret_unitar' => 30.10])->assertRedirect();
    $v = collect($this->getJson(route('licitatii.verifica', $t))->json())->keyBy('cod');
    expect($v['peste_plafon']['nivel'])->toBe('blocant');

    $this->put(route('licitatii.pret', $t), ['pret_unitar' => 20])->assertRedirect();
    $v = collect($this->getJson(route('licitatii.verifica', $t))->json())->keyBy('cod');
    expect($v['sub_minim']['nivel'])->toBe('blocant')
        ->and($v['peste_plafon']['nivel'])->toBe('ok');
});

it('generează un pachet complet fără erori blocante când datele sunt complete', function () {
    completeazaFirma();
    $t = incarcaPitesti($this);

    $fisa = collect($t->fisa)->map(fn ($c) => ['value' => $c['value'], 'confirmed' => true])->all();
    $fisa['termen_depunere']['value'] = now('Europe/Bucharest')->addDays(10)->format('d.m.Y').' 10:00';
    $this->put(route('licitatii.fisa', $t), ['fisa' => $fisa])->assertRedirect();
    // parametri reali ai firmei, astfel încât costul complet să încapă sub plafon
    $this->put(route('licitatii.pret', $t), ['pret_unitar' => 29.90, 'parametri' => [
        'cota_concediu_inlocuiri_pct' => 0, 'zile_sarbatori_an' => 0, 'echipament_ora' => 0.3, 'dispecerat_ora' => 0.3, 'management_pct' => 1,
    ]])->assertRedirect();

    $this->post(route('licitatii.genereaza', $t))->assertRedirect();
    $t->refresh();

    $blocante = collect($t->verificari)->where('nivel', 'blocant')->pluck('titlu');
    expect($blocante->all())->toBe([])
        ->and($t->status)->toBe('de_aprobat');

    $zip = new ZipArchive;
    $zip->open(Storage::disk('local')->path($t->pachet_path));
    $nume = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i));
    // 10 documente: cu garanție de participare intră și Formularele 1 și 5
    expect($nume->filter(fn ($n) => str_ends_with($n, '.pdf')))->toHaveCount(10)
        ->and($nume->filter(fn ($n) => str_ends_with($n, '.docx')))->toHaveCount(10);

    $f1 = tempnam(sys_get_temp_dir(), 'f').'.docx';
    file_put_contents($f1, $zip->getFromName($nume->first(fn ($n) => str_starts_with($n, 'DOCX_editabile/02_'))));
    $termen = Format::data($t->field('termen_depunere'));
    expect(app(GeneratorPachet::class)->textDocx($f1))->toContain('5.243,00 lei')
        ->toContain($termen->copy()->addDays((int) ($t->field('garantie_valabilitate_zile') ?: $t->field('valabilitate_oferta_zile')))->format('d.m.Y'));

    $financiar = $zip->getFromName($nume->first(fn ($n) => str_starts_with($n, 'DOCX_editabile/03_')));
    $tmp = tempnam(sys_get_temp_dir(), 'f').'.docx';
    file_put_contents($tmp, $financiar);
    $text = app(GeneratorPachet::class)->textDocx($tmp);
    expect($text)->toContain('523.848,00')
        ->toContain('cinci sute douăzeci și trei de mii opt sute patruzeci și opt de lei')
        ->toContain('RO49AAAA1B31007593840000')
        ->not->toContain('${');

    $this->get(route('licitatii.descarca', $t))->assertOk();
});

it('invalidează pachetul generat când se modifică prețul', function () {
    $t = incarcaPitesti($this);
    $t->update(['status' => 'de_aprobat']);
    $this->put(route('licitatii.pret', $t), ['pret_unitar' => 29.5]);
    expect($t->fresh()->status)->toBe('ciorna');
});

it('nu permite accesul fără autentificare', function () {
    $this->get(route('licitatii.index'))->assertRedirect(route('login'));
});

it('păstrează IBAN-ul criptat în baza de date', function () {
    $this->actingAs($this->user)->put(route('profil.update'), [
        'denumire' => 'X', 'cui' => 'RO1', 'iban' => 'RO49AAAA1B31007593840000',
    ])->assertSessionHasNoErrors();
    $brut = DB::table('company_profiles')->value('iban');
    expect($brut)->not->toContain('RO49')
        ->and(CompanyProfile::current()->iban)->toBe('RO49AAAA1B31007593840000');
});

it('fără cheie API extrage datele prin reguli, cu sursa, și cere completarea textelor', function () {
    config(['ofertare.anthropic.fake' => false, 'ofertare.anthropic.api_key' => null]);
    $t = incarcaPitesti($this);

    expect($t->continut['metoda'])->toBe('reguli')
        ->and($t->field('procedura_nr'))->toBe('RO11054545_2026_PAAPD1584008')
        ->and($t->field('anunt_nr'))->toStartWith('CN1094326')
        ->and($t->field('cpv'))->toBe('79713000-5')
        ->and((float) $t->field('valoare_estimata'))->toBe(524374.0)
        ->and((float) $t->field('garantie_participare'))->toBe(5243.0)
        ->and($t->field('lege_principala'))->toBe('Legea nr. 99/2016')
        ->and($t->field('valabilitate_oferta_zile'))->toBe('120')
        ->and($t->fisa['procedura_nr']['page'])->toBeInt()
        ->and($t->fisa['procedura_nr']['quote'])->toContain('RO11054545');

    $v = collect($this->getJson(route('licitatii.verifica', $t))->json())->keyBy('cod');
    expect($v['texte']['nivel'])->toBe('blocant');
});

it('aprobarea validează pachetul și o modificare ulterioară îl readuce la ciornă', function () {
    completeazaFirma();
    $t = incarcaPitesti($this);
    $fisa = collect($t->fisa)->map(fn ($c) => ['value' => $c['value'], 'confirmed' => true])->all();
    $fisa['termen_depunere']['value'] = now('Europe/Bucharest')->addDays(10)->format('d.m.Y').' 10:00';
    $this->put(route('licitatii.fisa', $t), ['fisa' => $fisa]);
    $this->put(route('licitatii.pret', $t), ['pret_unitar' => 29.90, 'parametri' => [
        'cota_concediu_inlocuiri_pct' => 0, 'zile_sarbatori_an' => 0, 'echipament_ora' => 0.3, 'dispecerat_ora' => 0.3, 'management_pct' => 1,
    ]]);
    $this->post(route('licitatii.genereaza', $t));
    expect($t->fresh()->status)->toBe('de_aprobat');

    $this->post(route('licitatii.aproba', $t))->assertRedirect();
    $t->refresh();
    expect($t->status)->toBe('validata')
        ->and($t->aprobat_de)->toBe($this->user->id)
        ->and($t->pachet_path)->toContain('Oferta_VALIDATA_');

    $zip = new ZipArchive;
    $zip->open(Storage::disk('local')->path($t->pachet_path));
    $ghid = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i))->first(fn ($n) => str_starts_with($n, 'DOCX_editabile/00_'));
    $tmp = tempnam(sys_get_temp_dir(), 'g').'.docx';
    file_put_contents($tmp, $zip->getFromName($ghid));
    expect(app(GeneratorPachet::class)->textDocx($tmp))->toContain($this->user->name);

    $this->put(route('licitatii.pret', $t), ['pret_unitar' => 29.80]);
    expect($t->fresh()->status)->toBe('ciorna')->and($t->fresh()->aprobat_de)->toBeNull();
});

it('nu aprobă un pachet care nu e „De aprobat”', function () {
    $t = incarcaPitesti($this);
    $this->post(route('licitatii.aproba', $t))->assertSessionHasErrors('aprobare');
});

it('salvează posturile și Formularul 2 editate manual', function () {
    $t = incarcaPitesti($this);
    $this->put(route('licitatii.continut', $t), [
        'amplasament' => 'X', 'normare_text' => 'Y', 'vulnerabilitati' => ['a'], 'obiective' => ['b'], 'consemne' => ['c'],
        'posturi' => [['nume' => 'Postul 1', 'tip' => 'Fix', 'program' => '24/24', 'rol' => 'Acces']],
        'cerinte' => [['cerinta' => 'Intervenție', 'referinta' => 'Cap. IV', 'cheie' => '5 minute', 'capitol' => 'Cap. 7']],
    ])->assertSessionHasNoErrors();
    $c = $t->fresh()->continut;
    expect($c['posturi'][0]['tip'])->toBe('Fix')->and($c['f2_capitole'])->toBe(['Cap. 7'])->and($c['cerinte'][0]['cheie'])->toBe('5 minute');
});

it('Formularele 1 și 5 intră în pachet doar când se cere garanție de participare', function () {
    $set = TemplateSet::first();
    $t = Tender::create(['titlu' => 'x', 'template_set_id' => $set->id,
        'fisa' => ['garantie_participare' => ['value' => null]]]);
    $f1 = $set->files->firstWhere('ordine', 2);
    expect($f1->seAplica($t))->toBeFalse()
        ->and($set->files->firstWhere('ordine', 4)->seAplica($t))->toBeTrue();
    $t->fisa = ['garantie_participare' => ['value' => '5243.00']];
    expect($f1->seAplica($t))->toBeTrue();
});

it('adaugă o singură dată Formularele 1 și 5 într-un set existent', function () {
    $set = TemplateSet::first();
    $set->files()->whereIn('ordine', [2, 5])->delete();
    Setare::query()->where('cheie', 'like', 'seeder.sablon.%')->delete();
    $this->seed(OfertareSeeder::class);
    expect($set->files()->whereIn('ordine', [2, 5])->count())->toBe(2);

    // firma le-a șters: nu le readucem
    $set->files()->whereIn('ordine', [2, 5])->delete();
    $this->seed(OfertareSeeder::class);
    expect($set->files()->whereIn('ordine', [2, 5])->count())->toBe(0)
        ->and($set->files()->count())->toBe(8);
});

it('arată un mesaj clar, cu numele fișierului, când PHP respinge un fișier prea mare', function () {
    // (o cerere de test nu poate simula respingerea de către PHP; se verifică validarea direct)
    $f = new UploadedFile(base_path('tests/fixtures/scanat_2_pagini.pdf'), 'doc atribuire paza.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true);
    $c = new ReflectionClass(App\Http\Controllers\Ofertare\LicitatiiController::class);
    $mesaje = $c->getMethod('mesajeFisiere')->invoke(null);
    $r = Illuminate\Http\Request::create('/', 'POST', [], [], ['fisiere' => [$f]]);
    $nume = $c->getMethod('numeFisiere')->invoke(null, $r);
    $v = Illuminate\Support\Facades\Validator::make(['fisiere' => [$f]], ['fisiere.*' => ['file', 'max:51200']], $mesaje, $nume);

    expect($v->fails())->toBeTrue()
        ->and($v->errors()->first('fisiere.0'))->toContain('„doc atribuire paza.pdf” nu a ajuns la server')->toContain('porneste.bat');
});

it('marchează „expiră curând” doar documentele care expiră în următoarele zile', function () {
    CompanyDocument::create(['tip' => 'onrc', 'denumire' => 'departe', 'expira_la' => now()->addYears(2)]);
    CompanyDocument::create(['tip' => 'igpr', 'denumire' => 'aproape', 'expira_la' => now()->addDays(10)]);
    $docs = collect($this->actingAs(User::factory()->create())->get(route('profil.edit'))->viewData('page')['props']['documente'])->keyBy('denumire');
    expect($docs['departe']['expira_curand'])->toBeFalse()->and($docs['aproape']['expira_curand'])->toBeTrue();
});
