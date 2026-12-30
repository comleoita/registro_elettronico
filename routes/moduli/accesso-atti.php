<?php

use App\Http\Controllers\AccessoAttiController;
use Illuminate\Support\Facades\Route;

// Registro degli accessi senza dati personali, se la scuola sceglie di pubblicarlo.
Route::middleware(['utente', 'sito'])->get('registro-degli-accessi', [AccessoAttiController::class, 'pubblico'])->name('accesso-atti.pubblico');

Route::middleware(['auth', 'utente', 'can:accesso-atti'])->controller(AccessoAttiController::class)->prefix('accesso-atti')->name('accesso-atti.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('esporta/{formato}', 'esporta')->name('esporta');
    Route::get('nuova', 'create')->name('create');
    Route::post('/', 'store')->name('store');
    Route::put('pubblicazione', 'pubblicazione')->middleware('can:dirigenza')->name('pubblicazione');

    Route::prefix('{accesso}')->whereNumber('accesso')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::put('/', 'update')->name('update');
        Route::post('allegati', 'aggiungiFile')->name('allega');
        Route::get('allegati/{allegato}', 'allegato')->name('allegato');
        Route::post('controinteressati', 'aggiungiControinteressato')->name('controinteressati.store');
        Route::put('controinteressati/{controinteressato}', 'controinteressato')->name('controinteressati.update');
        Route::delete('controinteressati/{controinteressato}', 'togliControinteressato')->name('controinteressati.destroy');
        Route::get('controinteressati/{controinteressato}/avviso', 'avviso')->name('controinteressati.avviso');
        Route::put('integrazione', 'integrazione')->name('integrazione');
        Route::put('proroga', 'proroga')->name('proroga');
        Route::put('consegna', 'consegna')->name('consegna');
        Route::put('testo-pubblico', 'testoPubblico')->name('testo-pubblico');
        Route::post('annulla', 'annulla')->name('annulla');
        Route::get('provvedimento', 'provvedimento')->name('provvedimento');

        Route::middleware('can:dirigenza')->group(function () {
            Route::put('esito', 'esito')->name('esito');
            Route::put('riesame', 'riesame')->name('riesame');
        });
    });
});
