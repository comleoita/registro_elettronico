<?php

use App\Http\Controllers\GruppoClasseController;
use App\Http\Controllers\SostegnoController;
use Illuminate\Support\Facades\Route;

// Classi articolate, ora di religione e sostegno.
Route::middleware(['auth', 'utente'])->group(function () {
    Route::middleware('can:gestione')->group(function () {
        Route::controller(GruppoClasseController::class)->name('gruppi.')->group(function () {
            Route::get('classi/{classe}/gruppi', 'index')->name('index');
            Route::post('classi/{classe}/gruppi', 'store')->name('store');
            Route::post('classi/{classe}/gruppi/articola', 'articola')->name('articola');
            Route::put('classi/{classe}/gruppi/materia', 'materia')->name('materia');
            Route::put('classi/{classe}/gruppi/studenti', 'studenti')->name('studenti');
            Route::post('classi/{classe}/gruppi/cattedre', 'cattedre')->name('cattedre');
            Route::put('cattedre/{cattedra}/gruppo', 'sposta')->name('sposta');
            Route::put('gruppi/{gruppo}', 'update')->name('update');
            Route::delete('gruppi/{gruppo}', 'destroy')->name('destroy');
        });
        Route::get('cattedre/{cattedra}/studenti', [SostegnoController::class, 'alunni'])->name('sostegno.alunni');
        Route::put('cattedre/{cattedra}/studenti', [SostegnoController::class, 'assegna'])->name('sostegno.assegna');
    });
    Route::controller(SostegnoController::class)->prefix('sostegno')->name('sostegno.')->middleware(['modulo:registro', 'can:personale'])->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{alunno}', 'show')->name('show');
        Route::get('{alunno}/stampa', 'stampa')->name('stampa');
        Route::post('{alunno}', 'store')->name('store');
        Route::put('attivita/{attivita}', 'update')->name('update');
        Route::delete('attivita/{attivita}', 'destroy')->name('destroy');
    });
});
