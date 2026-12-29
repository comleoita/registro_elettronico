<?php

use App\Http\Controllers\Mensa\CucinaController;
use App\Http\Controllers\Mensa\DieteController;
use App\Http\Controllers\Mensa\GestioneController;
use App\Http\Controllers\Mensa\MensaController;
use App\Http\Controllers\Mensa\MenuController;
use Illuminate\Support\Facades\Route;

/* Chi può vedere un alunno o una classe lo decide il controller. */
Route::middleware(['auth', 'utente', 'modulo:mensa', 'can:mensa'])->prefix('mensa')->name('mensa.')->group(function () {
    Route::get('/', [MensaController::class, 'index'])->name('index');
    Route::get('classi/{classe}', [MensaController::class, 'classe'])->name('classe');
    Route::post('classi/{classe}', [MensaController::class, 'conferma'])->name('classe.conferma');
    Route::get('alunni/{alunno}', [MensaController::class, 'alunno'])->name('alunno');
    Route::post('alunni/{alunno}/disdette', [MensaController::class, 'disdici'])->name('disdici');
    Route::delete('alunni/{alunno}/disdette', [MensaController::class, 'riattiva'])->name('riattiva');

    Route::post('alunni/{alunno}/diete', [DieteController::class, 'store'])->name('diete.store');
    Route::get('diete/{dieta}/certificato', [DieteController::class, 'certificato'])->name('diete.certificato');
    Route::delete('diete/{dieta}', [DieteController::class, 'destroy'])->name('diete.destroy');

    Route::get('menu', [MenuController::class, 'index'])->name('menu');

    Route::middleware('can:gestisce-mensa')->group(function () {
        Route::get('diete', [DieteController::class, 'index'])->name('diete.index');
        Route::put('diete/{dieta}', [DieteController::class, 'decidi'])->name('diete.decidi');
        Route::post('diete/{dieta}/chiudi', [DieteController::class, 'chiudi'])->name('diete.chiudi');

        Route::put('menu', [MenuController::class, 'salva'])->name('menu.salva');

        Route::controller(GestioneController::class)->group(function () {
            Route::get('iscritti', 'iscritti')->name('iscritti');
            Route::post('iscritti', 'iscrivi')->name('iscrivi');
            Route::get('impostazioni', 'impostazioni')->name('impostazioni');
            Route::put('impostazioni', 'salva')->name('impostazioni.salva');
            Route::post('turni', 'turno')->name('turni.store');
            Route::delete('turni/{turno}', 'eliminaTurno')->name('turni.destroy');
            Route::post('fasce', 'fascia')->name('fasce.store');
            Route::delete('fasce/{fascia}', 'eliminaFascia')->name('fasce.destroy');
        });

        Route::controller(CucinaController::class)->group(function () {
            Route::get('cucina', 'cucina')->name('cucina');
            Route::get('cucina/esporta/{formato}', 'esportaCucina')->name('cucina.esporta');
            Route::get('conteggi', 'conteggi')->name('conteggi');
            Route::get('conteggi/esporta/{formato}', 'esportaConteggi')->name('conteggi.esporta');
        });
    });
});
