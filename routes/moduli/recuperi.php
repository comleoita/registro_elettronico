<?php

use App\Http\Controllers\RecuperoController;
use Illuminate\Support\Facades\Route;

// Prove per chi ha avuto il giudizio sospeso nello scrutinio finale.
Route::middleware(['auth', 'utente', 'modulo:registro', 'can:personale'])->controller(RecuperoController::class)->prefix('recuperi')->name('recuperi.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('calcola', 'calcola')->name('calcola');
    Route::post('pubblica', 'pubblica')->name('pubblica');
    Route::get('stampa/{documento}', 'stampa')->whereIn('documento', ['calendario', 'elenchi'])->name('stampa');
    Route::get('prove/{prova}', 'show')->whereNumber('prova')->name('prova');
    Route::put('prove/{prova}', 'sposta')->name('sposta');
    Route::post('prove/{prova}/docenti', 'nomina')->name('nomina');
    Route::put('prove/{prova}/esiti', 'esiti')->name('esiti');
});
