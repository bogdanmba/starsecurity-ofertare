<?php

use App\Http\Controllers\Ofertare\AjutorController;
use App\Http\Controllers\Ofertare\LicitatiiController;
use App\Http\Controllers\Ofertare\ProfilFirmaController;
use App\Http\Controllers\Ofertare\SabloaneController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('licitatii', [LicitatiiController::class, 'index'])->name('licitatii.index');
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

    Route::get('profil-firma', [ProfilFirmaController::class, 'edit'])->name('profil.edit');
    Route::put('profil-firma', [ProfilFirmaController::class, 'update'])->name('profil.update');
    Route::post('profil-firma/documente', [ProfilFirmaController::class, 'adaugaDocument'])->name('profil.documente.store');
    Route::get('profil-firma/documente/{document}', [ProfilFirmaController::class, 'descarcaDocument'])->name('profil.documente.show');
    Route::delete('profil-firma/documente/{document}', [ProfilFirmaController::class, 'stergeDocument'])->name('profil.documente.destroy');
    Route::post('profil-firma/experienta', [ProfilFirmaController::class, 'adaugaExperienta'])->name('profil.experienta.store');
    Route::delete('profil-firma/experienta/{contract}', [ProfilFirmaController::class, 'stergeExperienta'])->name('profil.experienta.destroy');

    Route::get('ajutor', AjutorController::class)->name('ajutor');

    Route::get('sabloane', [SabloaneController::class, 'index'])->name('sabloane.index');
    Route::get('sabloane/fisiere/{fisier}', [SabloaneController::class, 'descarca'])->name('sabloane.descarca');
    Route::post('sabloane/fisiere/{fisier}', [SabloaneController::class, 'versiuneNoua'])->name('sabloane.versiune');
});
