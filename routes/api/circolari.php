<?php

use App\Http\Controllers\Api\V1\CircolariController;

$corpo = ['tipo' => 'str(circolare,comunicazione)* Le circolari solo per segreteria e dirigenza', 'titolo' => 'str*', 'categoria' => 'str?', 'testo' => 'html*', 'visibile_fino' => 'data?', 'destinatari' => '[str]* Codici presi da GET circolari/destinatari, per esempio "tutti" oppure "classe_studenti:12"',
    'richiede_conferma' => 'bool', 'richiede_adesione' => 'bool', 'allegati' => '[file]', 'azione' => 'str(bozza,pubblica) Con pubblica parte subito'];

return ['nome' => 'Circolari e comunicazioni', 'descrizione' => 'Lettura, presa visione, adesione e, per il personale, pubblicazione.', 'ordine' => 40,
    'schemi' => [
        'CircolareRicevuta' => ['id' => 'int', 'protocollo' => 'str Per esempio Circolare n. 12', 'titolo' => 'str', 'categoria' => 'str?', 'pubblicata_il' => 'dataora?', 'richiede_conferma' => 'bool', 'richiede_adesione' => 'bool', 'letta' => 'bool', 'risposta_il' => 'dataora?', 'adesione' => 'bool?'],
        'CircolareGestita' => ['id' => 'int', 'protocollo' => 'str', 'titolo' => 'str', 'categoria' => 'str?', 'pubblicata_il' => 'dataora? Vuota per una bozza', 'letture' => 'int', 'destinatari' => 'int'],
        'Circolare' => ['id' => 'int', 'tipo' => 'str(circolare,comunicazione)', 'protocollo' => 'str', 'titolo' => 'str', 'categoria' => 'str?', 'testo' => 'html', 'autore' => 'str', 'pubblicata_il' => 'dataora?', 'visibile_fino' => 'data?', 'richiede_conferma' => 'bool', 'richiede_adesione' => 'bool',
            'allegati' => '[@Allegato]', 'pdf' => 'url', 'letta_il' => 'dataora?', 'risposta_il' => 'dataora?', 'adesione' => 'bool?', 'gestibile' => 'bool Vero per chi l\'ha scritta, segreteria e dirigenza', 'rivolta_a' => '[str] Solo se gestibile', 'letture' => 'int? Solo se gestibile', 'totale_destinatari' => 'int? Solo se gestibile'],
        'LettoreCircolare' => ['nominativo' => 'str', 'ruolo' => 'str', 'letta_il' => 'dataora?', 'risposta_il' => 'dataora?', 'adesione' => 'bool?'],
        'DestinatariCircolare' => ['gruppi' => '[@GruppoDestinatari]', 'riferimenti' => '[@Riferimenti]'],
        'GruppoDestinatari' => ['codice' => 'str', 'nome' => 'str', 'riferimento' => 'str? Se presente va aggiunto dopo i due punti il numero di una voce dell\'elenco con questo nome'],
        'Riferimenti' => ['elenco' => 'str', 'voci' => '[@Voce]'],
    ],
    'rotte' => [
        'GET circolari' => ['tutti', [CircolariController::class, 'index'], 'Circolari ricevute', 'query' => ['q' => 'str Titolo o numero', 'tipo' => 'str(circolare,comunicazione)'], 'risposta' => '@CircolareRicevuta', 'pagine' => true],
        'GET circolari/gestite' => ['personale', [CircolariController::class, 'gestite'], 'Bozze e circolari inviate', 'query' => ['q' => 'str Titolo o numero', 'tipo' => 'str(circolare,comunicazione)'], 'risposta' => '@CircolareGestita', 'pagine' => true, 'note' => 'Segreteria e dirigenza vedono tutte, i docenti solo le proprie.'],
        'GET circolari/destinatari' => ['personale', [CircolariController::class, 'destinatari'], 'Gruppi a cui si può scrivere', 'risposta' => '@DestinatariCircolare'],
        'GET circolari/{circolare}' => ['tutti', [CircolariController::class, 'show'], 'Apre una circolare e la segna come letta', 'risposta' => '@Circolare'],
        'GET circolari/{circolare}/letture' => ['personale', [CircolariController::class, 'letture'], 'Chi l\'ha letta e che cosa ha risposto', 'risposta' => '@LettoreCircolare', 'pagine' => true],
        'POST circolari/{circolare}/risposta' => ['tutti', [CircolariController::class, 'rispondi'], 'Conferma la presa visione o risponde sull\'adesione', 'corpo' => ['adesione' => 'bool Obbligatorio se la circolare chiede l\'adesione']],
        'POST circolari' => ['personale', [CircolariController::class, 'store'], 'Scrive una circolare o una comunicazione', 'corpo' => $corpo, 'note' => 'Senza "azione": "pubblica" resta una bozza.'],
        'POST circolari/{circolare}/pubblica' => ['personale', [CircolariController::class, 'pubblica'], 'Pubblica una bozza'],
    ]];
