<?php

use App\Http\Controllers as C;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'utente'])->group(function () {
    // Stampe raggiungibili anche dalle famiglie: decide il controller, documento per documento.
    Route::get('documenti/{documento}/pdf', [C\DocumentoDidatticoController::class, 'pdf'])->whereNumber('documento')->name('documenti.pdf');
    Route::get('scrutini/{scrutinio}/competenze/{alunno}/pdf', [C\CompetenzeController::class, 'pdf'])->whereNumber(['scrutinio', 'alunno'])->name('competenze.pdf');

    Route::middleware(['modulo:registro', 'can:personale'])->group(function () {
        // Fascicoli riservati (PEI, PDP): dirigenza e responsabile BES.
        Route::controller(C\FascicoloController::class)->prefix('documenti/fascicoli')->name('fascicoli.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('{alunno}', 'show')->name('show');
            Route::put('{alunno}/{documento}', 'update')->name('update');
        });

        Route::controller(C\DocumentoDidatticoController::class)->prefix('documenti')->name('documenti.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('quadro', 'quadro')->name('quadro');
            Route::get('quadro/{tipo}/{formato}', 'esporta')->name('esporta');
            Route::post('quadro/{tipo}/sollecita', 'sollecita')->name('sollecita');
            Route::put('scadenze', 'scadenze')->middleware('can:dirigenza')->name('scadenze');
            Route::get('{documento}', 'show')->whereNumber('documento')->name('show');
            Route::put('{documento}', 'update')->name('update');
            foreach (['rigenera', 'ripristina', 'consegna', 'riprendi', 'esamina', 'pubblica'] as $azione) {
                Route::post("{documento}/$azione", $azione)->name($azione);
            }
            Route::put('{documento}/contributi/{cattedra}', 'contributo')->name('contributo');
            Route::delete('{documento}/allegati/{allegato}', 'eliminaAllegato')->name('allegati.elimina');
        });

        Route::controller(C\OsservazioneController::class)->prefix('osservazioni')->name('osservazioni.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('riepilogo/{classe}', 'riepilogo')->name('riepilogo');
            Route::get('riepilogo/{classe}/pdf', 'stampa')->name('stampa');
            Route::get('appunti', 'appunti')->name('appunti');
            Route::put('appunti/{appunto}', 'aggiornaAppunto')->name('appunti.update');
            Route::delete('appunti/{appunto}', 'eliminaAppunto')->name('appunti.destroy');
            Route::put('{osservazione}', 'update')->name('update');
            Route::delete('{osservazione}', 'destroy')->name('destroy');
        });

        Route::controller(C\CompetenzeController::class)->name('competenze.')->group(function () {
            Route::get('competenze', 'classi')->name('classi');
            Route::get('competenze/{classe}', 'apri')->name('apri');
            Route::prefix('scrutini/{scrutinio}/competenze')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('proponi', 'proponi')->name('proponi');
                Route::post('rilascio', 'rilascio')->name('rilascio');
                Route::get('stampa', 'stampa')->name('stampa');
                Route::get('{alunno}', 'edit')->whereNumber('alunno')->name('edit');
                Route::put('{alunno}', 'update')->name('update');
            });
        });
    });

    Route::get('incarichi/{incarico}/decreto', [C\IncaricoController::class, 'decreto'])->whereNumber('incarico')->name('incarichi.decreto');
    Route::middleware('can:gestione')->controller(C\IncaricoController::class)->prefix('incarichi')->name('incarichi.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('esporta/{formato}', 'esporta')->name('esporta');
        Route::get('nuovo', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('{incarico}/decreto', 'emetti')->name('emetti');
        Route::put('{incarico}', 'update')->name('update');
        Route::delete('{incarico}', 'destroy')->name('destroy');
    });
});
