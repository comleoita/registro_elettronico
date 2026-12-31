<?php

use App\Http\Controllers\Scioperi\GiornataController;
use App\Http\Controllers\Scioperi\RispostaController;
use App\Http\Controllers\Scioperi\ScioperoController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'utente', 'modulo:scioperi', 'can:scioperi'])->prefix('scioperi')->name('scioperi.')->group(function () {
    Route::get('/', [ScioperoController::class, 'index'])->name('index');
    Route::get('{sciopero}/risposta', [RispostaController::class, 'show'])->whereNumber('sciopero')->name('risposta');
    Route::post('{sciopero}/risposta', [RispostaController::class, 'store'])->whereNumber('sciopero')->name('risposta.store');
    Route::post('{sciopero}/sostituzione', [RispostaController::class, 'sostituzione'])->whereNumber('sciopero')->name('risposta.sostituzione');

    Route::middleware('can:gestisce-scioperi')->group(function () {
        Route::get('nuovo', [ScioperoController::class, 'create'])->name('create');
        Route::post('/', [ScioperoController::class, 'store'])->name('store');
        Route::get('{sciopero}', [ScioperoController::class, 'show'])->whereNumber('sciopero')->name('show');
        Route::get('{sciopero}/modifica', [ScioperoController::class, 'edit'])->name('edit');
        Route::put('{sciopero}', [ScioperoController::class, 'update'])->name('update');
        Route::delete('{sciopero}', [ScioperoController::class, 'destroy'])->name('destroy');
        Route::post('{sciopero}/invita', [ScioperoController::class, 'invita'])->name('invita');
        Route::post('{sciopero}/revoca', [ScioperoController::class, 'revoca'])->name('revoca');
        Route::post('{sciopero}/circolare/{per}', [ScioperoController::class, 'circolare'])->whereIn('per', ['famiglie', 'personale'])->name('circolare');

        Route::put('{sciopero}/classi', [GiornataController::class, 'classi'])->name('classi');
        Route::post('{sciopero}/comunica', [GiornataController::class, 'comunica'])->name('comunica');
        Route::get('{sciopero}/foglio', [GiornataController::class, 'foglio'])->name('foglio');
        Route::post('{sciopero}/presenze', [GiornataController::class, 'presenze'])->name('presenze');
        Route::post('{sciopero}/servizi', [GiornataController::class, 'servizio'])->name('servizi.store');
        Route::put('{sciopero}/servizi/{servizio}', [GiornataController::class, 'decidi'])->name('servizi.decidi');
        Route::delete('{sciopero}/servizi/{servizio}', [GiornataController::class, 'togli'])->name('servizi.destroy');
        Route::post('{sciopero}/chiudi', [GiornataController::class, 'chiudi'])->name('chiudi');
        Route::delete('{sciopero}/nominativi', [GiornataController::class, 'nominativi'])->name('nominativi');
        Route::post('{sciopero}/notizia', [GiornataController::class, 'notizia'])->name('notizia');
    });
});
