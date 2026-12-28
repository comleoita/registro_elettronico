<?php

use App\Http\Controllers as C;
use Illuminate\Support\Facades\Route;

/* Moduli per le famiglie: richieste online, autorizzazioni e consultazioni. I permessi sulle singole voci li controllano i controller. */
Route::middleware(['auth', 'utente'])->prefix('moduli')->name('moduli.')->group(function () {
    Route::controller(C\ModuloController::class)->prefix('tipi')->name('tipi.')->middleware('can:gestione')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('nuovo', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('{modulo}', 'edit')->name('edit');
        Route::put('{modulo}', 'update')->name('update');
        Route::delete('{modulo}', 'destroy')->name('destroy');
    });

    Route::controller(C\RichiestaController::class)->group(function () {
        Route::prefix('richieste')->name('richieste.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('nuova/{modulo}', 'create')->name('create');
            Route::post('nuova/{modulo}', 'store')->middleware('throttle:30,1')->name('store');
            Route::middleware('can:personale')->group(function () {
                Route::get('esporta/{formato}', 'esporta')->name('esporta');
                Route::post('insieme', 'insieme')->name('insieme');
                Route::post('{richiesta}/decisione', 'decidi')->name('decidi');
                Route::post('{richiesta}/archivia', 'archivia')->name('archivia');
                Route::post('{richiesta}/registro/{classe}', 'registra')->name('registra');
            });
            Route::get('{richiesta}', 'show')->whereNumber('richiesta')->name('show');
            Route::get('{richiesta}/pdf', 'pdf')->name('pdf');
            Route::post('{richiesta}/annulla', 'annulla')->name('annulla');
        });
        Route::middleware('can:gestione')->prefix('evacuazione')->name('evacuazione')->group(function () {
            Route::get('/', 'evacuazione');
            Route::get('esporta/{formato}', 'esportaEvacuazione')->name('.esporta');
        });
    });

    Route::controller(C\AutorizzazioneController::class)->prefix('autorizzazioni')->name('autorizzazioni.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::middleware('can:personale')->group(function () {
            Route::get('nuova', 'create')->name('create');
            Route::get('soglie', 'regole')->middleware('can:dirigenza')->name('regole');
            Route::put('soglie', 'salvaRegole')->middleware('can:dirigenza');
            Route::post('/', 'store')->name('store');
            Route::get('{autorizzazione}/modifica', 'edit')->name('edit');
            Route::put('{autorizzazione}', 'update')->name('update');
            Route::delete('{autorizzazione}', 'destroy')->name('destroy');
            foreach (['invia', 'decidi', 'pubblica', 'annulla', 'duplica', 'organizza', 'carta', 'promemoria'] as $azione) {
                Route::post("{autorizzazione}/$azione", $azione)->name($azione);
            }
            Route::get('{autorizzazione}/esporta/{formato}', 'esporta')->name('esporta');
            Route::delete('{autorizzazione}/allegati/{allegato}', 'eliminaAllegato')->whereNumber('allegato')->name('allegati.elimina');
        });
        Route::get('{autorizzazione}', 'show')->whereNumber('autorizzazione')->name('show');
        Route::post('{autorizzazione}/risposta', 'rispondi')->middleware('can:famiglia')->name('rispondi');
        Route::get('{autorizzazione}/pdf/{alunno}', 'pdf')->name('pdf');
    });

    Route::controller(C\AssembleaController::class)->prefix('assemblee')->name('assemblee.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('nuova', 'create')->name('create');
        Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
        Route::put('preavviso', 'regole')->middleware('can:dirigenza')->name('regole');
        Route::get('{assemblea}', 'show')->whereNumber('assemblea')->name('show');
        Route::post('{assemblea}/decisione', 'decidi')->middleware('can:dirigenza')->name('decidi');
        Route::post('{assemblea}/annulla', 'annulla')->name('annulla');
    });

    Route::controller(C\ConsultazioneController::class)->prefix('consultazioni')->name('consultazioni.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::middleware('can:gestione')->group(function () {
            Route::get('nuova', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::put('soglia', 'soglia')->middleware('can:dirigenza')->name('soglia');
            Route::get('{consultazione}/modifica', 'edit')->name('edit');
            Route::put('{consultazione}', 'update')->name('update');
            Route::delete('{consultazione}', 'destroy')->name('destroy');
            foreach (['pubblica', 'promemoria', 'proroga', 'chiudi'] as $azione) {
                Route::post("{consultazione}/$azione", $azione)->name($azione);
            }
            Route::get('{consultazione}/pdf', 'pdf')->name('pdf');
            Route::get('{consultazione}/esporta/{formato}', 'esporta')->name('esporta');
        });
        Route::get('{consultazione}', 'show')->whereNumber('consultazione')->name('show');
        Route::post('{consultazione}/risposta', 'rispondi')->name('rispondi');
    });
});
