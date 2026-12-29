<?php

use App\Http\Controllers\Sidi as S;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'utente', 'modulo:sidi', 'can:gestione'])->prefix('sidi')->name('sidi.')->group(function () {
    Route::controller(S\ScambioController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('codici', 'codici')->name('codici');
        Route::put('codici', 'salvaCodici')->name('codici.salva');
        Route::put('pacchetto', 'salvaPacchetto')->name('pacchetto.salva');
        Route::put('invii/{invio}', 'esito')->whereNumber('invio')->name('invii.esito');
        Route::delete('invii/{invio}', 'elimina')->whereNumber('invio')->name('invii.elimina');
    });
    Route::controller(S\ElencoController::class)->prefix('elenco')->name('elenco.')->group(function () {
        Route::get('/', 'form')->name('form');
        Route::post('/', 'carica')->name('carica');
        Route::get('colonne', 'colonne')->name('colonne');
        Route::post('colonne', 'abbina')->name('abbina');
        Route::get('confronto', 'confronto')->name('confronto');
        Route::post('applica', 'applica')->name('applica');
        Route::delete('/', 'annulla')->name('annulla');
        Route::get('differenze/{formato}', 'differenze')->whereIn('formato', ['csv', 'xlsx', 'pdf'])->name('differenze');
    });
    Route::controller(S\FlussiController::class)->prefix('file')->name('file.')->group(function () {
        Route::get('{flusso}', 'mostra')->name('mostra');
        Route::post('{flusso}', 'scarica')->name('scarica');
    });
    Route::controller(S\ProspettiController::class)->prefix('prospetti')->name('prospetti.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{prospetto}/{formato}', 'scarica')->whereIn('formato', ['csv', 'xlsx', 'pdf'])->name('scarica');
    });
});
