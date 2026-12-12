<?php

use App\Jobs\VerificaRadar;
use App\Models\RadarLicitatie;
use App\Models\RadarVerificare;
use App\Models\TemplateSet;
use App\Models\Tender;
use App\Models\User;
use App\Notifications\LicitatiiNoiRadar;
use App\Services\Radar\Radar;
use App\Services\Radar\SursaLicitatiiPublice;
use Database\Seeders\OfertareSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config(['ofertare.anthropic.fake' => false, 'ofertare.anthropic.api_key' => null]);
    config(['inertia.testing.page_paths' => [resource_path('js/pages')]]);
    config([
        'ofertare.radar.pauza_ms' => 0,
        'ofertare.radar.domenii' => ['33 Pază și protecție'],
        'ofertare.radar.email_alerta' => null,
    ]);
    $this->travelTo(now('Europe/Bucharest')->setDate(2026, 12, 12)->setTime(17, 0));
});

function fixtura(string $f): string
{
    return file_get_contents(base_path("tests/fixtures/radar/$f"));
}

/** Răspunsurile site-ului: lista domeniului și fișele anunțurilor. */
function siteFals(string $lista = 'lista_paza.html'): void
{
    Http::fake([
        '*/lista_ajax.jsp' => Http::response(fixtura($lista)),
        '*/vizualizare_anunt.jsp?ch=7ebfffc604ef5f60ab52d3301748143c' => Http::response(fixtura('detaliu_braila.html')),
        '*/vizualizare_anunt.jsp*' => Http::response(fixtura('detaliu_gorj.html')),
        '*' => Http::response('ok'),
    ]);
}

it('citește lista de anunțuri a site-ului', function () {
    ['anunturi' => $a, 'total' => $total] = SursaLicitatiiPublice::parseazaLista(fixtura('lista_paza.html'));

    expect($total)->toBe(3)->and($a)->toHaveCount(3);
    expect($a[0])->toMatchArray(['cod_extern' => '7ebfffc604ef5f60ab52d3301748143c', 'titlu' => 'Servicii de monitori...',
        'localizare' => 'Timis', 'valoare_estimata' => 72000.0, 'moneda' => 'RON']);
    expect($a[0]['termen_limita']->toDateString())->toBe('2026-12-14');
    expect($a[1]['valoare_estimata'])->toBe(150000000.0);
    expect($a[1]['termen_limita']->toDateString())->toBe('2027-02-01');
    expect($a[2])->not->toHaveKey('valoare_estimata');
});

it('citește fișa unui anunț, cu ora termenului și documentația', function () {
    $d = SursaLicitatiiPublice::parseazaDetalii(fixtura('detaliu_braila.html'));
    expect($d)->toMatchArray(['tip_procedura' => 'Achizitie directa', 'localizare' => 'Braila', 'termen_are_ora' => true,
        'valoare_estimata' => 139635.0, 'documente' => ['Caiet de sarcini paza 2027.pdf']]);
    expect($d['termen_limita']->format('Y-m-d H:i'))->toBe('2026-12-15 14:00');

    $g = SursaLicitatiiPublice::parseazaDetalii(fixtura('detaliu_gorj.html'));
    expect($g['termen_are_ora'])->toBeFalse()->and($g['documente'])->toHaveCount(4)
        ->and($g['tip_procedura'])->toBe('Cerere de oferta');
});

