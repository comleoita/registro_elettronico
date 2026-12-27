<?php

use App\Http\Controllers\ElezioneController;
use App\Http\Controllers\VotoElezioneController;
use Illuminate\Support\Facades\Route;

// Elezioni degli organi collegiali. Commissione ed elettori si riconoscono dentro i controller.

// A scuola, per chi non ha le credenziali: si entra con il codice della commissione.
Route::controller(VotoElezioneController::class)->prefix('elezioni/seggio')->name('elezioni.seggio')->middleware('modulo:elezioni')->group(function () {
    Route::get('/', 'seggio');
    Route::post('codice', 'entra')->middleware('throttle:10,1')->name('.codice');
    Route::post('voto', 'votaAlSeggio')->name('.vota');
});

Route::middleware(['auth', 'utente', 'modulo:elezioni'])->prefix('elezioni')->name('elezioni.')->group(function () {
    Route::controller(VotoElezioneController::class)->group(function () {
        Route::get('vota/{elettore}', 'mostra')->name('vota');
        Route::post('vota/{elettore}', 'vota')->name('vota.invia');
        Route::get('vota/{elettore}/ricevuta', 'ricevuta')->name('ricevuta');
    });
    Route::controller(ElezioneController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::middleware('can:dirigenza')->group(function () {
            Route::get('nuova', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::post('attiva/{tipo}', 'attiva')->name('attiva');
            Route::get('persone', 'persone')->name('persone');
            Route::get('{elezione}/modifica', 'edit')->name('edit');
            Route::put('{elezione}', 'update')->name('update');
            Route::delete('{elezione}', 'destroy')->name('destroy');
            Route::post('{elezione}/indici', 'indici')->name('indici');
            Route::post('{elezione}/proroga', 'proroga')->name('proroga');
            Route::post('{elezione}/annulla', 'annulla')->name('annulla');
            Route::put('elenchi/{collegio}', 'posti')->name('posti');
            Route::put('{elezione}/commissione', 'commissione')->name('commissione');
            Route::post('{elezione}/proclama', 'proclama')->name('proclama');
            Route::delete('{elezione}/schede', 'eliminaSchede')->name('schede.elimina');
            Route::post('nomine/{nomina}/sostituisci', 'sostituisci')->name('nomine.sostituisci');
        });
        Route::get('nomine/{nomina}/decreto', 'decreto')->name('nomine.decreto');
        Route::get('{elezione}', 'show')->whereNumber('elezione')->name('show');
        Route::post('{elezione}/manifesto', 'manifesto')->name('manifesto');
        Route::post('{elezione}/scrutinio', 'scrutina')->name('scrutina');
        Route::put('{elezione}/osservazioni', 'osservazioni')->name('osservazioni');
        Route::get('{elezione}/documenti/{documento}', 'documento')->whereIn('documento', ['manifesto', 'verbale', 'eletti'])->name('documento');
        Route::put('{elezione}/seggio', 'opzioniSeggio')->whereNumber('elezione')->name('seggio.opzioni');
        Route::get('{elezione}/tagliandi/{formato}', 'tagliandi')->whereIn('formato', ['a4', 'a3'])->name('tagliandi');
        Route::get('{elezione}/elettori', 'elettori')->name('elettori');
        Route::post('{elezione}/elettori/trova', 'trova')->name('elettori.trova');
        Route::post('elenchi/{collegio}/elettori', 'aggiungiElettore')->name('elettori.aggiungi');
        Route::get('elenchi/{collegio}/cerca', 'elettoriPerNome')->name('elettori.cerca');
        Route::get('elenchi/{collegio}/lista', 'nuovaLista')->name('liste.nuova');
        Route::post('elenchi/{collegio}/lista', 'salvaLista')->name('liste.store');
        Route::post('elenchi/{collegio}/candidatura', 'candidatura')->name('candidature.store');
        Route::post('elettori/{elettore}/escludi', 'escludi')->name('elettori.escludi');
        Route::post('elettori/{elettore}/codice', 'codice')->name('elettori.codice');
        Route::post('liste/{lista}/firma', 'firma')->name('liste.firma');
        Route::post('liste/{lista}/presenta', 'presenta')->name('liste.presenta');
        Route::post('liste/{lista}/convalida', 'convalidaLista')->name('liste.convalida');
        Route::delete('liste/{lista}', 'eliminaLista')->name('liste.elimina');
        Route::post('candidati/{candidato}/risposta', 'rispondi')->name('candidati.risposta');
        Route::post('candidati/{candidato}/convalida', 'convalidaCandidato')->name('candidati.convalida');
        Route::delete('candidati/{candidato}', 'ritira')->name('candidati.ritira');
    });
});
