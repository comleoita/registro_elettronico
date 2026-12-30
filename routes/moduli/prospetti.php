<?php

use App\Http\Controllers\ColloquioController;
use App\Http\Controllers\ProspettiController;
use Illuminate\Support\Facades\Route;

// Prospetti e stampe di classe: ogni metodo controlla che l'utente veda le presenze (o i voti) della classe.
Route::middleware(['auth', 'utente', 'modulo:registro', 'can:personale'])->controller(ProspettiController::class)->prefix('prospetti/{classe}')->name('prospetti.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('assenze', 'assenze')->name('assenze');
    Route::get('assenze/esporta/{formato}', 'esportaAssenze')->middleware('throttle:30,1')->name('assenze.esporta');
    Route::get('periodo', 'periodo')->name('periodo');
    Route::get('periodo/esporta/{formato}', 'esportaPeriodo')->middleware('throttle:30,1')->name('periodo.esporta');
    Route::get('pagellina', 'pagellina')->middleware('throttle:30,1')->name('pagellina');
});

// Modifica di una disponibilità ai colloqui già inserita.
Route::middleware(['auth', 'utente', 'modulo:registro', 'can:insegnante'])->put('colloqui/{disponibilita}', [ColloquioController::class, 'update'])->whereNumber('disponibilita')->name('colloqui.update');