it('verificarea salvează anunțurile noi, ignoră automat lucrările și nu le dublează', function () {
    siteFals();
    $v = app(Radar::class)->verifica();

    expect($v->gasite)->toBe(3)->and($v->noi)->toBe(2)->and($v->ignorate_automat)->toBe(1)->and($v->eroare)->toBeNull();
    expect(RadarLicitatie::count())->toBe(3);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), 'setare_criterii_cautare.jsp') && $r['idp'] == 33);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), 'setare_valori_paginare.jsp') && $r['pg'] == 0);

    $braila = RadarLicitatie::where('cod_extern', '7ebfffc604ef5f60ab52d3301748143c')->first();
    expect($braila->status)->toBe('noua')->and($braila->domeniu)->toBe('Pază și protecție')
        ->and($braila->termen_are_ora)->toBeTrue()
        ->and($braila->termen_limita->timezone('Europe/Bucharest')->format('d.m.Y H:i'))->toBe('15.12.2026 14:00')
        ->and($braila->url)->toContain('vizualizare_anunt.jsp?ch=7ebfffc604ef5f60ab52d3301748143c');
    $lucrari = RadarLicitatie::where('cod_extern', '2515aaa9ce3c9d3a3214e0433971b04c')->first();
    expect($lucrari->status)->toBe('ignorata')->and($lucrari->motiv_ignorare)->toContain('lucrari');
    expect(RadarLicitatie::query()->necitite()->count())->toBe(2);

    // a doua zi, aceleași anunțuri: nimic nou, nicio fișă recitită
    Http::fake(['*/lista_ajax.jsp' => Http::response(fixtura('lista_paza.html')), '*' => Http::response('ok')]);
    $v2 = app(Radar::class)->verifica();
    expect($v2->noi)->toBe(0)->and(RadarLicitatie::count())->toBe(3);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'vizualizare_anunt'));
});

it('trimite alerta pe email când e setată o adresă', function () {
    Notification::fake();
    config(['ofertare.radar.email_alerta' => 'ofertare@starsecurity.ro, director@starsecurity.ro']);
    siteFals();
    app(Radar::class)->verifica();

    Notification::assertSentOnDemand(LicitatiiNoiRadar::class, function ($n, $canale, $notificabil) {
        return count($n->licitatii) === 2 && $notificabil->routes['mail'] === ['ofertare@starsecurity.ro', 'director@starsecurity.ro'];
    });
});

it('notează eroarea când site-ul nu răspunde', function () {
    Http::fake(['*' => Http::response('eroare', 503)]);
    $v = app(Radar::class)->verifica();
    expect($v->eroare)->toContain('Pază și protecție')->and(RadarLicitatie::count())->toBe(0);
});

it('comanda radar:verifica e programată zilnic', function () {
    siteFals();
    $this->artisan('radar:verifica')->expectsOutputToContain('noi: 2')->assertSuccessful();

    $programate = collect(app(Schedule::class)->events())->map(fn ($e) => $e->command);
    expect($programate->contains(fn ($c) => str_contains((string) $c, 'radar:verifica')))->toBeTrue();
});

