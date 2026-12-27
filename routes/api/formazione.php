<?php

use App\Http\Controllers\Api\V1\FormazioneController;

return ['modulo' => 'fsl', 'nome' => 'Formazione scuola-lavoro', 'descrizione' => 'Ore di formazione scuola-lavoro (ex PCTO), percorsi in azienda e presenze. Convenzioni, documenti firmati e valutazioni restano sul sito.', 'ordine' => 165,
    'schemi' => [
        'SituazioneFsl' => ['ore' => 'num Ore valide svolte', 'ore_richieste' => 'int? Vuoto se il monte ore non è definito', 'percentuale' => 'int?', 'stato' => 'str(completo,in_linea,indietro,da_definire)', 'ore_mancanti' => 'num'],
        'ClasseFsl' => ['classe' => '@Classe', 'studenti' => 'int', 'completi' => 'int', 'indietro' => 'int', 'media' => 'int? Percentuale media del monte ore'],
        'RigaFsl' => ['studente' => '@Persona', 'situazione' => '@SituazioneFsl'],
        'StudenteFsl' => ['studente' => '@Persona', 'situazione' => '@SituazioneFsl? Vuota fuori dagli ultimi tre anni', 'attivita' => '[@AttivitaFsl]', 'percorsi' => '[@PercorsoFsl]'],
        'AttivitaFsl' => ['id' => 'int', 'titolo' => 'str', 'tipo' => 'str(struttura,interna,sicurezza,riconosciuta)', 'tipo_testo' => 'str', 'ente' => 'str?', 'dal' => 'data', 'al' => 'data', 'ore' => 'num', 'valide' => 'bool Contano nel monte ore'],
        'PercorsoFsl' => ['id' => 'int', 'titolo' => 'str', 'struttura' => 'str', 'dal' => 'data', 'al' => 'data', 'orario' => 'str?', 'ore_previste' => 'int', 'tutor' => 'str?', 'tutor_esterno' => 'str?', 'patto_firmato' => 'bool Senza patto firmato non si registrano presenze', 'concluso' => 'bool', 'giornate' => '[@GiornataFsl]'],
        'GiornataFsl' => ['id' => 'int', 'data' => 'data', 'dalle' => 'ora', 'alle' => 'ora', 'ore' => 'num', 'attivita' => 'str?', 'convalidata' => 'bool Solo le ore convalidate contano'],
    ],
    'rotte' => [
        'GET scuola-lavoro/studenti/{alunno}' => ['tutti', [FormazioneController::class, 'studente'], 'Ore, attività e percorsi di uno studente', 'risposta' => '@StudenteFsl'],
        'GET scuola-lavoro/classi' => ['personale', [FormazioneController::class, 'classi'], 'Classi seguite come coordinatore o referente', 'risposta' => '[@ClasseFsl]'],
        'GET scuola-lavoro/classi/{classe}' => ['personale', [FormazioneController::class, 'classe'], 'Ore e percentuale di ogni studente della classe', 'risposta' => '[@RigaFsl]'],
        'POST scuola-lavoro/classi/{classe}/ore' => ['personale', [FormazioneController::class, 'ore'], 'Registra le stesse ore per più studenti', 'corpo' => ['alunni' => '[int]*', 'titolo' => 'str*', 'tipo' => 'str(struttura,interna,sicurezza,riconosciuta)*', 'ente' => 'str?', 'dal' => 'data*', 'al' => 'data*', 'ore' => 'num*', 'note' => 'str?'], 'note' => 'Chi ha già la stessa attività nello stesso periodo viene saltato.'],
        'POST scuola-lavoro/percorsi/{percorso}/giornate' => ['tutti', [FormazioneController::class, 'giornata'], 'Aggiunge una presenza a un percorso', 'corpo' => ['data' => 'data*', 'dalle' => 'ora*', 'alle' => 'ora*', 'pausa' => 'int? Minuti', 'attivita' => 'str?'], 'note' => 'Quella dello studente conta dopo la convalida del tutor; quella del tutor è già convalidata.'],
        'POST scuola-lavoro/percorsi/{percorso}/convalida' => ['personale', [FormazioneController::class, 'convalida'], 'Convalida le presenze', 'corpo' => ['giornata' => 'int? Una sola giornata; vuoto per tutte']],
    ]];
