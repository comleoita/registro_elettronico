<?php

use App\Http\Controllers\ConvenzioneFslController;
use App\Http\Controllers\PercorsoFslController;
use App\Http\Controllers\ScuolaLavoroController;
use Illuminate\Support\Facades\Route;

// Formazione scuola-lavoro (ex PCTO). Referenti, coordinatori, tutor e famiglie si riconoscono dentro i controller.
Route::middleware(['auth', 'utente', 'modulo:fsl'])->prefix('scuola-lavoro')->name('scuola-lavoro.')->group(function () {
    Route::controller(ScuolaLavoroController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('esporta/{formato}', 'esporta')->name('esporta');
        Route::get('dati/{formato}', 'dati')->name('dati');
        Route::get('ore-minime', 'minimi')->name('minimi')->middleware('can:dirigenza');
        Route::put('ore-minime', 'salvaMinimi')->middleware('can:dirigenza');
        Route::get('classi/{classe}', 'classe')->name('classe');
        Route::get('classi/{classe}/esporta/{formato}', 'esportaClasse')->name('classe.esporta');
        Route::post('classi/{classe}/ore', 'oreClasse')->name('classe.ore');
        Route::get('studenti/{alunno}', 'alunno')->name('alunno');
        Route::post('studenti/{alunno}/ore', 'oreAlunno')->name('alunno.ore');
        Route::put('studenti/{alunno}/monte-ore', 'obiettivo')->name('alunno.obiettivo');
        Route::put('ore/{ore}', 'aggiorna')->name('ore.aggiorna');
        Route::delete('ore/{ore}', 'elimina')->name('ore.elimina');
    });
    Route::controller(PercorsoFslController::class)->name('percorsi.')->group(function () {
        Route::get('percorsi', 'index')->name('index');
        Route::get('percorsi/nuovo/{classe}', 'create')->name('create');
        Route::post('percorsi/nuovo/{classe}', 'store')->name('store');
        Route::get('percorsi/{percorso}', 'show')->name('show');
        Route::put('percorsi/{percorso}', 'update')->name('update');
        Route::delete('percorsi/{percorso}', 'destroy')->name('destroy');
        Route::get('percorsi/{percorso}/patto', 'patto')->name('patto');
        Route::get('percorsi/{percorso}/presenze', 'presenze')->name('presenze');
        Route::post('percorsi/{percorso}/giornate', 'giornata')->name('giornate');
        Route::post('percorsi/{percorso}/convalida', 'convalida')->name('convalida');
        Route::delete('giornate/{giornata}', 'eliminaGiornata')->name('giornate.elimina');
        Route::post('percorsi/{percorso}/documenti', 'documento')->name('documenti');
        Route::post('percorsi/{percorso}/concludi', 'concludi')->name('concludi');
        Route::post('percorsi/{percorso}/riapri', 'riapri')->name('riapri');
        Route::post('percorsi/{percorso}/parere', 'parere')->name('parere');
    });
    Route::controller(ConvenzioneFslController::class)->group(function () {
        Route::get('documenti/{documento}', 'documento')->name('documento');
        Route::get('strutture', 'index')->name('strutture.index');
        Route::post('strutture', 'salva')->name('strutture.store');
        Route::get('strutture/{struttura}', 'struttura')->name('strutture.show');
        Route::put('strutture/{struttura}', 'salva')->name('strutture.update');
        Route::delete('strutture/{struttura}', 'eliminaStruttura')->name('strutture.destroy');
        Route::post('strutture/{struttura}/convenzioni', 'store')->name('convenzioni.store');
        Route::get('convenzioni/{convenzione}', 'show')->name('convenzioni.show');
        Route::put('convenzioni/{convenzione}', 'update')->name('convenzioni.update');
        Route::delete('convenzioni/{convenzione}', 'destroy')->name('convenzioni.destroy');
        Route::get('convenzioni/{convenzione}/pdf', 'pdf')->name('convenzioni.pdf');
        Route::post('convenzioni/{convenzione}/prepara', 'prepara')->name('convenzioni.prepara');
        Route::post('convenzioni/{convenzione}/bozza', 'bozza')->name('convenzioni.bozza');
        Route::post('convenzioni/{convenzione}/documenti', 'carica')->name('convenzioni.documenti');
        Route::post('convenzioni/{convenzione}/chiudi', 'chiudi')->name('convenzioni.chiudi');
        Route::post('documenti/{documento}/conforme', 'conforme')->name('documento.conforme');
    });
});