describe('interfața', function () {
    beforeEach(function () {
        Storage::fake('local');
        $this->seed(OfertareSeeder::class);
        $this->actingAs(User::factory()->create());
        siteFals();
        app(Radar::class)->verifica();
    });

    it('arată alerta în meniu, apoi o marchează văzută la deschiderea Radarului', function () {
        $this->get(route('licitatii.index'))->assertInertia(fn ($p) => $p->where('radar_noi', 2));

        $this->get(route('radar.index'))->assertOk()->assertInertia(fn ($p) => $p
            ->component('radar/Index')
            ->where('numar_noi', 2)
            ->has('licitatii', 2)
            ->where('licitatii.0.termen', '15.12.2026')
            ->where('licitatii.0.noua', true));

        $this->get(route('licitatii.index'))->assertInertia(fn ($p) => $p->where('radar_noi', 0));
        $this->get(route('radar.index'))->assertInertia(fn ($p) => $p->where('numar_noi', 0)->where('licitatii.0.noua', false));
    });

    it('filtrează pe vederi și schimbă statusul', function () {
        $l = RadarLicitatie::where('status', 'noua')->first();
        $this->put(route('radar.update', $l), ['status' => 'urmarita'])->assertRedirect();
        $this->get(route('radar.index', ['vedere' => 'urmarite']))->assertInertia(fn ($p) => $p->has('licitatii', 1));

        $this->put(route('radar.update', $l), ['status' => 'ignorata']);
        $this->get(route('radar.index', ['vedere' => 'ignorate']))->assertInertia(fn ($p) => $p->has('licitatii', 2));
        $this->get(route('radar.index'))->assertInertia(fn ($p) => $p->has('licitatii', 1));
        $this->get(route('radar.index', ['cauta' => 'BRAILA', 'vedere' => 'toate']))->assertInertia(fn ($p) => $p->has('licitatii', 1));

        $this->put(route('radar.update', $l), ['status' => 'preluata'])->assertSessionHasErrors('status');
    });

    it('filtrează după valoarea estimată', function () {
        // după verificare: 139.635 lei (Brăila) și 314.484 lei (Gorj); al treilea e ignorat automat
        RadarLicitatie::where('status', 'noua')->first()->replicate()->fill(['cod_extern' => 'fara-valoare', 'valoare_estimata' => null])->save();

        $this->get(route('radar.index', ['valoare_min' => 200000]))
            ->assertInertia(fn ($p) => $p->has('licitatii', 2)->where('filtre.valoare_min', 200000));
        $this->get(route('radar.index', ['valoare_min' => 200000, 'fara_valoare' => '0']))
            ->assertInertia(fn ($p) => $p->has('licitatii', 1)->where('licitatii.0.valoare', 314484));
        $this->get(route('radar.index', ['valoare_max' => 200000, 'fara_valoare' => '0']))
            ->assertInertia(fn ($p) => $p->has('licitatii', 1)->where('licitatii.0.valoare', 139635));
        $this->get(route('radar.index', ['valoare_min' => 100000, 'valoare_max' => 400000, 'fara_valoare' => '0']))
            ->assertInertia(fn ($p) => $p->has('licitatii', 2));
        $this->get(route('radar.index'))->assertInertia(fn ($p) => $p->has('licitatii', 3));
    });

    it('sortează după oricare coloană, cu valorile lipsă la final', function () {
        RadarLicitatie::where('status', 'noua')->first()->replicate()->fill(['cod_extern' => 'fara-valoare', 'valoare_estimata' => null])->save();

        $this->get(route('radar.index', ['sortare' => 'valoare', 'dir' => 'desc']))->assertInertia(fn ($p) => $p
            ->where('filtre.sortare', 'valoare')->where('filtre.dir', 'desc')
            ->where('licitatii.0.valoare', 314484)->where('licitatii.1.valoare', 139635)->where('licitatii.2.valoare', null));
        $this->get(route('radar.index', ['sortare' => 'valoare']))->assertInertia(fn ($p) => $p
            ->where('licitatii.0.valoare', 139635)->where('licitatii.1.valoare', 314484)->where('licitatii.2.valoare', null));
        $this->get(route('radar.index', ['sortare' => 'titlu']))->assertInertia(fn ($p) => $p
            ->where('licitatii.0.titlu', 'Achizitie servicii d...')->where('licitatii.2.titlu', 'Servicii de paza, pr...'));
        $this->get(route('radar.index', ['sortare' => 'judet', 'dir' => 'desc']))->assertInertia(fn ($p) => $p->where('licitatii.0.localizare', 'Gorj'));
        $this->get(route('radar.index', ['sortare' => 'documente', 'dir' => 'desc']))->assertInertia(fn ($p) => $p->has('licitatii.0.documente', 4));
        $this->get(route('radar.index', ['sortare' => 'procedura']))->assertInertia(fn ($p) => $p->where('licitatii.0.tip_procedura', 'Achizitie directa'));
        $this->get(route('radar.index', ['sortare' => 'altceva']))->assertInertia(fn ($p) => $p->where('filtre.sortare', 'termen'));
    });

    it('filtrează pe fiecare coloană din antet', function () {
        $this->get(route('radar.index'))->assertInertia(fn ($p) => $p->has('licitatii', 2)
            ->where('optiuni.judete', ['Braila', 'Gorj'])->where('optiuni.proceduri', ['Achizitie directa', 'Cerere de oferta']));

        $nr = fn (array $q) => count($this->get(route('radar.index', $q))->viewData('page')['props']['licitatii']);
        expect($nr(['judete' => ['Gorj']]))->toBe(1)
            ->and($nr(['judete' => ['Gorj', 'Braila']]))->toBe(2)
            ->and($nr(['proceduri' => ['Achizitie directa']]))->toBe(1)
            ->and($nr(['titlu' => 'PAZA']))->toBe(1)
            ->and($nr(['titlu' => 'paza', 'judete' => ['Braila']]))->toBe(0)
            ->and($nr(['termen_de' => '2026-12-15', 'termen_pana' => '2026-12-15']))->toBe(2)
            ->and($nr(['termen_pana' => '2026-12-14']))->toBe(0)
            ->and($nr(['publicat_de' => '2026-12-10']))->toBe(2)
            ->and($nr(['publicat_de' => '2026-12-11']))->toBe(0)
            ->and($nr(['documente' => 'cu']))->toBe(2)
            ->and($nr(['documente' => 'fara']))->toBe(0)
            ->and($nr(['termen_de' => 'nu-e-data']))->toBe(2);

        $this->get(route('radar.index', ['judete' => ['Gorj']]))->assertInertia(fn ($p) => $p->where('total_vedere', 2)->where('filtre.judete', ['Gorj']));
    });

    it('„Verifică acum” pune verificarea în coadă', function () {
        Queue::fake();
        $this->post(route('radar.verifica'))->assertRedirect()->assertSessionHas('success');
        Queue::assertPushed(VerificaRadar::class);
    });

    it('„Preia în ofertare” leagă anunțul de licitația creată', function () {
        $l = RadarLicitatie::where('status', 'noua')->first();
        $this->post(route('radar.preia', $l))->assertRedirect(route('licitatii.create', ['radar' => $l->id]));
        $this->get(route('licitatii.create', ['radar' => $l->id]))->assertInertia(fn ($p) => $p->where('radar.id', $l->id));

        $pdf = new UploadedFile(base_path('tests/fixtures/01_Propunere_Tehnica.pdf'), '01_Propunere_Tehnica.pdf', 'application/pdf', null, true);
        $this->post(route('licitatii.store'), ['template_set_id' => TemplateSet::first()->id, 'radar_id' => $l->id, 'fisiere' => [$pdf]])->assertRedirect();

        $t = Tender::latest('id')->first();
        expect($l->fresh())->status->toBe('preluata')->tender_id->toBe($t->id);
        $this->post(route('radar.preia', $l))->assertRedirect(route('licitatii.show', $t));
    });

    it('domeniile și cuvintele excluse se schimbă din Setări', function () {
        $this->put(route('configurare.setari.update'), ['valori' => [
            'radar.domenii' => "33 Pază și protecție\n34 Echipamente de securitate",
            'radar.cuvinte_excluse' => "lucrari\nfurnizare",
        ]])->assertSessionHasNoErrors();
        expect(Radar::domenii())->toBe([['id' => 33, 'denumire' => 'Pază și protecție'], ['id' => 34, 'denumire' => 'Echipamente de securitate']]);
        expect(config('ofertare.radar.cuvinte_excluse'))->toBe(['lucrari', 'furnizare']);

        $this->put(route('configurare.setari.update'), ['valori' => ['radar.domenii' => 'Pază fără id']])
            ->assertSessionHasErrors('valori.radar.domenii');
    });
});

it('ultima verificare apare pe pagină', function () {
    $this->actingAs(User::factory()->create());
    RadarVerificare::create(['pornita_la' => now(), 'terminata_la' => now(), 'gasite' => 21, 'noi' => 3]);
    config(['inertia.testing.page_paths' => [resource_path('js/pages')]]);
    $this->get(route('radar.index'))->assertInertia(fn ($p) => $p->where('ultima_verificare.gasite', 21)->where('ultima_verificare.noi', 3));
});
