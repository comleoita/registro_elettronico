<?php

use App\Http\Controllers\UfficioDsgaController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'utente', 'can:ufficio-dsga'])->controller(UfficioDsgaController::class)->prefix('ufficio-dsga')->name('dsga.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('scadenze', 'salva')->name('salva');
    Route::post('scadenze/fatta', 'fatta')->name('fatta');
    Route::delete('scadenze/{scadenza}', 'elimina')->whereNumber('scadenza')->name('elimina');
});
