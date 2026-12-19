<?php

use App\Http\Controllers\Ofertare\AjutorController;
use App\Http\Controllers\Ofertare\ConfigurareController;
use App\Http\Controllers\Ofertare\LicitatiiController;
use App\Http\Controllers\Ofertare\ProfilFirmaController;
use App\Http\Controllers\Ofertare\RadarController;
use App\Http\Controllers\Ofertare\SabloaneController;
use App\Http\Controllers\Ofertare\TesteController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('licitatii', [LicitatiiController::class, 'index'])->name('licitatii.index');
    Route::get('teste', [TesteController::class, 'index'])->name('teste.index');
    Route::post('teste/importa', [TesteController::class, 'importa'])->name('teste.importa');
    Route::get('teste/stare/{licitatie}', [TesteController::class, 'stare'])->name('teste.stare');
    Route::get('licitatii/noua', [LicitatiiController::class, 'create'])->name('licitatii.create');
    Route::post('licitatii', [LicitatiiController::class, 'store'])->name('licitatii.store');
    Route::get('licitatii/{licitatie}', [LicitatiiController::class, 'show'])->name('licitatii.show');
    Route::delete('licitatii/{licitatie}', [LicitatiiController::class, 'destroy'])->name('licitatii.destroy');
    Route::post('licitatii/{licitatie}/fisiere', [LicitatiiController::class, 'adaugaFisiere'])->name('licitatii.fisiere');
    Route::post('licitatii/{licitatie}/extrage', [LicitatiiController::class, 'extrage'])->name('licitatii.extrage');
    Route::put('licitatii/{licitatie}/fisa', [LicitatiiController::class, 'actualizeazaFisa'])->name('licitatii.fisa');
    Route::put('licitatii/{licitatie}/continut', [LicitatiiController::class, 'actualizeazaContinut'])->name('licitatii.continut');
    Route::put('licitatii/{licitatie}/pret', [LicitatiiController::class, 'actualizeazaPret'])->name('licitatii.pret');
    Route::post('licitatii/{licitatie}/calculeaza', [LicitatiiController::class, 'calculeaza'])->name('licitatii.calculeaza');
    Route::get('licitatii/{licitatie}/verifica', [LicitatiiController::class, 'verifica'])->name('licitatii.verifica');
    Route::post('licitatii/{licitatie}/genereaza', [LicitatiiController::class, 'genereaza'])->name('licitatii.genereaza');
    Route::post('licitatii/{licitatie}/aproba', [LicitatiiController::class, 'aproba'])->name('licitatii.aproba');
    Route::post('licitatii/{licitatie}/respinge', [LicitatiiController::class, 'respinge'])->name('licitatii.respinge');
    Route::get('licitatii/{licitatie}/pachet', [LicitatiiController::class, 'descarca'])->name('licitatii.descarca');

    // Radar licitații: anunțurile găsite la verificarea zilnică a licitatiipublice.ro
    Route::get('radar', [RadarController::class, 'index'])->name('radar.index');
    Route::post('radar/verifica', [RadarController::class, 'verificaAcum'])->name('radar.verifica');
    Route::put('radar/{licitatie}', [RadarController::class, 'actualizeaza'])->name('radar.update');
    Route::post('radar/{licitatie}/preia', [RadarController::class, 'preia'])->name('radar.preia');

    Route::get('profil-firma', [ProfilFirmaController::class, 'edit'])->name('profil.edit');
    Route::put('profil-firma', [ProfilFirmaController::class, 'update'])->name('profil.update');
    Route::post('profil-firma/documente', [ProfilFirmaController::class, 'adaugaDocument'])->name('profil.documente.store');
    Route::get('profil-firma/documente/{document}', [ProfilFirmaController::class, 'descarcaDocument'])->name('profil.documente.show');
    Route::delete('profil-firma/documente/{document}', [ProfilFirmaController::class, 'stergeDocument'])->name('profil.documente.destroy');
    Route::post('profil-firma/experienta', [ProfilFirmaController::class, 'adaugaExperienta'])->name('profil.experienta.store');
    Route::delete('profil-firma/experienta/{contract}', [ProfilFirmaController::class, 'stergeExperienta'])->name('profil.experienta.destroy');

    Route::get('ajutor', AjutorController::class)->name('ajutor');
    Route::get('ajutor/ghid', fn () => Inertia\Inertia::render('ajutor/Ghid'))->name('ajutor.ghid');

    Route::get('sabloane', [SabloaneController::class, 'index'])->name('sabloane.index');
    Route::get('sabloane/fisiere/{fisier}', [SabloaneController::class, 'descarca'])->name('sabloane.descarca');
    Route::post('sabloane/fisiere/{fisier}', [SabloaneController::class, 'versiuneNoua'])->name('sabloane.versiune');
    Route::put('sabloane/fisiere/{fisier}', [SabloaneController::class, 'actualizeazaFisier'])->name('sabloane.fisiere.update');
    Route::delete('sabloane/fisiere/{fisier}', [SabloaneController::class, 'stergeFisier'])->name('sabloane.fisiere.destroy');
    Route::post('sabloane', [SabloaneController::class, 'creeazaSet'])->name('sabloane.store');
    Route::put('sabloane/{set}', [SabloaneController::class, 'actualizeazaSet'])->name('sabloane.update');
    Route::delete('sabloane/{set}', [SabloaneController::class, 'stergeSet'])->name('sabloane.destroy');
    Route::post('sabloane/{set}/fisiere', [SabloaneController::class, 'adaugaFisier'])->name('sabloane.fisiere.store');

    // Configurare: tot ce poate parametra firma singură
    Route::prefix('configurare')->name('configurare.')->controller(ConfigurareController::class)->group(function () {
        Route::get('setari', 'setari')->name('setari');
        Route::put('setari', 'salveazaSetari')->name('setari.update');
        Route::get('biblioteca', 'biblioteca')->name('biblioteca');
        Route::post('biblioteca', 'salveazaText')->name('biblioteca.store');
        Route::put('biblioteca/{text}', 'salveazaText')->name('biblioteca.update');
        Route::delete('biblioteca/{text}', 'stergeText')->name('biblioteca.destroy');
        Route::get('campuri', 'campuri')->name('campuri');
        Route::post('campuri', 'salveazaCamp')->name('campuri.store');
        Route::put('campuri/{camp}', 'salveazaCamp')->name('campuri.update');
        Route::delete('campuri/{camp}', 'stergeCamp')->name('campuri.destroy');
        Route::post('etichete', 'adaugaEticheta')->name('etichete.store');
        Route::delete('etichete/{eticheta}', 'stergeEticheta')->name('etichete.destroy');
        Route::get('verificari', 'verificari')->name('verificari');
        Route::post('verificari', 'salveazaRegula')->name('verificari.store');
        Route::put('verificari/{regula}', 'salveazaRegula')->name('verificari.update');
        Route::delete('verificari/{regula}', 'stergeRegula')->name('verificari.destroy');
    });
});
