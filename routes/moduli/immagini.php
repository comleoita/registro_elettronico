<?php

use App\Http\Controllers\ImmagineTestoController;
use Illuminate\Support\Facades\Route;

// Immagini nei testi dei documenti. Chi le vede lo decide il documento: quelle di una circolare messa sul sito servono anche ai visitatori.
Route::controller(ImmagineTestoController::class)->prefix('immagini-testo')->name('immagini-testo.')->middleware('utente')->group(function () {
    Route::get('{immagine}', 'mostra')->name('mostra');
    Route::middleware(['auth', 'throttle:60,1'])->group(function () {
        Route::post('/', 'carica')->name('carica');
        Route::post('da-indirizzo', 'scarica')->name('scarica');
        Route::post('da-raccolta', 'daRaccolta')->middleware('can:sito')->name('raccolta');
    });
});
