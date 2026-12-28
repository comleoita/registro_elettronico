<?php

use App\Http\Controllers\Aule as A;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'utente', 'modulo:aule'])->prefix('aule')->name('aule.')->group(function () {
    Route::middleware('can:gestione')->group(function () {
        Route::get('/', A\PanoramicaController::class)->name('index');
    });
});
