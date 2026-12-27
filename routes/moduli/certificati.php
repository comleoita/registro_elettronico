<?php

use App\Http\Controllers\CertificatoController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'utente'])->controller(CertificatoController::class)->prefix('certificati')->name('certificati.')->group(function () {
    // Lo scaricano anche gli interessati: decide il controller.
    Route::get('{certificato}/pdf', 'pdf')->whereNumber('certificato')->name('pdf');

    Route::middleware('can:gestione')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('esporta/{formato}', 'esporta')->name('esporta');
        Route::get('nuovo', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('anteprima', 'anteprima')->name('anteprima');
        Route::get('esami', 'esami')->name('esami');
        Route::put('esami/classe/{classe}', 'salvaEsami')->name('esami.classe');
        Route::put('esami/studente/{alunno}', 'salvaEsame')->name('esami.studente');
        Route::post('{certificato}/annulla', 'annulla')->name('annulla');
        Route::post('{certificato}/invia', 'invia')->name('invia');
    });
});
