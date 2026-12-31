<?php

use App\Http\Controllers\TestataController;
use App\Support\Testata;
use Illuminate\Support\Facades\Route;

// Testata dei documenti: la compongono dirigente e vicedirigenti.
Route::middleware(['auth', 'utente', 'can:dirigenza'])->controller(TestataController::class)->prefix('impostazioni/testata')->name('impostazioni.testata')->group(function () {
    Route::get('/', 'index');
    Route::put('/', 'salva');
    Route::delete('/', 'ripristina');
    Route::post('anteprima', 'anteprima')->name('.anteprima');
    Route::post('immagini', 'carica')->name('.carica');
    Route::get('immagini/{file}', 'immagine')->where('file', '[A-Za-z0-9]{40}\.(png|jpg)')->name('.immagine');
    Route::get('caratteri/{fonte}', 'fonte')->whereIn('fonte', Testata::FONTI)->name('.fonte');
});
