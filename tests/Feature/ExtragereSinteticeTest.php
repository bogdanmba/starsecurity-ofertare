<?php

use App\Models\TemplateSet;
use App\Models\Tender;
use App\Models\User;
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
            // fără AI, un document scanat nu se poate citi: trebuie doar semnalat
            expect($set['corecte'])->toBe(0);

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
