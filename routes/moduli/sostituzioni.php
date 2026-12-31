<?php

use App\Http\Controllers\SostituzioneController;
use Illuminate\Support\Facades\Route;

// Pannello delle sostituzioni giornaliere: solo dirigente e vicedirigenti.

// Foglio del giorno per docenti e studenti, se la dirigenza lo ha deciso: lo controlla il controller.
Route::middleware(['auth', 'utente', 'modulo:sostituzioni'])->controller(SostituzioneController::class)->group(function () {
    Route::get('sostituzioni-del-giorno', 'giorno')->name('sostituzioni.giorno');
    Route::get('sostituzioni-del-giorno/pdf', 'giornoPdf')->name('sostituzioni.giorno.pdf');
});

Route::middleware(['auth', 'utente', 'modulo:sostituzioni', 'can:dirigenza'])->controller(SostituzioneController::class)->prefix('sostituzioni')->name('sostituzioni.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('ore', 'store')->name('store');
    Route::delete('ore/{supplenza}', 'destroy')->name('destroy');
    Route::post('genera', 'genera')->name('genera');
    Route::post('azzera', 'azzera')->name('azzera');
    Route::post('avvisa', 'avvisa')->name('avvisa');
    Route::post('orario-ridotto', 'riduci')->name('riduci');
    Route::delete('orario-ridotto/{variazione}', 'ripristina')->name('ripristina');
    Route::get('stampa/{quale}', 'stampa')->whereIn('quale', ['esporre', 'dirigenza'])->name('stampa');
    Route::get('esporta/{formato}', 'esporta')->whereIn('formato', ['pdf', 'xlsx', 'csv'])->name('esporta');
});
