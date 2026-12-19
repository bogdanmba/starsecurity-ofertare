<?php

use App\Models\TemplateSet;
use App\Models\Tender;
use App\Models\User;
use App\Services\Ofertare\ExtractorReguli;
use App\Services\Ofertare\ExtractorText;
use Database\Seeders\OfertareSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

// Regresie pentru extragerea fără AI: documentația fictivă din tests/sintetice (generată cu
// tools/genereaza_sintetice.py) și valorile așteptate din asteptat.json.
it('extrage corect câmpurile din documentația sintetică (fără AI)', function () {
    Storage::fake('local');
    $this->seed(OfertareSeeder::class);
    $json = tempnam(sys_get_temp_dir(), 'eval');
    Artisan::call('ofertare:evalueaza', ['director' => base_path('tests/sintetice'), '--json' => $json]);
    $r = json_decode(file_get_contents($json), true);

    foreach ($r['seturi'] as $set) {
        if ($set['scanate']) {
            // fără OCR și fără AI, un document scanat nu se poate citi: trebuie doar semnalat
            expect(ExtractorText::ocrDisponibil())->toBeFalse()->and($set['corecte'])->toBe(0);

            continue;
        }
        expect($set['corecte'])->toBe($set['total'], $set['set'].': '.json_encode(array_filter($set['campuri'], fn ($c) => $c[3] !== 'DA'), JSON_UNESCAPED_UNICODE));
    }
});

it('valorile din clarificări au prioritate și sunt semnalate', function () {
    Storage::fake('local');
    $this->seed(OfertareSeeder::class);
    config(['ofertare.anthropic.fake' => false, 'ofertare.anthropic.api_key' => null]);
    $this->actingAs(User::factory()->create());
    $dir = base_path('tests/sintetice/05_clarificari_modifica_valori');
    $fisiere = collect(glob("$dir/*.pdf"))->map(fn ($f) => new UploadedFile($f, basename($f), 'application/pdf', null, true))->all();
    $this->post(route('licitatii.store'), ['template_set_id' => TemplateSet::first()->id, 'fisiere' => $fisiere]);
    $t = Tender::latest('id')->first();

    expect((float) $t->field('valoare_estimata'))->toBe(331272.0)
        ->and($t->fisa['valoare_estimata']['doc'])->toContain('clarificari')
        ->and(implode(' ', $t->continut['observatii']))->toContain('Luate din clarificări');
});

it('citește prin OCR un PDF scanat și reține rezultatul', function () {
    if (! ExtractorText::ocrDisponibil()) {
        $this->markTestSkipped('Tesseract sau pdftoppm lipsesc');
    }
    $pdf = collect(glob(base_path('tests/sintetice/07_document_scanat/*.pdf')))->first();
    $r = app(ExtractorText::class)->extrage($pdf);

    expect($r['scanat'])->toBeTrue()
        ->and($r['ocr'])->toBeTrue()
        ->and($r['text'])->toContain('RO36363636_2026_PAAPD1607007')
        ->and(glob(storage_path('app/cache-ocr/'.sha1_file($pdf).'-*.txt')))->not->toBeEmpty();
});

it('nu ia pragurile din textul legal drept valoare estimată sau durată', function () {
    $this->seed(OfertareSeeder::class);
    $t = Tender::create(['titlu' => 'x', 'template_set_id' => TemplateSet::value('id')]);
    $t->files()->create(['nume_original' => 'Fisa de date.pdf', 'path' => 'x', 'pagini' => 1, 'text' => "achizițiile a căror valoare estimată este mai mică sau egală cu 40.000.000 lei fără TVA\n"
        ."forța majoră care durează o perioadă mai mare de 6 luni\n"
        ."Valoarea estimată a achiziției este de 1.141.200 lei fără TVA.\n"
        .'Durata prestării serviciilor: 1 ianuarie – 31 decembrie 2027']);
    $c = app(ExtractorReguli::class)->extrage($t->load('files'))['campuri'];

    expect((float) $c['valoare_estimata']['value'])->toBe(1141200.0)
        ->and($c['durata_luni']['value'])->toBe('12');
});

