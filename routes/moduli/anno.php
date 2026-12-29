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

    Route::middleware('can:gestione')->controller(C\PlessoController::class)->prefix('impostazioni/plessi')->name('impostazioni.plessi')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store')->name('.store');
        Route::put('tipo', 'tipo')->middleware('can:dirigenza')->name('.tipo');
        Route::put('{plesso}', 'update')->whereNumber('plesso')->name('.update');
        Route::delete('{plesso}', 'destroy')->whereNumber('plesso')->name('.destroy');
    });

    // Importazione da un altro registro; gli indirizzi di quando c'era solo LAMPSchool restano validi.
    foreach (['importa' => 'impostazioni/importa', 'lampschool' => 'impostazioni/lampschool'] as $nome => $indirizzo) {
        Route::middleware('can:dirigenza')->controller(C\ImportaRegistroController::class)->prefix($indirizzo)->name("$nome.")->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('file', 'file')->name('file');
            Route::post('database', 'database')->name('database');
            Route::get('{importazione}', 'mostra')->whereNumber('importazione')->name('mostra');
            Route::put('{importazione}', 'scelte')->whereNumber('importazione')->name('scelte');
            Route::delete('{importazione}', 'elimina')->whereNumber('importazione')->name('elimina');
            Route::get('{importazione}/conferma', 'conferma')->whereNumber('importazione')->name('conferma');
            Route::post('{importazione}/avvia', 'avvia')->whereNumber('importazione')->name('avvia');
            Route::post('{importazione}/avanza', 'avanza')->whereNumber('importazione')->name('avanza');
        });
    }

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
