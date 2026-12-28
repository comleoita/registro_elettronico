<?php

use App\Http\Controllers\FirmaController;
use Illuminate\Support\Facades\Route;

// Le pagine di chi firma e il dialogo con il programma arrivano dal pacchetto: vedi config/firma-tessera.php.
Route::middleware(['auth', 'utente', 'modulo:firma', 'can:personale'])->controller(FirmaController::class)->prefix('firme')->name('firme.')->group(function () {
    Route::get('{firma}/copia', 'copia')->whereNumber('firma')->name('copia');
    Route::middleware('can:protocollo')->group(function () {
        Route::post('documenti/{documento}', 'chiedi')->whereNumber('documento')->name('chiedi');
        Route::delete('{firma}', 'togli')->whereNumber('firma')->name('togli');
    });
});
