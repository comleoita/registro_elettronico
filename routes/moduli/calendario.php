<?php

use App\Http\Controllers\CalendarioRiunioniController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'utente', 'can:personale'])->controller(CalendarioRiunioniController::class)->prefix('calendario-riunioni')->name('riunioni.calendario')->group(function () {
    Route::get('/', 'index');
    Route::post('/', 'calcola')->name('.calcola');
    Route::delete('/', 'svuota')->name('.svuota');
    Route::get('stampa', 'stampa')->name('.stampa');
});
