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
