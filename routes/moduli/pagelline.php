<?php

use App\Http\Controllers\FamigliaController;
use App\Http\Controllers\PagellinaController;
use App\Http\Controllers\ScrutinioController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'utente', 'modulo:registro'])->group(function () {
    // Documenti di un solo studente: ogni metodo controlla se chi chiede è la sua famiglia o la scuola.
    Route::get('pagelline/{pagellina}/studenti/{alunno}', [PagellinaController::class, 'studente'])->whereNumber(['pagellina', 'alunno'])->name('pagelline.studente');
    Route::get('scrutini/{scrutinio}/recuperi/{alunno}', [ScrutinioController::class, 'recuperi'])->whereNumber(['scrutinio', 'alunno'])->name('scrutini.recuperi');
    Route::post('famiglia/{alunno}/scrutini/conferma', [FamigliaController::class, 'conferma'])->middleware('can:famiglia')->name('famiglia.conferma');

    Route::middleware('can:personale')->group(function () {
        Route::controller(PagellinaController::class)->prefix('pagelline')->name('pagelline.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::post('pubblica', 'pubblicaTutte')->name('pubblicaTutte');
            Route::get('{pagellina}', 'show')->whereNumber('pagellina')->name('show');
            Route::put('{pagellina}', 'update')->name('update');
            Route::delete('{pagellina}', 'destroy')->name('destroy');
            Route::post('{pagellina}/ritira', 'ritira')->name('ritira');
            Route::post('{pagellina}/sollecita', 'sollecita')->middleware('throttle:10,1')->name('sollecita');
            Route::get('{pagellina}/pdf', 'pdf')->middleware('throttle:30,1')->name('pdf');
        });
        Route::controller(ScrutinioController::class)->prefix('scrutini/{scrutinio}/letture')->name('scrutini.')->group(function () {
            Route::get('/', 'letture')->whereNumber('scrutinio')->name('letture');
            Route::post('sollecita', 'sollecita')->middleware('throttle:10,1')->name('sollecita');
            Route::get('esporta/{formato}', 'esportaLetture')->middleware('throttle:30,1')->name('letture.esporta');
        });
    });
});
