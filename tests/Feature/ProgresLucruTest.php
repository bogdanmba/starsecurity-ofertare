<?php

use App\Jobs\GenereazaPachet;
use App\Models\Tender;
use App\Models\User;
use App\Services\Ofertare\TesteExtragere;
use Database\Seeders\OfertareSeeder;
use Illuminate\Support\Facades\Storage;

// Mesajele de progres („ce se întâmplă acum”) scrise în etapa_lucru în timpul lucrărilor lungi.
beforeEach(function () {
    Storage::fake('local');
    config(['ofertare.teste.directoare' => ['sintetice' => base_path('tests/sintetice')]]);
    config(['ofertare.anthropic.api_key' => null, 'ofertare.anthropic.fake' => false]);
    $this->seed(OfertareSeeder::class);
    $this->actingAs(User::factory()->create());
});

/** Înregistrează fiecare mesaj nou de progres al licitației. */
function urmaresteMesaje(): array
{
    $mesaje = new ArrayObject;
    Tender::updating(function (Tender $t) use ($mesaje) {
        if ($t->isDirty('etapa_lucru') && $t->etapa_lucru) {
            $mesaje[] = $t->etapa_lucru;
        }
    });

    return [$mesaje];
}

it('raportează documentul citit (n din total) și pașii extragerii', function () {
    [$mesaje] = urmaresteMesaje();
    $t = app(TesteExtragere::class)->importa('sintetice/01_licitatie_deschisa_L98_pdf');

    $citire = array_values(array_filter((array) $mesaje, fn ($m) => str_starts_with($m, 'Documentul ')));
    expect($citire)->not->toBeEmpty()
        ->and($citire[0])->toMatch('/^Documentul 1 din \d+ \(„.+”\): /u')
        ->and((array) $mesaje)->toContain('Caut în documente datele licitației (procedură, valoare, ore, termen, garanție)…')
        ->and($t->etapa_lucru)->toBeNull();
});

it('raportează documentul completat (n din total), verificările și arhiva la generare', function () {
    $t = app(TesteExtragere::class)->importa('sintetice/01_licitatie_deschisa_L98_pdf');
    [$mesaje] = urmaresteMesaje();
    GenereazaPachet::dispatchSync($t->fresh());

    $m = (array) $mesaje;
    expect(collect($m)->first(fn ($x) => str_starts_with($x, 'Completez documentul 1 din ')))->not->toBeNull()
        ->and($m)->toContain('Creez arhiva ZIP…')
        ->and(collect($m)->contains(fn ($x) => str_starts_with($x, 'Verific documentele completate')))->toBeTrue()
        ->and($t->fresh()->etapa_lucru)->toBeNull();
});

it('trimite paginii cât durează pasul curent', function () {
    $t = app(TesteExtragere::class)->importa('sintetice/01_licitatie_deschisa_L98_pdf');
    $t->update(['etapa_lucru' => 'Pregătesc generarea pachetului…']);
    $this->travel(30)->seconds();
    config(['inertia.testing.page_paths' => [resource_path('js/pages')]]);
    $this->get(route('licitatii.show', $t))->assertInertia(fn ($p) => $p->where('licitatie.etapa_secunde', fn ($s) => $s >= 30 && $s < 40));
});
