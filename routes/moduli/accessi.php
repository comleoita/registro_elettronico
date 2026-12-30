<?php

use App\Http\Controllers as C;
use Illuminate\Support\Facades\Route;

// Avvisi, profilo, password dimenticata, codice temporaneo, accesso con Google, SPID e CIE.

Route::controller(C\AccessoController::class)->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('password-dimenticata', 'dimenticata')->name('recupero.form');
        Route::post('password-dimenticata', 'richiediPassword')->name('recupero.richiedi');
        Route::get('accesso/codice', 'codice')->name('accesso.codice');
        Route::post('accesso/codice', 'verificaCodice');
        Route::get('accesso/scelta', 'scelta')->name('accesso.scelta');
        Route::post('accesso/scelta', 'scegli');
        Route::middleware('throttle:60,1')->whereIn('fornitore', ['google', 'spid', 'cie', 'cns'])->group(function () {
            Route::get('accesso/{fornitore}', 'esterno')->name('accesso.esterno');
            Route::get('accesso/{fornitore}/ritorno', 'ritorno')->name('accesso.ritorno');
        });
    });
    // Dalla libreria SPID e CIE della scuola, senza sessione: la protegge la firma, controllata al passo successivo.
    Route::post('accesso/{fornitore}/risposta', 'identita')->whereIn('fornitore', ['spid', 'cie'])->withoutMiddleware('web')->middleware('throttle:120,1')->name('accesso.identita');
    Route::get('accesso/cns/carta', 'carta')->withoutMiddleware('web')->middleware('throttle:60,1')->name('accesso.carta');
    Route::get('nuova-password/{codice}', 'nuovaPassword')->where('codice', '[a-f0-9]{48}')->name('recupero.nuova');
    Route::post('nuova-password', 'salvaNuovaPassword')->middleware('throttle:30,1')->name('recupero.salva');
});

// Chiamato da Telegram: niente sessione né CSRF, lo protegge il segreto nell'intestazione.
Route::post('telegram/webhook', [C\ServiziController::class, 'webhook'])->withoutMiddleware('web')->name('telegram.webhook');

Route::middleware(['auth', 'utente'])->group(function () {
    Route::get('accesso/profili', [C\AccessoController::class, 'profili'])->name('accesso.profili');
    Route::post('accesso/profili', [C\AccessoController::class, 'cambiaProfilo']);
    Route::controller(C\AvvisoController::class)->prefix('avvisi')->name('avvisi.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('letti', 'letti')->name('letti');
        Route::get('agenda/{classe}', 'agenda')->middleware('can:famiglia')->name('agenda');
        Route::get('{avviso}/apri', 'apri')->name('apri');
    });

    Route::controller(C\ProfiloController::class)->prefix('profilo')->name('profilo.')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('codice', 'codice')->name('codice');
        Route::get('codice-fiscale', 'fiscale')->name('fiscale');
        Route::get('codice/recupero', 'recupero')->name('codice.recupero');
        Route::get('email/{codice}', 'confermaEmail')->where('codice', '[a-f0-9]{48}')->name('email.conferma');
        // Il limite frena anche chi, da una sessione lasciata aperta, prova a indovinare la password.
        Route::middleware('throttle:15,1')->group(function () {
            Route::post('codice-fiscale', 'salvaFiscale')->name('fiscale.salva');
            Route::post('email', 'email')->name('email');
            Route::post('email/{codice}', 'salvaEmail')->where('codice', '[a-f0-9]{48}')->name('email.salva');
            Route::put('notifiche', 'notifiche')->name('notifiche');
            Route::post('telegram', 'collegaTelegram')->name('telegram');
            Route::delete('telegram', 'scollegaTelegram')->name('telegram.scollega');
            Route::post('codice', 'attivaCodice')->name('codice.attiva');
            Route::delete('codice', 'disattivaCodice')->name('codice.disattiva');
            Route::post('codice/recupero', 'nuoviRecuperi')->name('codice.rigenera');
            Route::delete('google', 'scollegaGoogle')->name('google.scollega');
            Route::delete('sessioni', 'chiudiSessioni')->name('sessioni.chiudi');
            Route::delete('sessioni/{sessione}', 'chiudiSessione')->name('sessione.chiudi');
        });
    });

    Route::middleware('can:dirigenza')->group(function () {
        Route::controller(C\PostaController::class)->prefix('impostazioni/posta')->name('impostazioni.posta')->whereIn('casella', ['peo', 'pec'])->group(function () {
            Route::put('registro', 'registro')->name('.registro');
            Route::post('registro/prova', 'provaRegistro')->name('.registro.prova');
            Route::get('/', 'index');
            Route::put('{casella}', 'update')->name('.salva');
            Route::post('{casella}/prova-arrivo', 'provaArrivo')->middleware('throttle:10,1')->name('.arrivo');
            Route::post('{casella}/prova-invio', 'provaInvio')->middleware('throttle:10,1')->name('.invio');
        });
        Route::post('utenti/{utente}/azzera-codice', [C\ProfiloController::class, 'azzera'])->name('utenti.azzeraCodice');
        Route::controller(C\ServiziController::class)->prefix('impostazioni')->name('impostazioni.')->group(function () {
            Route::get('notifiche', 'notifiche')->name('notifiche');
            Route::put('notifiche/orari', 'salvaOrari')->name('notifiche.orari');
            Route::put('notifiche/telegram', 'salvaTelegram')->name('notifiche.telegram');
            Route::put('notifiche/sms', 'salvaSms')->name('notifiche.sms');
            Route::get('accessi', 'accessi')->name('accessi');
            Route::put('accessi/codice', 'salvaCodice')->name('accessi.codice');
            Route::put('accessi/propria', 'salvaPropria')->middleware('can:dirigente')->name('accessi.propria');
            Route::put('accessi/cns', 'salvaCns')->middleware('can:dirigente')->name('accessi.cns');
            Route::put('accessi/{fornitore}', 'salvaFornitore')->whereIn('fornitore', ['google', 'spid'])->middleware('can:dirigente')->name('accessi.fornitore');
            Route::middleware('throttle:10,1')->group(function () {
                Route::post('notifiche/telegram/prova', 'provaTelegram')->name('notifiche.provaTelegram');
                Route::post('notifiche/sms/prova', 'provaSms')->name('notifiche.provaSms');
                Route::post('accessi/{fornitore}/prova', 'provaFornitore')->whereIn('fornitore', ['google', 'spid'])->name('accessi.prova');
            });
        });
    });
});
