<?php

use App\Http\Controllers\ModuliRegistroController;
use Illuminate\Support\Facades\Route;

// Dirigente e vicedirigenti accendono e spengono le parti del registro.
Route::middleware(['auth', 'utente', 'can:dirigenza'])->controller(ModuliRegistroController::class)->prefix('impostazioni/moduli')->name('impostazioni.moduli')->group(function () {
    Route::get('/', 'index');
    Route::put('{modulo}', 'imposta')->name('.imposta');
});
