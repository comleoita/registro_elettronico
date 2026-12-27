<?php

use App\Http\Controllers\Api\V1\AnagraficaController;

return ['nome' => 'Anagrafica', 'descrizione' => 'Consultazione di studenti, docenti e classi. Codici fiscali, note riservate e fascicoli si vedono solo dal sito.', 'ordine' => 140,
    'schemi' => [
        'StudenteElenco' => ['id' => 'int', 'nominativo' => 'str', 'classe' => '@Classe?', 'gruppo' => 'str?', 'data_nascita' => 'data?'],
        'SchedaStudente' => ['id' => 'int', 'nominativo' => 'str', 'classe' => '@Classe?', 'gruppo' => 'str?', 'data_nascita' => 'data?', 'luogo_nascita' => 'str?', 'religione' => 'str', 'uscita_autonoma' => 'bool', 'bes' => 'str?', 'genitori' => '[@Recapito]', 'recapiti' => '@RecapitoStudente? Solo per segreteria e dirigenza'],
        'Recapito' => ['nominativo' => 'str', 'parentela' => 'str', 'email' => 'email?', 'telefono' => 'str?'],
        'RecapitoStudente' => ['indirizzo' => 'str?', 'email' => 'email?', 'telefono' => 'str?'],
        'DocenteElenco' => ['id' => 'int', 'nominativo' => 'str', 'classe_concorso' => 'str?', 'in_servizio' => 'bool'],
        'SchedaDocente' => ['id' => 'int', 'nominativo' => 'str', 'classe_concorso' => 'str?', 'in_servizio' => 'bool', 'tempo_determinato' => 'bool', 'email' => 'email?', 'telefono' => 'str?', 'ore_settimanali' => 'int', 'cattedre' => '[@CattedraDocente]'],
        'CattedraDocente' => ['classe' => '@Classe', 'materia' => '@Materia', 'ore' => 'int', 'supplente' => 'str?'],
        'ClasseElenco' => ['id' => 'int', 'nome' => 'str', 'indirizzo' => 'str?', 'coordinatore' => 'str?', 'studenti' => 'int'],
        'SchedaClasse' => ['id' => 'int', 'nome' => 'str', 'indirizzo' => 'str?', 'coordinatore' => 'str?', 'segretario' => 'str?', 'monte_ore' => 'int', 'studenti' => '[@FrequenzaStudente]', 'docenti' => '[@DocenteClasse]'],
        'FrequenzaStudente' => ['studente' => '@Persona', 'gruppo' => 'str?', 'bes' => 'str?', 'assenze' => 'int', 'ritardi' => 'int', 'uscite' => 'int', 'da_giustificare' => 'int', 'ore_perse' => 'num', 'percentuale' => 'num Sul monte ore personale: oltre 25 si supera il limite'],
        'DocenteClasse' => ['docente' => 'str', 'materia' => '@Materia', 'ore' => 'int', 'supplente' => 'str?'],
    ],
    'rotte' => [
        'GET studenti' => ['gestione', [AnagraficaController::class, 'alunni'], 'Elenco degli studenti', 'query' => ['q' => 'str Cognome o nome', 'classe' => 'int'], 'risposta' => '@StudenteElenco', 'pagine' => true],
        'GET studenti/{alunno}' => ['personale', [AnagraficaController::class, 'alunno'], 'Scheda di uno studente', 'risposta' => '@SchedaStudente', 'note' => 'I docenti vedono solo gli studenti delle proprie classi.'],
        'GET docenti' => ['gestione', [AnagraficaController::class, 'docenti'], 'Elenco dei docenti', 'query' => ['q' => 'str', 'contratto' => 'str(determinato,indeterminato)'], 'risposta' => '@DocenteElenco', 'pagine' => true],
        'GET docenti/{docente}' => ['gestione', [AnagraficaController::class, 'docente'], 'Scheda di un docente', 'risposta' => '@SchedaDocente'],
        'GET classi' => ['personale', [AnagraficaController::class, 'classi'], 'Classi: tutte per segreteria e dirigenza, le proprie per i docenti', 'risposta' => '[@ClasseElenco]'],
        'GET classi/{classe}' => ['personale', [AnagraficaController::class, 'classe'], 'Studenti con frequenza e consiglio di classe', 'risposta' => '@SchedaClasse'],
    ]];
