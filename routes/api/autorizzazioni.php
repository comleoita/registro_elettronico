<?php

use App\Http\Controllers\Api\V1\AutorizzazioniController;

$iniziativa = ['id' => 'int', 'titolo' => 'str', 'tipo' => 'str(uscita,visita,viaggio,conferenza,evento,attivita)', 'tipo_testo' => 'str', 'dal' => 'data', 'al' => 'data', 'periodo' => 'str', 'scadenza' => 'data Ultimo giorno per rispondere', 'stato' => 'str Per esempio Aperta, Chiusa, Annullata'];

return ['nome' => 'Uscite e autorizzazioni', 'descrizione' => 'Le famiglie autorizzano uscite, visite ed eventi; docenti e dirigenza seguono le risposte e la dirigenza approva le proposte.', 'ordine' => 60,
    'schemi' => [
        'IniziativaFamiglia' => $iniziativa + ['aperta' => 'bool', 'studenti' => '[@EsitoStudente]'],
        'EsitoStudente' => ['studente' => '@Persona', 'esito' => 'str(autorizzato,negato,contrasto,manca)', 'esito_testo' => 'str'],
        'AutorizzazioneFamiglia' => $iniziativa + ['aperta' => 'bool', 'allegati' => '[@Allegato]', 'studenti' => '[@AutorizzazioneStudente]'],
        'AutorizzazioneStudente' => ['studente' => '@Persona', 'classe' => 'str?', 'testo' => 'html Testo completo per questo studente', 'esito' => 'str(autorizzato,negato,contrasto,manca)', 'esito_testo' => 'str', 'risposte' => '[@RispostaAutorizzazione]', 'puo_rispondere' => 'bool', 'pdf' => 'url? Copia con le risposte'],
        'RispostaAutorizzazione' => ['autorizza' => 'bool', 'da' => 'str?', 'data' => 'dataora', 'nota' => 'str? Solo per chi organizza e la dirigenza'],
        'IniziativaPersonale' => $iniziativa + ['autore' => 'str', 'studenti' => 'int', 'autorizzati' => 'int', 'senza_risposta' => 'int', 'da_chiarire' => 'int Genitori in disaccordo'],
        'AutorizzazionePersonale' => $iniziativa + ['autore' => 'str', 'orario' => 'str', 'luogo' => 'str?', 'accompagnatori' => 'str', 'testo' => 'html', 'allegati' => '[@Allegato]', 'motivo_rifiuto' => 'str?', 'da_approvare' => 'bool Vero se la persona può approvarla o respingerla adesso', 'classi' => '[@ClasseAutorizzazione]'],
        'ClasseAutorizzazione' => ['classe' => '@Classe', 'studenti' => '[@StudenteAutorizzazione]'],
        'StudenteAutorizzazione' => ['studente' => '@Persona', 'esito' => 'str(autorizzato,negato,contrasto,manca)', 'esito_testo' => 'str', 'risposte' => '[@RispostaAutorizzazione] Vuoto per chi non può vederle'],
    ],
    'rotte' => [
        'GET autorizzazioni' => ['famiglia', [AutorizzazioniController::class, 'famiglia'], 'Iniziative a cui sono invitati i propri studenti', 'query' => ['periodo' => 'str(prossime,passate)', 'q' => 'str Titolo'], 'risposta' => '@IniziativaFamiglia', 'pagine' => true],
        'GET autorizzazioni/{autorizzazione}' => ['famiglia', [AutorizzazioniController::class, 'show'], 'Testo da autorizzare e risposte date', 'risposta' => '@AutorizzazioneFamiglia'],
        'POST autorizzazioni/{autorizzazione}/risposta' => ['famiglia', [AutorizzazioniController::class, 'rispondi'], 'Autorizza o nega', 'corpo' => ['alunno_id' => 'int*', 'esito' => 'bool* Vero per autorizzare', 'nota' => 'str? Per gli accompagnatori, massimo 500 caratteri'], 'note' => 'La risposta si può cambiare fino alla scadenza. Per uno studente maggiorenne risponde lui.'],
        'GET uscite' => ['personale', [AutorizzazioniController::class, 'personale'], 'Iniziative della scuola', 'query' => ['periodo' => 'str(prossime,passate)', 'q' => 'str Titolo'], 'risposta' => '@IniziativaPersonale', 'pagine' => true],
        'GET uscite/{autorizzazione}' => ['personale', [AutorizzazioniController::class, 'mostra'], 'Risposte raccolte', 'risposta' => '@AutorizzazionePersonale', 'note' => 'Ognuno vede solo gli studenti delle proprie classi, tranne chi organizza, gli accompagnatori e la dirigenza.'],
        'POST uscite/{autorizzazione}/decisione' => ['personale', [AutorizzazioniController::class, 'decidi'], 'Approva o respinge una proposta', 'corpo' => ['esito' => 'str(approva,respingi)*', 'motivo_rifiuto' => 'str? Obbligatorio se si respinge']],
    ]];
