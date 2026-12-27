<?php

use App\Http\Controllers\Api\V1\ConsultazioniController;

return ['nome' => 'Consultazioni', 'descrizione' => 'Questionari della scuola. In quelle anonime il registro sa solo se la persona ha risposto.', 'ordine' => 70,
    'schemi' => [
        'ConsultazioneElenco' => ['id' => 'int', 'titolo' => 'str', 'anonima' => 'bool', 'apre' => 'data', 'chiude' => 'data', 'stato' => 'str', 'da_compilare' => 'bool'],
        'Consultazione' => ['id' => 'int', 'titolo' => 'str', 'descrizione' => 'html?', 'anonima' => 'bool', 'apre' => 'data', 'chiude' => 'data', 'stato' => 'str', 'risposto' => 'bool', 'puo_rispondere' => 'bool', 'domande' => '[@Domanda]', 'esiti' => '[@EsitoDomanda]? Solo quando la persona può vederli', 'risposte' => 'int? Solo per segreteria e dirigenza', 'destinatari' => 'int? Solo per segreteria e dirigenza'],
        'EsitoDomanda' => ['domanda' => 'str', 'nascosta' => 'bool Vero se le risposte sono troppo poche per tutelare l\'anonimato', 'risposte' => 'int', 'media' => 'num?', 'valori' => '[@ValoreEsito]', 'testi' => '[str]'],
        'ValoreEsito' => ['risposta' => 'str', 'numero' => 'int', 'percentuale' => 'num'],
    ],
    'rotte' => [
        'GET consultazioni' => ['tutti', [ConsultazioniController::class, 'index'], 'Consultazioni rivolte alla persona', 'risposta' => '[@ConsultazioneElenco]'],
        'GET consultazioni/gestite' => ['gestione', [ConsultazioniController::class, 'gestite'], 'Tutte le consultazioni della scuola', 'risposta' => '@ConsultazioneElenco', 'pagine' => true],
        'GET consultazioni/{consultazione}' => ['tutti', [ConsultazioniController::class, 'show'], 'Domande ed esiti', 'risposta' => '@Consultazione'],
        'POST consultazioni/{consultazione}/risposte' => ['tutti', [ConsultazioniController::class, 'rispondi'], 'Invia le risposte', 'corpo' => ['risposte' => 'libero* Oggetto con la chiave di ogni domanda e la sua risposta'], 'note' => 'Si risponde una volta sola.'],
    ]];
