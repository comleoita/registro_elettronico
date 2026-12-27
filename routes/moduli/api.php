<?php

use App\Http\Api\Contratto;
use App\Http\Controllers as C;
use App\Http\Middleware\AccessoApi;
use Illuminate\Support\Facades\Route;

// Rotte per l'app, una per ogni voce dei file in routes/api: senza sessione, senza cookie e solo con il token.
Route::prefix(Contratto::PREFISSO)->withoutMiddleware('web')->middleware(AccessoApi::class)->group(function () {
    foreach (Contratto::rotte() as $r) {
        preg_match_all('/\{(\w+)\}/', $r['percorso'], $m);
        $rotta = Route::match([$r['metodo']], $r['percorso'], $r['azione'])->name($r['nome'])->whereNumber(array_values(array_diff($m[1], array_keys($r['testi']))));
        foreach ($r['testi'] as $parametro => $valori) {
            $rotta->whereIn($parametro, $valori);
        }
        if ($r['modulo']) {
            $rotta->middleware('modulo:'.$r['modulo']);
        }
        if ($r['permesso'] !== 'tutti') {
            $rotta->middleware('can:'.$r['permesso']);
        }
    }
});

// Descrizione delle API: non contiene dati e si legge solo quando sono accese.
Route::get('api/openapi.json', [C\ImpostazioniApiController::class, 'descrizione'])->withoutMiddleware('web')->middleware('throttle:30,1')->name('api.descrizione');

Route::middleware(['auth', 'utente'])->group(function () {
    Route::delete('profilo/app/{dispositivo}', [C\ProfiloController::class, 'scollegaApp'])->whereNumber('dispositivo')->name('profilo.app.scollega');
    Route::controller(C\ImpostazioniApiController::class)->prefix('impostazioni/api')->name('impostazioni.api.')->middleware('can:dirigenza')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('funzioni', 'funzioni')->name('funzioni');
        Route::delete('dispositivi', 'scollegaTutti')->name('dispositivi.tutti');
        Route::delete('dispositivi/{dispositivo}', 'scollega')->whereNumber('dispositivo')->name('dispositivi.scollega');
        Route::middleware('can:dirigente')->group(function () {
            Route::put('/', 'attiva')->name('attiva');
            Route::post('app', 'store')->name('app.store');
            Route::put('app/{applicazione}', 'update')->whereNumber('applicazione')->name('app.update');
            Route::delete('app/{applicazione}', 'destroy')->whereNumber('applicazione')->name('app.destroy');
        });
    });
});
