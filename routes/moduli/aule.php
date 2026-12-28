<?php

use App\Http\Controllers\Aule as A;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'utente', 'modulo:aule'])->prefix('aule')->name('aule.')->group(function () {
    Route::middleware('can:gestione')->group(function () {
        Route::get('/', A\PanoramicaController::class)->name('index');
        Route::controller(A\CapienzaController::class)->prefix('capienza')->name('capienza')->group(function () {
            Route::get('/', 'index');
            Route::put('/', 'salva')->name('.salva');
            Route::post('aule', 'crea')->name('.crea');
            Route::put('regole', 'regole')->middleware('can:dirigenza')->name('.regole');
        });

        Route::controller(A\DoveController::class)->prefix('esterni')->name('esterni')->group(function () {
            Route::get('/', 'esterni');
            Route::put('/', 'salvaEsterni')->middleware('can:dirigenza')->name('.salva');
        });
        Route::controller(A\StampeController::class)->prefix('stampe')->name('stampe')->group(function () {
            Route::get('/', 'index');
            Route::get('planimetrie', 'piante')->middleware('throttle:20,1')->name('.piante');
            Route::get('elenco', 'elenco')->middleware('throttle:20,1')->name('.elenco');
        });
        Route::controller(A\DadaController::class)->middleware('modulo:orario')->prefix('materie')->name('dada')->group(function () {
            Route::get('/', 'index');
            Route::put('/', 'attiva')->name('.attiva');
            Route::post('/', 'salva')->name('.salva');
            Route::delete('{aula}', 'elimina')->name('.elimina');
        });
        Route::controller(A\DisposizioneController::class)->prefix('disposizione')->name('disposizione')->group(function () {
            Route::get('/', 'index');
            Route::post('regole', 'creaRegola')->name('.regola.crea');
            Route::put('regole/{regola}', 'aggiornaRegola')->name('.regola.aggiorna');
            Route::delete('regole/{regola}', 'eliminaRegola')->name('.regola.elimina');
            Route::post('proposte', 'proponi')->middleware('throttle:20,1')->name('.proponi');
            Route::get('proposte/{proposta}', 'proposta')->name('.proposta');
            Route::put('proposte/{proposta}', 'sposta')->name('.sposta');
            Route::post('proposte/{proposta}/ricalcola', 'ricalcola')->middleware('throttle:20,1')->name('.ricalcola');
            Route::post('proposte/{proposta}/conferma', 'conferma')->name('.conferma');
            Route::post('proposte/{proposta}/ripristina', 'ripristina')->name('.ripristina');
            Route::delete('proposte/{proposta}', 'elimina')->name('.elimina');
        });
        Route::controller(A\DisegnoController::class)->prefix('disegno')->name('disegno')->group(function () {
            Route::get('/', 'index');
            Route::post('edifici', 'creaEdificio')->name('.edificio.crea');
            Route::put('edifici/{edificio}', 'aggiornaEdificio')->name('.edificio.aggiorna');
            Route::delete('edifici/{edificio}', 'eliminaEdificio')->name('.edificio.elimina');
            Route::post('edifici/{edificio}/piani', 'creaPiano')->name('.piano.crea');
            Route::get('edifici/{edificio}/mappa', 'mappa')->name('.mappa');
            Route::post('edifici/{edificio}/mappa', 'salvaMappa')->middleware('throttle:20,1')->name('.mappa.salva');
            Route::delete('edifici/{edificio}/mappa', 'togliMappa')->name('.mappa.togli');
            Route::get('edifici/{edificio}/sfondo', 'sfondo')->name('.sfondo');
            Route::get('catasto', 'vista')->middleware('throttle:90,1')->name('.catasto');
            Route::get('piani/{piano}', 'piano')->name('.piano');
            Route::put('piani/{piano}', 'aggiornaPiano')->name('.piano.aggiorna');
            Route::delete('piani/{piano}', 'eliminaPiano')->name('.piano.elimina');
            Route::put('piani/{piano}/spazi', 'salva')->name('.salva');
            Route::get('piani/{piano}/copia', 'copia')->name('.copia');
        });
    });
});

// "Dove si trova": gli esterni vedono solo le aule rese pubbliche, lo decide il controller.
Route::middleware(['utente', 'modulo:aule', 'throttle:120,1'])->controller(A\DoveController::class)->group(function () {
    Route::get('dove-si-trova', 'index')->name('aule.dove');
    Route::get('la-scuola/dove-si-trova', 'sito')->middleware('sito')->name('sito.dove');
});
