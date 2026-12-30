<?php

use App\Http\Controllers\Protocollo as P;
use Illuminate\Support\Facades\Route;

// Verifica di un documento stampato: aperta a tutti, il codice è scritto solo sulla copia.
Route::middleware(['utente', 'throttle:30,1'])->controller(P\VerificaController::class)->prefix('verifica')->group(function () {
    Route::match(['get', 'post'], '/', 'form')->name('verifica.form');
    Route::get('{codice}', 'show')->where('codice', '[0-9a-f-]+')->name('verifica');
    Route::get('{codice}/originale', 'originale')->where('codice', '[0-9a-f-]+')->name('verifica.originale');
});

Route::middleware(['auth', 'utente', 'modulo:protocollo'])->prefix('protocollo')->name('protocollo.')->group(function () {
    // Decide il controller: chi ha inviato una richiesta può scaricare la sua ricevuta e i suoi file.
    Route::controller(P\RegistrazioneController::class)->group(function () {
        Route::get('{registrazione}/ricevuta', 'ricevuta')->whereNumber('registrazione')->name('ricevuta');
        Route::get('documenti/{documento}/visualizza', 'visualizza')->whereNumber('documento')->name('documento.visualizza');
        Route::get('documenti/{documento}/{copia?}', 'documento')->whereNumber('documento')->whereIn('copia', ['originale', 'timbrato'])->name('documento');
    });

    Route::get('documenti/{documento}/contenuto', [P\AutenticitaController::class, 'contenuto'])->whereNumber('documento')->name('documento.contenuto');

    Route::middleware('can:personale')->controller(P\RegistrazioneController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{registrazione}', 'show')->whereNumber('registrazione')->name('show');
        Route::post('assegnazioni/{assegnazione}/{azione}', 'assegnazione')->whereIn('azione', ['prendi', 'concludi', 'togli', 'rifiuta', 'riassegna'])->name('assegnazione');
    });

    Route::middleware('can:protocollo')->group(function () {
        Route::controller(P\RegistrazioneController::class)->group(function () {
            Route::get('registro', 'registro')->name('registro');
            Route::get('registro/{formato}', 'esporta')->whereIn('formato', ['pdf', 'xlsx', 'csv'])->name('esporta');
            Route::get('nuovo', 'nuovo')->name('nuovo');
            Route::post('/', 'store')->name('store');
            Route::put('{registrazione}', 'varia')->whereNumber('registrazione')->name('varia');
            foreach (['annulla', 'annota', 'assegna', 'aggiungi', 'collega'] as $azione) {
                Route::post("{registrazione}/$azione", $azione)->whereNumber('registrazione')->name($azione);
            }
            Route::get('{registrazione}/foglio', 'foglio')->whereNumber('registrazione')->name('foglio');
            Route::get('{registrazione}/segnatura.xml', 'xml')->whereNumber('registrazione')->name('xml');
        });
        Route::controller(P\AutenticitaController::class)->group(function () {
            foreach (['verifica', 'conforme', 'marca', 'sigilla'] as $azione) {
                Route::post("documenti/{documento}/$azione", $azione)->whereNumber('documento')->middleware('throttle:30,1')->name("documento.$azione");
            }
            Route::get('marche/{marca}', 'token')->name('marche');
        });
        Route::controller(P\GaraController::class)->group(function () {
            Route::get('gare', 'index')->name('gare');
            Route::post('gare/apri', 'apri')->name('gare.apri');
            Route::post('{registrazione}/busta', 'store')->whereNumber('registrazione')->name('busta');
        });
        Route::post('{registrazione}/raccomandate', [P\RaccomandataController::class, 'store'])->whereNumber('registrazione')->name('raccomandate');
        Route::put('raccomandate/{raccomandata}', [P\RaccomandataController::class, 'update'])->name('raccomandate.aggiorna');
        Route::controller(P\PostaController::class)->prefix('posta')->name('posta')->group(function () {
            Route::get('scrivi', 'scrivi')->name('.scrivi');
            Route::post('scrivi', 'invia')->name('.invia');
            Route::post('leggi', 'aggiorna')->middleware('throttle:10,1')->name('.aggiorna');
            Route::post('invii/{invio}', 'riprova')->name('.riprova');
            Route::get('messaggi/{registrazione}', 'show')->whereNumber('registrazione')->name('.show');
            Route::get('{cartella?}', 'index')->whereIn('cartella', ['arrivo', 'ricevuta', 'inviata']);
        });
        Route::controller(P\PubblicazioneController::class)->group(function () {
            Route::get('pubblicazioni', 'index')->name('pubblicazioni');
            Route::post('{registrazione}/pubblica', 'store')->whereNumber('registrazione')->name('pubblica');
            Route::post('pubblicazioni/{pubblicazione}/annulla', 'annulla')->name('pubblicazioni.annulla');
        });
        Route::controller(P\AttesaController::class)->prefix('attese')->name('attese.')->group(function () {
            Route::post('/', 'carica')->name('carica');
            Route::post('protocolla', 'insieme')->name('insieme');
            Route::post('documento/{tipo}/{id}', 'documento')->whereNumber('id')->name('documento');
            Route::get('{attesa}/file/{n}', 'file')->whereNumber(['attesa', 'n'])->name('file');
            Route::get('{attesa}/file/{n}/visualizza', 'visualizza')->whereNumber(['attesa', 'n'])->name('visualizza');
            Route::delete('{attesa}', 'scarta')->name('scarta');
        });
        Route::controller(P\ArchivioController::class)->prefix('fascicoli')->name('fascicoli.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('cerca', 'cerca')->name('cerca');
            Route::post('/', 'store')->name('store');
            Route::get('studente/{alunno}', 'studente')->name('studente');
            Route::get('personale/{user}', 'personale')->name('personale');
            Route::get('{fascicolo}', 'show')->whereNumber('fascicolo')->name('show');
            Route::put('{fascicolo}', 'update')->name('update');
            Route::post('{fascicolo}/stato', 'stato')->name('stato');
            Route::post('{fascicolo}/documenti', 'inserisci')->name('inserisci');
            Route::delete('{fascicolo}/documenti/{registrazione}', 'togli')->name('togli');
            Route::get('{fascicolo}/zip', 'zip')->name('zip');
        });
        Route::post('{registrazione}/fascicoli', [P\ArchivioController::class, 'fascicola'])->whereNumber('registrazione')->name('fascicola');
        Route::controller(P\ImpostazioniController::class)->prefix('impostazioni')->name('impostazioni.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('documenti', 'documenti')->name('documenti');
            Route::put('documenti/{tipo}', 'regola')->name('regola');
            Route::post('documenti/{tipo}/recupera', 'recupera')->name('recupera');
            Route::get('titolario', 'titolario')->name('titolario');
            Route::post('titolario', 'creaVoce')->name('voci.crea');
            Route::put('titolario/{voce}', 'aggiornaVoce')->name('voci.aggiorna');
            Route::get('rubrica', 'rubrica')->name('rubrica');
            Route::post('rubrica', 'creaCorrispondente')->name('rubrica.crea');
            Route::put('rubrica/{corrispondente}', 'aggiornaCorrispondente')->name('rubrica.aggiorna');
            Route::delete('rubrica/{corrispondente}', 'eliminaCorrispondente')->name('rubrica.elimina');
            Route::delete('modelli/{modello}', 'eliminaModello')->name('modelli.elimina');
            Route::get('conservazione', 'conservazione')->name('conservazione');
            Route::get('giornalieri/{giornaliero}', 'giornaliero')->name('giornaliero');
            Route::post('versamenti', 'versamento')->name('versamento');
            Route::put('versamenti/{versamento}', 'consegna')->name('consegna');
            Route::post('emergenze', 'apriEmergenza')->name('emergenza');
            Route::put('emergenze/{emergenza}', 'chiudiEmergenza')->name('emergenza.chiudi');
            Route::post('emergenze/{emergenza}/giorno', 'giornoEmergenza')->name('emergenza.giorno');
            Route::get('emergenze/modulo', 'moduloEmergenza')->name('emergenza.modulo');
            Route::get('manuale', 'manuale')->name('manuale');
            Route::controller(P\ScartoController::class)->middleware('can:gestione')->prefix('scarti')->name('scarti')->group(function () {
                Route::get('/', 'index');
                Route::post('/', 'store')->name('.crea');
                Route::get('{scarto}', 'show')->name('.show');
                Route::get('{scarto}/elenco', 'elenco')->name('.elenco');
                Route::put('righe/{riga}', 'riga')->name('.riga');
                Route::post('{scarto}/{azione}', 'avanza')->whereIn('azione', ['invia', 'autorizza', 'annulla', 'esegui'])->name('.avanza');
            });
            Route::middleware('can:dirigenza')->group(function () {
                Route::get('servizi', [P\ServiziController::class, 'index'])->name('servizi');
                Route::post('servizi/marca/prova', [P\ServiziController::class, 'provaMarca'])->middleware('throttle:5,1')->name('servizi.prova');
                Route::put('servizi/{servizio}', [P\ServiziController::class, 'salva'])->whereIn('servizio', ['marca', 'sigillo', 'conservatore'])->name('servizi.salva');
                Route::post('versamenti/{versamento}/invia', [P\ServiziController::class, 'invia'])->name('versamento.invia');
                Route::get('timbro', 'timbro')->name('timbro');
                Route::put('timbro', 'salvaTimbro');
                Route::post('timbro/prova', 'provaTimbro')->name('timbro.prova');
                Route::get('dati', 'dati')->name('dati');
                Route::put('dati', 'salvaDati');
                Route::get('persone', 'persone')->name('persone');
                Route::post('persone', 'daiPermesso')->name('persone.dai');
                Route::delete('persone/{incarico}', 'togliPermesso')->name('persone.togli');
            });
        });
    });
});
