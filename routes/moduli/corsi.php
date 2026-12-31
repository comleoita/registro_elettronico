<?php

use App\Http\Controllers\Corsi as C;
use Illuminate\Support\Facades\Route;

/* Classe virtuale. Chi può fare cosa dipende dal singolo corso: lo controllano i controller con le regole di App\Models\Corsi\Corso. */
Route::middleware(['auth', 'utente', 'modulo:corsi'])->prefix('corsi')->name('corsi.')->group(function () {
    Route::controller(C\CorsoController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('da-fare', 'daFare')->name('da-fare');
        Route::get('da-correggere', 'daCorreggere')->middleware('can:conduce-corsi')->name('da-correggere');
        Route::get('cattedra/{cattedra}', 'cattedra')->name('cattedra');
        Route::get('nuovo', 'crea')->name('crea');
        Route::post('/', 'salva')->name('salva');
        Route::put('gruppi/{gruppo}', 'aggiornaGruppo')->name('gruppi.aggiorna');
        Route::delete('gruppi/{gruppo}', 'eliminaGruppo')->name('gruppi.elimina');
        Route::prefix('{corso}')->whereNumber('corso')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('persone', 'persone')->name('persone');
            Route::get('valutazioni', 'valutazioni')->name('valutazioni');
            Route::put('/', 'aggiorna')->name('aggiorna');
            Route::delete('/', 'elimina')->name('elimina');
            Route::post('archivia', 'archivia')->name('archivia');
            Route::post('persone', 'aggiungiPersona')->name('persone.aggiungi');
            Route::delete('persone', 'togliPersona')->name('persone.togli');
            Route::post('gruppi', 'creaGruppo')->name('gruppi.crea');
        });
    });

    Route::controller(C\BachecaController::class)->group(function () {
        Route::post('{corso}/annunci', 'pubblica')->whereNumber('corso')->name('annunci.pubblica');
        Route::get('annunci/{annuncio}', 'modifica')->name('annunci.modifica');
        Route::put('annunci/{annuncio}', 'aggiorna')->name('annunci.aggiorna');
        Route::delete('annunci/{annuncio}', 'elimina')->name('annunci.elimina');
        Route::post('annunci/{annuncio}/commenti', 'commenta')->middleware('throttle:30,1')->name('annunci.commenta');
        Route::put('commenti/{commento}', 'nascondi')->name('commenti.nascondi');
        Route::delete('commenti/{commento}', 'eliminaCommento')->name('commenti.elimina');
    });

    Route::controller(C\ElementoController::class)->group(function () {
        Route::prefix('{corso}')->whereNumber('corso')->group(function () {
            Route::get('lezioni', 'lezioni')->name('lezioni');
            Route::get('compiti', 'compiti')->name('compiti');
            Route::get('aggiungi/{tipo}', 'crea')->whereIn('tipo', ['materiale', 'compito', 'quiz'])->name('aggiungi');
            Route::post('elementi', 'salva')->name('elementi.salva');
            Route::post('argomenti', 'creaArgomento')->name('argomenti.crea');
            Route::get('riusa', 'riusa')->name('riusa');
            Route::post('riusa', 'copia')->name('copia');
        });
        Route::put('argomenti/{argomento}', 'aggiornaArgomento')->name('argomenti.aggiorna');
        Route::post('argomenti/{argomento}/sposta', 'spostaArgomento')->name('argomenti.sposta');
        Route::delete('argomenti/{argomento}', 'eliminaArgomento')->name('argomenti.elimina');
        Route::get('allegati/{allegato}/apri', 'apri')->name('apri');
        Route::prefix('elementi/{elemento}')->name('elementi.')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('modifica', 'modifica')->name('modifica');
            Route::put('/', 'aggiorna')->name('aggiorna');
            Route::delete('/', 'elimina')->name('elimina');
            Route::post('pubblica', 'pubblica')->name('pubblica');
            Route::post('sposta', 'sposta')->name('sposta');
            Route::get('materiale/{allegato}', 'materiale')->name('materiale');
        });
    });

    Route::controller(C\ConsegnaController::class)->prefix('elementi/{elemento}')->group(function () {
        Route::put('consegna', 'salva')->name('consegna');
        Route::post('ritira', 'ritira')->name('ritira');
        Route::post('restituisci', 'restituisci')->name('restituisci');
        Route::post('registro', 'registro')->name('registro');
        Route::get('zip', 'zip')->name('zip');
        Route::get('consegne/{alunno}', 'mostra')->name('correggi');
        Route::put('consegne/{alunno}', 'valuta')->name('valuta');
        Route::post('consegne/{alunno}/messaggi', 'messaggio')->middleware('throttle:30,1')->name('messaggio');
        Route::post('consegne/{alunno}/tentativo', 'altroTentativo')->name('altro-tentativo');
    });

    Route::controller(C\QuizController::class)->group(function () {
        Route::get('elementi/{elemento}/domande', 'domande')->name('domande');
        Route::get('elementi/{elemento}/domande/nuova', 'crea')->name('domande.crea');
        Route::post('elementi/{elemento}/domande', 'salva')->name('domande.salva');
        Route::post('elementi/{elemento}/domande/archivio', 'daArchivio')->name('domande.archivio');
        Route::post('elementi/{elemento}/domande/importa', 'importa')->middleware('throttle:20,1')->name('domande.importa');
        Route::get('domande/{domanda}', 'modifica')->whereNumber('domanda')->name('domande.modifica');
        Route::put('domande/{domanda}', 'aggiorna')->whereNumber('domanda')->name('domande.aggiorna');
        Route::delete('domande/{domanda}', 'elimina')->whereNumber('domanda')->name('domande.elimina');
        Route::post('domande/{domanda}/sposta', 'sposta')->name('domande.sposta');
        Route::get('domande/esempio.json', 'esempio')->middleware('can:personale')->name('domande.esempio');
        Route::middleware('can:conduce-corsi')->group(function () {
            Route::get('domande', 'archivio')->name('archivio');
            Route::post('domande/importa', 'importaInArchivio')->middleware('throttle:20,1')->name('archivio.importa');
            Route::get('domande/nuova', 'creaInArchivio')->name('archivio.crea');
            Route::post('domande', 'salvaInArchivio')->name('archivio.salva');
        });
        Route::post('elementi/{elemento}/inizia', 'inizia')->name('inizia');
        Route::get('tentativi/{tentativo}', 'svolgi')->name('tentativi.show');
        Route::put('tentativi/{tentativo}', 'risposte')->name('tentativi.salva');
        Route::post('tentativi/{tentativo}', 'consegna')->name('tentativi.consegna');
    });

    Route::controller(C\GrigliaController::class)->prefix('griglie')->middleware('can:conduce-corsi')->group(function () {
        Route::get('/', 'index')->name('griglie');
        Route::get('nuova', 'crea')->name('griglie.crea');
        Route::post('/', 'salva')->name('griglie.salva');
        Route::get('{griglia}', 'modifica')->name('griglie.modifica');
        Route::put('{griglia}', 'aggiorna')->name('griglie.aggiorna');
        Route::delete('{griglia}', 'elimina')->name('griglie.elimina');
    });
});
