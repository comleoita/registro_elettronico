<?php

use App\Http\Controllers as C;
use Illuminate\Support\Facades\Route;

// Dialogo con i servizi esterni. I primi indirizzi li chiamano i server, senza sessione.
Route::controller(C\AccessoUnicoController::class)->name('sso.')->group(function () {
    Route::withoutMiddleware('web')->group(function () {
        Route::get('.well-known/openid-configuration', 'configurazione')->name('configurazione');
        Route::get('sso/chiavi', 'chiavi')->name('chiavi');
        Route::post('sso/token', 'token')->name('token');
        Route::post('sso/revoca', 'revoca')->middleware('throttle:60,1')->name('revoca');
        Route::match(['get', 'post'], 'sso/utente', 'utente')->name('utente');
    });
    Route::middleware('utente')->group(function () {
        Route::get('sso/autorizza', 'autorizza')->name('autorizza');
        Route::post('sso/consenso', 'conferma')->middleware('auth')->name('consenso');
        Route::get('sso/esci', 'esci')->name('esci');
    });
});

Route::middleware(['auth', 'utente', 'can:dirigente'])->controller(C\ApplicazioneController::class)->group(function () {
    Route::prefix('impostazioni/servizi-collegati')->name('impostazioni.servizi.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('account', 'completa')->name('account');
        Route::put('{applicazione}', 'update')->name('update');
        Route::post('{applicazione}/segreto', 'segreto')->name('segreto');
        Route::delete('{applicazione}', 'destroy')->name('destroy');
    });
    Route::controller(C\DominioController::class)->prefix('impostazioni/dominio')->name('impostazioni.dominio')->group(function () {
        Route::get('/', 'index');
        Route::put('/', 'salva')->name('.salva');
        Route::get('conferma', 'conferma')->name('.conferma');
        Route::middleware('throttle:15,1')->group(function () {
            Route::post('/', 'cerca')->name('.cerca');
            Route::post('cloudflare', 'collega')->name('.collega');
            Route::post('applica', 'applica')->name('.applica');
            Route::post('verifica', 'verifica')->name('.verifica');
        });
    });
    Route::controller(C\GoogleController::class)->prefix('impostazioni/google')->name('impostazioni.google')->group(function () {
        Route::get('/', 'index');
        Route::put('modo', 'modalita')->name('.modo');
        Route::put('collegamento', 'collega')->name('.collega');
        Route::post('calcola', 'calcola')->middleware('throttle:10,1')->name('.calcola');
        Route::post('applica', 'applica')->name('.applica');
        Route::post('password', 'password')->name('.password');
    });
    Route::put('utenti/{utente}/account', 'account')->name('utenti.account');
});