it('numără corect paginile unui PDF scanat și face OCR pe fiecare', function () {
    $r = app(ExtractorText::class)->extrage(base_path('tests/fixtures/scanat_2_pagini.pdf'));

    expect($r['pagini'])->toBe(2)->and($r['scanat'])->toBeTrue();
    if (ExtractorText::ocrDisponibil()) {
        $pagini = explode("\f", $r['text']);
        expect($pagini)->toHaveCount(2)
            ->and($pagini[0])->toContain('RO36363636_2026_PAAPD1607007')
            ->and($pagini[1])->toContain('RO36363636_2026_PAAPD1607007');
    }
});

it('citește posturile scrise în litere și orele pe an pe post (caietul Depoul CF Pitești)', function () {
    $this->seed(OfertareSeeder::class);
    $t = Tender::create(['titlu' => 'x', 'template_set_id' => TemplateSet::value('id')]);
    $t->files()->create(['nume_original' => 'Caiet sarcini.pdf', 'path' => 'x', 'pagini' => 1, 'text' => "Cod CPV 79713000-s\nPrestatia se va derulara pe o perioada de 12 luni.\n"
        ."Paza depoului CF Pitesti se va asigura prin doua posturi astfel:\n"
        ."- un post fix cu un agent pe tura, la program permanent 24 ore/zi, (8760 ore /an)\n"
        .'- sa detina echipaj mobil de intreventie si sa se deplaseze in max. 5 ninute, de la avizarea agentului']);
    $c = app(ExtractorReguli::class)->extrage($t->load('files'))['campuri'];

    expect($c['nr_posturi']['value'])->toBe('2')
        ->and($c['ore_total']['value'])->toBe('17520')
        ->and($c['cpv']['value'])->toBe('79713000-5')
        ->and($c['interventie_minute']['value'])->toBe('5');
});

it('ia obiectul și autoritatea din fișa de date SEAP, nu dintr-o formulă de preț', function () {
    $this->seed(OfertareSeeder::class);
    $t = Tender::create(['titlu' => 'x', 'template_set_id' => TemplateSet::value('id')]);
    $t->files()->create(['nume_original' => 'doc atribuire paza.pdf', 'path' => 'x', 'pagini' => 1, 'text' => 'Prețul ofertat se calculează: obiectul contractului: tariful orar × 26.304 ore.']);
    $t->files()->create(['nume_original' => 'Instructiuni_ofertanti_FisaDate.pdf', 'path' => 'y', 'pagini' => 1, 'text' => "Sectiunea I Autoritatea contractanta\n    I.1) Denumire si adrese\n    Regia Națională a Pădurilor – Romsilva RA, prin Direcția Silvică Argeș\nSectiunea II\n    II.1.1 Titlu:\n    Servicii de pază, monitorizare și intervenție la Atelier Domnești"]);
    $c = app(ExtractorReguli::class)->extrage($t->load('files'))['campuri'];

    expect($c['obiect']['value'])->toBe('Servicii de pază, monitorizare și intervenție la Atelier Domnești')
        ->and($c['autoritate']['value'])->toContain('Romsilva RA, prin Direcția Silvică Argeș');
});

it('raportează progresul OCR pagină cu pagină', function () {
    if (! ExtractorText::ocrDisponibil()) {
        $this->markTestSkipped('Tesseract sau pdftoppm lipsesc');
    }
    $pdf = base_path('tests/fixtures/scanat_2_pagini.pdf');
    foreach (glob(storage_path('app/cache-ocr/'.sha1_file($pdf).'-*.txt')) as $f) {
        unlink($f);
    }
    $x = app(ExtractorText::class);
    $mesaje = [];
    $x->progres = function (string $m) use (&$mesaje) {
        $mesaje[] = $m;
    };
    $x->extrage($pdf);

    expect($mesaje)->toContain('citesc textul…')
        ->toContain('document scanat: recunosc textul (OCR), pagina 1 din 2…')
        ->toContain('document scanat: recunosc textul (OCR), pagina 2 din 2…');
});

it('citește „| ianuarie” din OCR ca „1 ianuarie” (durata din interval)', function () {
    $this->seed(OfertareSeeder::class);
    $t = Tender::create(['titlu' => 'x', 'template_set_id' => TemplateSet::value('id')]);
    $t->files()->create(['nume_original' => 'Caiet.pdf', 'path' => 'x', 'pagini' => 1, 'text' => "Durata prestării serviciilor: | ianuarie — 31 decembrie 2027\nprogram de luni până vineri"]);
    $c = app(ExtractorReguli::class)->extrage($t->load('files'))['campuri'];

    expect($c['durata_luni']['value'])->toBe('12');
});
