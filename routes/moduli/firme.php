<?php

use App\Http\Controllers\FirmaController;
use Illuminate\Support\Facades\Route;

// Qui solo le firme chieste dal protocollo: il modulo Firma digitale funziona anche senza.
// Le pagine di chi firma e il dialogo con il programma arrivano dal pacchetto: vedi config/firma-tessera.php.
Route::middleware(['auth', 'utente', 'modulo:firma', 'modulo:protocollo', 'can:personale'])->controller(FirmaController::class)->prefix('firme')->name('firme.')->group(function () {
    Route::get('{firma}/copia', 'copia')->whereNumber('firma')->name('copia');
    Route::middleware('can:protocollo')->group(function () {
        Route::post('documenti/{documento}', 'chiedi')->whereNumber('documento')->name('chiedi');
        Route::delete('{firma}', 'togli')->whereNumber('firma')->name('togli');
    });
});
