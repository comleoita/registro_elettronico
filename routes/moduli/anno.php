<?php

use App\Http\Controllers as C;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'utente'])->group(function () {
    // Le famiglie trovano qui le pagelle degli anni passati: decide il modello, documento per documento.
    Route::controller(C\ArchivioController::class)->prefix('archivio')->name('archivio.')->group(function () {
        Route::get('{registro}/pdf', 'scarica')->whereNumber('registro')->name('scarica');
        Route::get('/', 'index')->middleware('can:personale')->name('index');
        Route::middleware('can:gestione')->group(function () {
            Route::get('{anno}/classe/{classe}/zip', 'zip')->whereNumber(['anno', 'classe'])->name('zip');
            Route::post('{anno}/crea', 'crea')->whereNumber('anno')->middleware('can:dirigenza')->name('crea');
            Route::post('{anno}/classe/{classe}/rifai', 'rifai')->whereNumber(['anno', 'classe'])->middleware('can:dirigenza')->name('rifai');
        });
    });

    Route::middleware('can:gestione')->controller(C\PassaggioAnnoController::class)->prefix('impostazioni/nuovo-anno')->name('passaggio.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'prepara')->name('prepara');
        Route::delete('/', 'elimina')->name('elimina');
        Route::post('aggiorna', 'aggiorna')->name('aggiorna');
        Route::get('classe/{classe}', 'classe')->whereNumber('classe')->name('classe');
        Route::post('classe/{classe}', 'sposta')->whereNumber('classe')->name('sposta');
        Route::post('classi', 'aggiungiClasse')->name('aggiungiClasse');
        Route::delete('classi/{classe}', 'eliminaClasse')->whereNumber('classe')->name('eliminaClasse');
        Route::post('attiva', 'attiva')->middleware('can:dirigente')->name('attiva');
        Route::post('annulla', 'annulla')->middleware('can:dirigente')->name('annulla');
    });
});
