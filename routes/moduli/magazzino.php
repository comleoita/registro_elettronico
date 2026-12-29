<?php

use App\Http\Controllers\Magazzino as M;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'utente', 'modulo:magazzino', 'can:magazzino'])->prefix('magazzino')->name('magazzino.')->group(function () {
    // Chi lavora a scuola: le proprie richieste e i beni affidati a sé. Decide il controller.
    Route::controller(M\PanoramicaController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('mie', 'mie')->name('mie');
        Route::get('cerca', 'cerca')->middleware('can:gestisce-magazzino')->name('cerca');
    });
    Route::controller(M\RichiesteController::class)->prefix('richieste')->name('richieste.')->group(function () {
        Route::get('nuova', 'nuova')->name('nuova');
        Route::post('/', 'store')->name('store');
        Route::get('{richiesta}', 'show')->whereNumber('richiesta')->name('show');
        Route::post('{richiesta}/annulla', 'annulla')->name('annulla');
        Route::middleware('can:gestisce-magazzino')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('{richiesta}/approva', 'approva')->name('approva');
            Route::post('{richiesta}/respingi', 'respingi')->name('respingi');
            Route::post('{richiesta}/consegna', 'consegna')->name('consegna');
            Route::post('{richiesta}/annulla-consegna', 'annullaConsegna')->name('annulla-consegna');
        });
    });
    Route::get('beni/{bene}', [M\BeniController::class, 'show'])->whereNumber('bene')->name('beni.show');
    Route::get('affidamenti/{affidamento}', [M\AffidamentiController::class, 'show'])->whereNumber('affidamento')->name('affidamenti.show');
    Route::get('affidamenti/{affidamento}/verbale', [M\AffidamentiController::class, 'verbale'])->whereNumber('affidamento')->name('affidamenti.verbale');
    Route::get('affidamenti/{affidamento}/riconsegna/{numero}', [M\AffidamentiController::class, 'riconsegna'])->whereNumber(['affidamento', 'numero'])->name('affidamenti.riconsegna');

    Route::prefix('inventario')->name('inventario.')->group(function () {
        // Sub-consegnatari: solo i beni del proprio plesso. Decide il controller.
        Route::get('plesso', [M\SegnalazioniController::class, 'plesso'])->name('plesso');
        Route::post('plesso', [M\SegnalazioniController::class, 'store'])->name('plesso.segnala');

        Route::middleware('can:vede-inventario')->group(function () {
            Route::controller(M\InventarioController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('registri/{registro}', 'registro')->whereNumber('registro')->name('registro');
                Route::get('registri/{registro}/esporta/{formato}', 'esporta')->whereNumber('registro')->whereIn('formato', ['pdf', 'xlsx', 'csv'])->name('registro.esporta');
                Route::get('registri/{registro}/giornale/{formato}', 'giornale')->whereNumber('registro')->whereIn('formato', ['pdf', 'xlsx', 'csv'])->name('registro.giornale');
                Route::get('situazione', 'situazione')->name('situazione');
                Route::get('situazione/{formato}', 'esportaSituazione')->whereIn('formato', ['pdf', 'xlsx'])->name('situazione.esporta');
            });
            Route::controller(M\DiscarichiController::class)->prefix('discarichi')->name('discarichi.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('{discarico}', 'show')->whereNumber('discarico')->name('show');
                Route::get('{discarico}/pdf/{tipo}', 'pdf')->whereNumber('discarico')->whereIn('tipo', ['provvedimento', 'relazione', 'verbale', 'avviso'])->name('pdf');
            });
            Route::controller(M\RicognizioniController::class)->prefix('ricognizioni')->name('ricognizioni.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('{ricognizione}', 'show')->whereNumber('ricognizione')->name('show');
                Route::get('{ricognizione}/verbale', 'verbale')->whereNumber('ricognizione')->name('verbale');
            });
            Route::get('segnalazioni', [M\SegnalazioniController::class, 'index'])->name('segnalazioni.index');
            Route::get('segnalazioni/prospetto', [M\SegnalazioniController::class, 'prospetto'])->name('segnalazioni.prospetto');
        });

        Route::middleware('can:tiene-inventario')->group(function () {
            Route::controller(M\InventarioController::class)->group(function () {
                Route::get('iscrivi', 'nuovo')->name('iscrivi');
                Route::post('iscrivi', 'iscrivi')->name('store');
                Route::post('beni/{bene}/correggi', 'correggi')->name('correggi');
                Route::post('beni/{bene}/annulla', 'annulla')->name('annulla');
                Route::get('impostazioni', 'impostazioni')->name('impostazioni');
                Route::put('impostazioni', 'salvaImpostazioni')->name('impostazioni.salva');
                Route::get('riporto', 'riporto')->name('riporto');
                Route::get('riporto/modello/{formato}', 'modello')->whereIn('formato', ['xlsx', 'csv'])->name('riporto.modello');
                Route::post('riporto', 'anteprima')->name('riporto.anteprima');
                Route::post('riporto/conferma', 'riporta')->name('riporto.conferma');
            });
            Route::controller(M\DiscarichiController::class)->prefix('discarichi')->name('discarichi.')->group(function () {
                Route::get('nuovo', 'nuovo')->name('nuovo');
                Route::post('/', 'store')->name('store');
                Route::put('{discarico}', 'update')->whereNumber('discarico')->name('update');
                Route::delete('{discarico}', 'destroy')->whereNumber('discarico')->name('destroy');
                Route::post('{discarico}/allegati', 'allegati')->whereNumber('discarico')->name('allegati');
                Route::delete('{discarico}/allegati/{allegato}', 'eliminaAllegato')->whereNumber(['discarico', 'allegato'])->name('allegati.elimina');
                Route::post('{discarico}/protocolla', 'protocolla')->whereNumber('discarico')->name('protocolla');
                // Il provvedimento lo firma solo il dirigente.
                Route::post('{discarico}/emetti', 'emetti')->whereNumber('discarico')->middleware('can:dirigente')->name('emetti');
            });
            Route::controller(M\RicognizioniController::class)->prefix('ricognizioni')->name('ricognizioni.')->group(function () {
                Route::post('/', 'store')->name('store');
                Route::put('{ricognizione}', 'update')->whereNumber('ricognizione')->name('update');
                Route::post('{ricognizione}/rilievi/{rilievo}', 'rileva')->whereNumber(['ricognizione', 'rilievo'])->name('rileva');
                Route::delete('{ricognizione}/rilievi/{rilievo}', 'togli')->whereNumber(['ricognizione', 'rilievo'])->name('togli');
                Route::post('{ricognizione}/trovati', 'trovati')->whereNumber('ricognizione')->name('trovati');
                Route::post('{ricognizione}/non-iscritto', 'nonIscritto')->whereNumber('ricognizione')->name('non-iscritto');
                Route::post('{ricognizione}/calcola', 'calcola')->whereNumber('ricognizione')->name('calcola');
                Route::post('{ricognizione}/aggiungi-nuovi', 'aggiungiNuovi')->whereNumber('ricognizione')->name('aggiungi');
                Route::post('{ricognizione}/chiudi', 'chiudi')->whereNumber('ricognizione')->name('chiudi');
                Route::post('{ricognizione}/protocolla', 'protocolla')->whereNumber('ricognizione')->name('protocolla');
            });
            Route::post('segnalazioni/{segnalazione}/esito', [M\SegnalazioniController::class, 'esito'])->name('segnalazioni.esito');
        });
    });

    Route::middleware('can:gestisce-magazzino')->group(function () {
        Route::controller(M\ArticoliController::class)->group(function () {
            Route::prefix('articoli')->name('articoli.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('esporta/{formato}', 'esporta')->whereIn('formato', ['pdf', 'xlsx', 'csv'])->name('esporta');
                Route::post('/', 'store')->name('store');
                Route::get('{articolo}', 'show')->whereNumber('articolo')->name('show');
                Route::put('{articolo}', 'update')->name('update');
                Route::delete('{articolo}', 'destroy')->name('destroy');
                Route::post('{articolo}/carico', 'carico')->name('carico');
                Route::post('{articolo}/scarico', 'scarico')->name('scarico');
                Route::post('{articolo}/rettifica', 'rettifica')->name('rettifica');
            });
            Route::get('movimenti', 'movimenti')->name('movimenti');
            Route::get('movimenti/esporta/{formato}', 'esportaMovimenti')->whereIn('formato', ['pdf', 'xlsx', 'csv'])->name('movimenti.esporta');
            Route::post('movimenti/{movimento}/annulla', 'annulla')->name('movimenti.annulla');
        });
        Route::controller(M\BeniController::class)->group(function () {
            Route::get('beni', 'index')->name('beni.index');
            Route::get('beni/esporta/{formato}', 'esporta')->whereIn('formato', ['pdf', 'xlsx', 'csv'])->name('beni.esporta');
            Route::post('beni', 'store')->name('beni.store');
            Route::put('beni/{bene}', 'update')->name('beni.update');
            Route::post('beni/{bene}/dismetti', 'dismetti')->name('beni.dismetti');
            Route::post('beni/{bene}/riprendi', 'riprendi')->name('beni.riprendi');
            Route::get('etichette', 'etichette')->name('etichette');
            Route::get('etichette/pdf', 'stampaEtichette')->name('etichette.pdf');
        });
        Route::controller(M\AffidamentiController::class)->prefix('affidamenti')->name('affidamenti.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('nuovo', 'nuovo')->name('nuovo');
            Route::post('/', 'store')->name('store');
            Route::post('{affidamento}/restituisci', 'restituisci')->name('restituisci');
            Route::post('{affidamento}/protocolla', 'protocolla')->name('protocolla');
        });
    });
});
