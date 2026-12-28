<?php

use App\Http\Controllers as C;
use Illuminate\Support\Facades\Route;

// Programma di firma sul computer: chiama senza sessione, con il codice breve.
Route::withoutMiddleware('web')->middleware(['modulo:protocollo', 'throttle:300,1'])->controller(C\FirmaComputerController::class)->prefix('firma-pc')->group(function () {
    Route::get('/', 'elenco')->name('firme.pc');
    Route::get('{id}', 'documento')->whereNumber('id');
    Route::post('{id}/prepara', 'prepara')->whereNumber('id');
    Route::post('{id}', 'firma')->whereNumber('id');
});

Route::middleware(['auth', 'utente', 'modulo:protocollo', 'can:personale'])->controller(C\FirmaController::class)->prefix('firme')->name('firme.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('computer', 'computer')->name('computer');
    Route::get('stato', 'stato')->name('stato');
    Route::get('{firma}/file', 'file')->whereNumber('firma')->name('file');
    Route::post('{firma}/file', 'carica')->whereNumber('firma')->name('carica');
    Route::post('{firma}/rifiuta', 'rifiuta')->whereNumber('firma')->name('rifiuta');
    Route::middleware('can:protocollo')->group(function () {
        Route::post('documenti/{documento}', 'chiedi')->whereNumber('documento')->name('chiedi');
        Route::delete('{firma}', 'togli')->whereNumber('firma')->name('togli');
    });
});
