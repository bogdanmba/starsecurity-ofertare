<?php

use App\Models\User;
use Database\Seeders\OfertareSeeder;

beforeEach(function () {
    config(['inertia.testing.page_paths' => [resource_path('js/pages')]]);
    $this->seed(OfertareSeeder::class);
    $this->actingAs(User::factory()->create());
});

it('afișează ghidul de utilizare și detaliile tehnice', function () {
    $this->get(route('ajutor.ghid'))->assertOk()->assertInertia(fn ($p) => $p->component('ajutor/Ghid'));
    $this->get(route('ajutor'))->assertOk()->assertInertia(fn ($p) => $p->component('ajutor/Index'));
});

it('are ajutor contextual pentru fiecare pagină a aplicației', function () {
    $context = file_get_contents(resource_path('js/lib/ajutorContext.ts'));
    $pagini = collect(glob(resource_path('js/pages/{licitatii,profil,radar,sabloane,configurare,teste,ajutor}/*.vue'), GLOB_BRACE))
        ->map(fn ($f) => basename(dirname($f)).'/'.basename($f, '.vue'));
    foreach ($pagini as $p) {
        expect($context)->toContain("'$p'");
    }
});
