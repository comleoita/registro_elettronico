<?php

use App\Http\Controllers as C;
use App\Services\SchedePersone;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('login', [C\AccessoController::class, 'form'])->name('login');
    Route::post('login', [C\AccessoController::class, 'login']);
});

// Orario delle lezioni: consultabile da tutti (la scuola può limitarlo a chi ha accesso).
Route::get('orari', [C\OrarioController::class, 'index'])->middleware('modulo:orario')->name('orari');
Route::get('orari/stampa/{tipo}/{id?}', [C\OrarioController::class, 'stampa'])->whereIn('tipo', ['classe', 'docente', 'aula', 'quadro'])->whereNumber('id')->middleware(['modulo:orario', 'throttle:30,1'])->name('orari.stampa');

// Con l'accesso si apre il registro; senza, il sito della scuola oppure, se non è attivo, la pagina di accesso.
Route::get('/', C\HomeController::class)->middleware('utente')->name('home');

Route::get('logo-scuola', [C\ImpostazioniController::class, 'logo'])->name('logo');

Route::middleware(['auth', 'utente'])->group(function () {
    Route::post('logout', [C\AccessoController::class, 'logout'])->name('logout');
    Route::controller(C\ImpostazioniController::class)->prefix('impostazioni')->middleware('can:personale')->group(function () {
        Route::get('istituto', 'istituto')->name('impostazioni.istituto');
        Route::put('istituto', 'salvaIstituto');
    });
    Route::get('password', [C\AccessoController::class, 'modificaPassword'])->name('password.modifica');
    Route::put('password', [C\AccessoController::class, 'aggiornaPassword'])->middleware('throttle:10,1')->name('password.aggiorna');
    Route::get('allegati/{allegato}', C\AllegatoController::class)->name('allegati.scarica');

    // Circolari e comunicazioni: lettura per tutti i destinatari, gestione per il personale.
    Route::controller(C\CircolareController::class)->prefix('circolari')->name('circolari.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::middleware('can:personale')->group(function () {
            Route::get('nuova', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('{circolare}/modifica', 'edit')->name('edit');
            Route::put('{circolare}', 'update')->name('update');
            Route::post('{circolare}/pubblica', 'pubblica')->name('pubblica');
            Route::post('{circolare}/ritira', 'ritira')->name('ritira');
            Route::post('{circolare}/sito', 'sito')->name('sito');
            Route::post('{circolare}/aggiorna-destinatari', 'aggiorna')->name('aggiorna');
            Route::get('{circolare}/prese-visione/{formato}', 'esporta')->name('esporta');
            Route::delete('{circolare}', 'destroy')->name('destroy');
        });
        Route::get('{circolare}', 'show')->name('show');
        Route::get('{circolare}/pdf', 'pdf')->name('pdf');
        Route::post('{circolare}/risposta', 'rispondi')->name('rispondi');
    });

    // Attività extrascolastiche: ogni metodo controlla chi è referente, docente del corso, coordinatore o famiglia.
    Route::controller(C\AttivitaController::class)->prefix('attivita')->name('attivita.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('attestati/{attestato}', 'attestato')->name('attestato');
        Route::middleware('can:gestione')->group(function () {
            Route::get('nuova', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::delete('{attivita}', 'destroy')->name('destroy');
        });
        Route::middleware('can:personale')->group(function () {
            Route::post('attestati/{attestato}/annulla', 'annulla')->name('attestato.annulla');
            Route::get('incontri/{incontro}', 'incontro')->name('incontro');
            Route::put('incontri/{incontro}', 'presenze')->name('presenze');
            Route::delete('incontri/{incontro}', 'eliminaIncontro')->name('incontro.elimina');
            Route::get('{attivita}', 'show')->name('show');
            Route::get('{attivita}/modifica', 'edit')->name('edit');
            Route::put('{attivita}', 'update')->name('update');
            Route::post('{attivita}/concludi', 'concludi')->name('concludi');
            Route::post('{attivita}/scuola-lavoro', 'confermaFsl')->name('fsl');
            Route::post('{attivita}/gruppi', 'aggiungiGruppo')->name('gruppi');
            Route::delete('{attivita}/gruppi/{gruppo}', 'eliminaGruppo')->name('gruppi.elimina');
            Route::post('{attivita}/studenti', 'iscrivi')->name('iscrivi');
            Route::put('{attivita}/studenti/{alunno}', 'sposta')->name('alunni.sposta');
            Route::delete('{attivita}/studenti/{alunno}', 'rimuovi')->name('alunni.rimuovi');
            Route::post('{attivita}/incontri', 'aggiungiIncontri')->name('incontri');
            Route::post('{attivita}/modello', 'modello')->name('modello');
            Route::get('{attivita}/anteprima', 'anteprima')->name('anteprima');
            Route::post('{attivita}/attestati', 'emetti')->name('emetti');
            Route::get('{attivita}/presenze/{formato}', 'esporta')->name('esporta');
        });
    });

    // Riunioni degli organi collegiali: convocazioni, votazioni, verbali e firme. I permessi dipendono dal ruolo nella riunione.
    Route::prefix('riunioni')->name('riunioni.')->group(function () {
        Route::controller(C\TipoRiunioneController::class)->prefix('tipi')->name('tipi.')->middleware('can:gestione')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('{tipo}', 'update')->name('update');
            Route::post('messaggi', 'creaMessaggio')->name('messaggi.store');
            Route::put('messaggi/{messaggio}', 'aggiornaMessaggio')->name('messaggi.update');
            Route::delete('messaggi/{messaggio}', 'eliminaMessaggio')->name('messaggi.destroy');
            Route::post('{tipo}/duplica', 'duplica')->name('duplica');
            Route::delete('{tipo}', 'destroy')->name('destroy');
        });
        Route::controller(C\VotazioneController::class)->group(function () {
            Route::get('delibere', 'delibere')->name('delibere');
            Route::get('delibere/esporta/{formato}', 'esporta')->name('delibere.esporta');
            Route::get('delibere/{delibera}/pdf', 'pdfDelibera')->name('delibere.pdf');
            Route::put('delibere/{delibera}', 'aggiornaDelibera')->name('delibere.update');
            Route::delete('delibere/{delibera}', 'eliminaDelibera')->name('delibere.destroy');
            Route::post('votazioni/{votazione}/avvia', 'avvia')->name('votazioni.avvia');
            Route::post('votazioni/{votazione}/vota', 'vota')->name('votazioni.vota');
            Route::post('votazioni/{votazione}/registra', 'registra')->name('votazioni.registra');
            Route::post('votazioni/{votazione}/chiudi', 'chiudi')->name('votazioni.chiudi');
            Route::delete('votazioni/{votazione}', 'destroy')->name('votazioni.destroy');
            Route::get('{riunione}/votazioni', 'stato')->name('votazioni.stato');
            Route::post('{riunione}/votazioni', 'store')->name('votazioni.store');
            Route::post('{riunione}/delibere', 'creaDelibera')->name('delibere.store');
        });
        Route::controller(C\RiunioneController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('documenti', 'documenti')->name('documenti');
            Route::post('scrutinio/{scrutinio}', 'daScrutinio')->middleware('can:personale')->name('daScrutinio');
            Route::get('firma', 'libroFirma')->name('firma');
            Route::post('firma', 'firma')->middleware('throttle:10,1')->name('firma.salva');
            Route::middleware('can:personale')->group(function () {
                Route::get('nuova', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::post('convoca', 'convocaMolte')->name('convocaMolte');
            });
            Route::get('{riunione}', 'show')->name('show');
            Route::put('{riunione}', 'update')->name('update');
            Route::delete('{riunione}', 'destroy')->name('destroy');
            foreach (['partecipanti', 'odg', 'convoca', 'annulla', 'avvia', 'appello', 'discussione', 'verbale', 'riapri', 'allegati', 'live', 'partecipa', 'esci', 'tabellone'] as $azione) {
                Route::post("{riunione}/$azione", $azione)->name($azione);
            }
            Route::delete('{riunione}/allegati/{allegato}', 'eliminaAllegato')->name('allegati.elimina');
            Route::get('{riunione}/pdf/{documento}', 'pdf')->whereIn('documento', ['convocazione', 'verbale', 'presenze', 'firme'])->name('pdf');
        });
    });

    // Modelli dei documenti: elenco al dirigente, singolo modello anche al referente dell'attività.
    Route::controller(C\ModelloController::class)->prefix('modelli')->name('modelli.')->middleware('can:personale')->group(function () {
        Route::get('/', 'index')->middleware('can:dirigente')->name('index');
        Route::get('{modello}', 'edit')->name('edit');
        Route::put('{modello}', 'update')->name('update');
        Route::post('{modello}/duplica', 'duplica')->name('duplica');
        Route::post('{modello}/principale', 'principale')->name('principale');
        Route::post('{modello}/anteprima', 'anteprima')->name('anteprima');
        Route::post('{modello}/ripristina', 'ripristina')->name('ripristina');
        Route::delete('{modello}', 'destroy')->name('destroy');
    });

    // Area riservata a studenti e genitori.
    Route::middleware(['modulo:registro', 'can:famiglia'])->controller(C\FamigliaController::class)->prefix('famiglia')->name('famiglia.')->group(function () {
        Route::post('giustifica/{evento}', 'giustifica')->name('giustifica');
        Route::delete('prenotazioni/{prenotazione}', 'disdici')->name('disdici');
        Route::post('{alunno}/colloqui/{disponibilita}', 'prenota')->name('prenota');
        Route::get('{alunno}/{sezione?}', 'show')->name('show');
    });
    Route::get('scrutini/{scrutinio}/pagella/{alunno}', [C\ScrutinioController::class, 'pagella'])->name('scrutini.pagella');

    Route::middleware('can:personale')->group(function () {
        Route::controller(C\RegistroController::class)->prefix('registro')->name('registro.')->middleware('modulo:registro')->group(function () {
            Route::get('{classe}/studenti/{alunno}', 'studente')->name('studente');
            Route::get('/', 'index')->name('index');
            Route::get('{classe}', 'show')->name('show');
            Route::get('{classe}/argomenti', 'argomenti')->name('argomenti');
            Route::post('{classe}/firma', 'firma')->name('firma');
            Route::post('{classe}/presenza', 'presenza')->name('presenza');
            Route::post('{classe}/presenza-ora', 'presenzaOra')->name('presenzaOra');
            Route::post('{classe}/note', 'nota')->name('nota');
            Route::post('note/{nota}/annulla', 'annullaNota')->name('annullaNota');
            Route::post('eventi/{evento}/giustifica', 'giustifica')->name('giustifica');
            Route::put('lezioni/{lezione}', 'correggiLezione')->name('correggiLezione');
            Route::get('{classe}/stampa', 'stampa')->name('stampa');
            Route::delete('lezioni/{lezione}', 'eliminaLezione')->name('eliminaLezione');
        });

        Route::controller(C\VotoController::class)->prefix('voti')->name('voti.')->middleware('modulo:registro')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('classe/{classe}', 'classe')->name('classe');
            Route::get('voce/{voto}', 'edit')->name('edit');
            Route::put('voce/{voto}', 'update')->name('update');
            Route::delete('voce/{voto}', 'destroy')->name('destroy');
            Route::get('{cattedra}', 'show')->name('show');
            Route::post('{cattedra}', 'store')->name('store');
            Route::get('{cattedra}/esporta/{formato}', 'esporta')->name('esporta');
        });

        Route::controller(C\AgendaController::class)->prefix('agenda')->name('agenda.')->middleware('modulo:registro')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('{evento}', 'edit')->name('edit');
            Route::put('{evento}', 'update')->name('update');
            Route::delete('{evento}', 'destroy')->name('destroy');
        });

        Route::controller(C\ScrutinioController::class)->prefix('scrutini')->name('scrutini.')->middleware('modulo:registro')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('proposte/{cattedra}/{periodo}', 'proposte')->name('proposte');
            Route::post('proposte/{cattedra}/{periodo}', 'salvaProposte');
            Route::get('apri/{classe}/{periodo}', 'apri')->name('apri');
            Route::post('apertura', 'apertura')->name('apertura');
            Route::get('pubblicazione', 'pubblicazione')->name('pubblicazione');
            Route::post('pubblicazione', 'salvaPubblicazione');
            Route::get('credito', [C\CriteriCreditoController::class, 'edit'])->name('credito');
            Route::put('credito', [C\CriteriCreditoController::class, 'update']);
            Route::get('obiettivi', [C\ObiettiviController::class, 'index'])->name('obiettivi');
            Route::put('obiettivi', [C\ObiettiviController::class, 'attiva'])->name('obiettivi.attiva');
            Route::put('obiettivi/{anno}/{materia}', [C\ObiettiviController::class, 'update'])->where('anno', '[1-5]')->name('obiettivi.salva');
            Route::get('{scrutinio}', 'show')->name('show');
            Route::put('{scrutinio}/civica', 'civica')->name('civica');
            Route::post('{scrutinio}/importa', 'importa')->name('importa');
            Route::get('{scrutinio}/alunni/{alunno}', 'alunno')->name('alunno');
            Route::put('{scrutinio}/alunni/{alunno}', 'salvaAlunno');
            Route::put('{scrutinio}/alunni/{alunno}/voti/{materia}', 'salvaVoto')->name('voto');
            Route::put('{scrutinio}/alunni/{alunno}/comportamento', 'salvaComportamento')->name('comportamento');
            Route::get('{scrutinio}/seduta', 'seduta')->name('seduta');
            Route::put('{scrutinio}/seduta', 'salvaSeduta');
            Route::put('{scrutinio}/consiglio/{docente}', 'consiglio')->name('consiglio');
            Route::post('{scrutinio}/chiudi', 'chiudi')->name('chiudi');
            Route::post('{scrutinio}/riapri', 'riapri')->name('riapri');
            Route::post('{scrutinio}/pubblica', 'pubblica')->name('pubblica');
            Route::get('{scrutinio}/integrativo', 'integrativo')->name('integrativo');
            Route::put('{scrutinio}/integrativo', 'salvaIntegrativo');
            Route::get('{scrutinio}/stampa/{documento}', 'stampa')->name('stampa');
        });

        Route::get('classi', [C\ClasseController::class, 'index'])->name('classi.index');
        Route::get('classi/{classe}', [C\ClasseController::class, 'show'])->whereNumber('classe')->name('classi.show');
        Route::get('studenti/{alunno}', [C\AlunnoController::class, 'show'])->whereNumber('alunno')->name('alunni.show');
        Route::post('studenti/{alunno}/documenti', [C\AlunnoController::class, 'documento'])->name('alunni.documento');
        Route::put('studenti/{alunno}/crediti', [C\AlunnoController::class, 'crediti'])->name('alunni.crediti');
        Route::delete('studenti/{alunno}/documenti/{documento}', [C\AlunnoController::class, 'eliminaDocumento'])->name('alunni.eliminaDocumento');
    });

    Route::middleware(['modulo:registro', 'can:insegnante'])->group(function () {
        Route::resource('colloqui', C\ColloquioController::class)->only(['index', 'store', 'destroy'])->parameters(['colloqui' => 'disponibilita']);
        Route::put('colloqui/prenotazioni/{prenotazione}', [C\ColloquioController::class, 'esito'])->name('colloqui.esito');
        Route::resource('materiali', C\MaterialeController::class)->only(['index', 'store', 'destroy'])->parameters(['materiali' => 'materiale']);
    });

    // Segreteria e dirigenza.
    Route::middleware('can:gestione')->group(function () {
        Route::resource('classi', C\ClasseController::class)->except(['index', 'show'])->parameters(['classi' => 'classe']);

        Route::get('studenti/esporta/{formato}', [C\AlunnoController::class, 'esporta'])->name('alunni.esporta');
        Route::resource('studenti', C\AlunnoController::class)->except('show')->parameters(['studenti' => 'alunno'])->names('alunni');
        Route::post('studenti/{alunno}/iscrizione', [C\AlunnoController::class, 'iscrivi'])->name('alunni.iscrivi');
        Route::post('studenti/{alunno}/ritiro', [C\AlunnoController::class, 'ritira'])->name('alunni.ritira');
        Route::post('studenti/{alunno}/estero', [C\AlunnoController::class, 'estero'])->name('alunni.estero');
        Route::delete('studenti/{alunno}/estero/{periodo}', [C\AlunnoController::class, 'eliminaEstero'])->name('alunni.eliminaEstero');
        Route::post('studenti/{alunno}/genitori', [C\AlunnoController::class, 'genitore'])->name('alunni.genitore');
        Route::delete('studenti/{alunno}/genitori/{genitore}', [C\AlunnoController::class, 'scollega'])->name('alunni.scollega');

        Route::controller(C\AnagraficaController::class)->prefix('anagrafica')->name('anagrafica.')->group(function () {
            Route::get('mancanti', 'mancanti')->name('mancanti');
            Route::post('codice-fiscale', 'ricava')->middleware('throttle:120,1')->name('ricava');
            Route::get('{tipo}/{id}', 'show')->whereIn('tipo', array_keys(SchedePersone::TIPI))->whereNumber('id')->name('show');
            Route::put('{tipo}/{id}', 'update')->whereIn('tipo', array_keys(SchedePersone::TIPI))->whereNumber('id')->name('update');
            Route::get('{tipo}/{id}/foto', 'foto')->whereIn('tipo', array_keys(SchedePersone::TIPI))->whereNumber('id')->name('foto');
        });
        Route::get('genitori', [C\GenitoreController::class, 'index'])->name('genitori.index');
        Route::get('genitori/esporta/{formato}', [C\GenitoreController::class, 'esporta'])->name('genitori.esporta');
        Route::put('genitori/{genitore}', [C\GenitoreController::class, 'update'])->name('genitori.update');

        Route::controller(C\ImportazioneController::class)->prefix('importazione/{tipo}')->whereIn('tipo', ['alunni', 'docenti'])->name('importazione.')->group(function () {
            Route::get('/', 'form')->name('form');
            Route::get('modello/{formato}', 'modello')->name('modello');
            Route::post('/', 'anteprima')->name('anteprima');
            Route::post('conferma', 'conferma')->name('conferma');
        });

        Route::get('docenti/esporta/{formato}', [C\DocenteController::class, 'esporta'])->name('docenti.esporta');
        Route::get('docenti/tempo-determinato', [C\DocenteController::class, 'determinato'])->name('docenti.determinato');
        Route::post('docenti/{docente}/contratti', [C\DocenteController::class, 'contratto'])->name('docenti.contratto');
        Route::delete('docenti/{docente}/contratti/{contratto}', [C\DocenteController::class, 'eliminaContratto'])->name('docenti.eliminaContratto');
        Route::resource('docenti', C\DocenteController::class)->parameters(['docenti' => 'docente']);

        Route::controller(C\CattedraController::class)->group(function () {
            Route::get('cattedre', 'index')->name('cattedre.index');
            Route::get('cattedre/esporta/{formato}', 'esporta')->name('cattedre.esporta');
            Route::post('cattedre', 'store')->name('cattedre.store');
            Route::delete('cattedre/{cattedra}', 'destroy')->name('cattedre.destroy');
            Route::post('supplenze/cattedra', 'sostituisci')->name('supplenze.cattedra');
            Route::delete('supplenze/cattedra/{sostituzione}', 'eliminaSostituzione')->name('supplenze.eliminaCattedra');
        });

        // Orario: aule, vincoli, generazione, bozze e ritocchi manuali.
        Route::prefix('orario')->name('orario.')->group(function () {
            Route::get('aule/esporta/{formato}', [C\AulaController::class, 'esporta'])->name('aule.esporta');
            Route::resource('aule', C\AulaController::class)->only(['index', 'store', 'update', 'destroy'])->parameters(['aule' => 'aula']);
            Route::controller(C\DisposizioneController::class)->prefix('disposizioni')->middleware('modulo:sostituzioni')->group(function () {
                Route::get('/', 'index')->name('disposizioni');
                Route::put('/', 'salva')->name('disposizioni.salva');
                Route::post('proponi', 'proponi')->name('disposizioni.proponi');
                Route::put('{docente}', 'docente')->name('disposizioni.docente');
            });
            Route::controller(C\OrarioController::class)->middleware('modulo:orario')->group(function () {
                Route::get('esporta/{formato}', 'esporta')->name('esporta');
                Route::get('generatore', 'generatore')->name('generatore');
                Route::put('regole', 'salvaRegole')->name('regole');
                Route::post('genera', 'genera')->name('genera');
                Route::post('copia', 'copia')->name('copia');
                Route::get('vincoli', 'vincoli')->name('vincoli');
                Route::put('vincoli', 'salvaVincoli');
                Route::get('attivita', 'attivita')->name('attivita');
                Route::put('attivita/{classe}', 'salvaAttivita')->name('attivita.salva');
                Route::get('bozze/{versione}', 'versione')->name('versione');
                Route::post('bozze/{versione}/scambia', 'scambia')->name('scambia');
                Route::post('bozze/{versione}/pubblica', 'pubblica')->name('pubblica');
                Route::delete('bozze/{versione}', 'elimina')->name('elimina');
                Route::post('ore/{orario}/blocca', 'blocca')->name('blocca');
            });
            Route::controller(C\CattedraController::class)->middleware('modulo:orario')->group(function () {
                Route::get('manuale/{classe?}', 'orario')->name('index');
                Route::post('manuale/{classe}', 'aggiungiOrario')->name('store');
                Route::delete('ore/{orario}', 'eliminaOrario')->name('destroy');
            });
        });

        Route::controller(C\SupplenzaController::class)->prefix('supplenze')->name('supplenze.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('assenze', 'assenza')->name('assenza');
            Route::delete('assenze/{assenza}', 'eliminaAssenza')->name('eliminaAssenza');
        });

        Route::controller(C\LetteraCredenzialiController::class)->prefix('utenti/lettere')->name('utenti.lettere')->group(function () {
            Route::get('/', 'index');
            Route::post('stampa', 'stampa')->name('.stampa');
            Route::post('invia', 'invia')->name('.invia');
            Route::post('ferma', 'ferma')->name('.ferma');
        });
        Route::controller(C\CambioDirigenteController::class)->prefix('utenti/cambio-dirigente')->name('utenti.dirigente')->group(function () {
            Route::get('/', 'form');
            Route::post('/', 'registra')->middleware('throttle:10,1')->name('.registra');
            Route::post('annulla', 'annulla')->name('.annulla');
        });
        Route::controller(C\UtenteController::class)->prefix('utenti')->name('utenti.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::post('crea/{tipo}/{id}', 'crea')->whereIn('tipo', ['alunno', 'docente', 'genitore'])->name('crea');
            Route::post('{utente}/attiva', 'attiva')->name('attiva');
            Route::post('{utente}/password', 'reimposta')->name('reimposta');
            Route::post('{utente}/ruolo', 'ruolo')->name('ruolo');
        });

        Route::controller(C\IndirizzoController::class)->prefix('indirizzi')->name('indirizzi.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('{indirizzo}', 'show')->name('show');
            Route::put('{indirizzo}', 'update')->name('update');
            Route::post('{indirizzo}/duplica', 'duplica')->name('duplica');
        });

        Route::controller(C\ImpostazioniController::class)->prefix('impostazioni')->name('impostazioni.')->group(function () {
            Route::get('materie', 'materie')->name('materie');
            Route::post('materie', 'salvaMateria')->name('materie.store');
            Route::put('materie/{materia}', 'salvaMateria')->name('materie.update');
            Route::delete('materie/{materia}', 'eliminaMateria')->name('materie.destroy');
            Route::get('classi-concorso', 'classiConcorso')->name('concorso');
            Route::post('classi-concorso', 'salvaConcorso')->name('concorso.store');
            Route::post('classi-concorso/{concorso}', 'commutaConcorso')->name('concorso.commuta');

            Route::middleware('can:dirigenza')->group(function () {
                Route::get('calendario', 'calendario')->name('calendario');
                Route::post('anni', 'anno')->name('anno');
                Route::post('anni/{anno}/corrente', 'annoCorrente')->name('annoCorrente');
                Route::post('chiusure', 'chiusura')->name('chiusura');
                Route::delete('chiusure/{chiusura}', 'eliminaChiusura')->name('eliminaChiusura');
                Route::put('ore', 'ore')->name('ore');
                Route::get('log', 'log')->name('log');
                Route::get('circolari', 'circolari')->name('circolari');
                Route::put('circolari', 'salvaCircolari');
            });
            Route::middleware('can:dirigente')->group(function () {
                Route::get('temi', 'temi')->name('temi');
                Route::put('temi', 'salvaTema');
            });
        });
    });
});

// Funzioni aggiuntive: ogni modulo ha le proprie rotte in routes/moduli.
foreach (glob(__DIR__.'/moduli/*.php') as $modulo) {
    require $modulo;
}
