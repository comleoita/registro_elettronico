<?php

use FirmaTessera\Http\PagineController;
use FirmaTessera\Http\ProgrammaController;
use Illuminate\Support\Facades\Route;

Route::prefix(config('firma-tessera.rotte.prefisso'))->name('firma-tessera.')->group(function () {
    // Programma sul computer: senza sessione, con il codice breve. Il dialogo è descritto in docs/protocollo.md.
    Route::middleware(config('firma-tessera.rotte.middleware_programma'))->controller(ProgrammaController::class)->prefix('programma')->group(function () {
        Route::get('/', 'elenco')->name('programma');
        Route::get('{id}', 'documento')->whereNumber('id')->name('programma.documento');
        Route::post('{id}/prepara', 'prepara')->whereNumber('id')->name('programma.prepara');
        Route::post('{id}', 'firma')->whereNumber('id')->name('programma.firma');
    });

    Route::middleware(config('firma-tessera.rotte.middleware'))->controller(PagineController::class)->group(function () {
        Route::get('/', 'elenco')->name('elenco');
        Route::post('computer', 'computer')->name('computer');
        Route::get('stato', 'stato')->name('stato');
        Route::get('scarica-programma', 'programma')->name('scarica');
        Route::get('{id}/file', 'file')->whereNumber('id')->name('file');
        Route::post('{id}/file', 'carica')->whereNumber('id')->name('carica');
        Route::post('{id}/rifiuta', 'rifiuta')->whereNumber('id')->name('rifiuta');
    });
});
