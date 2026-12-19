<?php

use App\Models\Tender;
use App\Models\User;
use Database\Seeders\OfertareSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    config(['inertia.testing.page_paths' => [resource_path('js/pages')]]);
    config(['ofertare.teste.directoare' => ['sintetice' => base_path('tests/sintetice')]]);
    config(['ofertare.anthropic.api_key' => null, 'ofertare.anthropic.fake' => false]);
    $this->seed(OfertareSeeder::class);
    $this->actingAs(User::factory()->create());
});

it('listează seturile de test', function () {
    $this->get(route('teste.index'))->assertOk()->assertInertia(fn ($p) => $p->component('teste/Index')
        ->has('seturi', count(glob(base_path('tests/sintetice/*/asteptat.json'))))
        ->where('seturi.0.cheie', 'sintetice/00_model_pitesti'));
});

it('importă un set ca licitație de test, cu scorul în listă și în fișă', function () {
    $r = $this->postJson(route('teste.importa'), ['cheie' => 'sintetice/01_licitatie_deschisa_L98_pdf'])->assertOk();
    expect($r->json('corecte'))->toBe($r->json('total'))->and($r->json('total'))->toBe(17);

    $t = Tender::findOrFail($r->json('id'));
    expect($t->titlu)->toStartWith('TEST · ')->and($t->test_set)->toBe('sintetice/01_licitatie_deschisa_L98_pdf');

    $this->get(route('licitatii.index'))->assertInertia(fn ($p) => $p->where('licitatii.0.test.corecte', 17));
    $this->get(route('licitatii.show', $t))->assertInertia(fn ($p) => $p->where('licitatie.test.campuri.cpv.ok', true));

    // un import repetat înlocuiește licitația de test
    $this->postJson(route('teste.importa'), ['cheie' => 'sintetice/01_licitatie_deschisa_L98_pdf'])->assertOk();
    expect(Tender::where('test_set', 'sintetice/01_licitatie_deschisa_L98_pdf')->count())->toBe(1);
});

it('refuză un set inexistent', function () {
    $this->postJson(route('teste.importa'), ['cheie' => 'sintetice/../../etc'])->assertStatus(422);
});

it('arată starea importului: progresul cât rulează, scorul la final', function () {
    $r = $this->postJson(route('teste.importa'), ['cheie' => 'sintetice/01_licitatie_deschisa_L98_pdf'])->assertOk();
    expect($r->json('gata'))->toBeTrue();
    $t = Tender::findOrFail($r->json('id'));
    $this->getJson(route('teste.stare', $t))->assertOk()->assertJson(['gata' => true, 'corecte' => 17]);

    $t->update(['status' => 'extragere', 'etapa_lucru' => 'Documentul 1 din 2 („x.pdf”): citesc textul…']);
    $this->getJson(route('teste.stare', $t))->assertOk()
        ->assertJson(['gata' => false, 'etapa_lucru' => 'Documentul 1 din 2 („x.pdf”): citesc textul…'])
        ->assertJsonMissing(['corecte' => 17]);
});
