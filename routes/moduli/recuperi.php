<?php

use App\Http\Controllers\RecuperoController;
use App\Http\Controllers\RecuperoInCorsoController;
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

// Insufficienze del primo periodo, recuperate nelle ore di lezione: senza calendario.
Route::middleware(['auth', 'utente', 'modulo:registro', 'can:personale'])->controller(RecuperoInCorsoController::class)->prefix('recuperi/in-corso')->name('recuperi.in-corso')->group(function () {
    Route::get('/', 'index');
    Route::get('{scrutinio}/{materia}', 'show')->whereNumber(['scrutinio', 'materia'])->name('.materia');
    Route::put('{scrutinio}/{materia}', 'update')->whereNumber(['scrutinio', 'materia']);
});
