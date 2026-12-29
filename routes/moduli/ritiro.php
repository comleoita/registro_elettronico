<?php

use App\Http\Controllers\RitiroAlunniController;
use Illuminate\Support\Facades\Route;

// Chi vede e chi può delegare lo decide il controller.
Route::middleware(['auth', 'utente'])->controller(RitiroAlunniController::class)->prefix('ritiro-alunni')->name('ritiro.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('studenti/{alunno}', 'store')->name('store');
    Route::put('studenti/{alunno}', 'alunno')->name('alunno');
    Route::put('deleghe/{delega}', 'decidi')->name('decidi');
    Route::delete('deleghe/{delega}', 'revoca')->name('revoca');
});
