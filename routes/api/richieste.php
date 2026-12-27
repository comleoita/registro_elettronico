<?php

use App\Http\Controllers\Api\V1\RichiesteController;

return ['nome' => 'Richieste e permessi', 'descrizione' => 'Moduli online: permessi di entrata e uscita, ferie e permessi dei docenti, altre richieste. Chi le gestisce può accoglierle o respingerle.', 'ordine' => 50,
    'schemi' => [
        'Modulo' => ['id' => 'int', 'codice' => 'str? Vuoto per i moduli scritti dalla scuola', 'nome' => 'str', 'istruzioni' => 'html?'],
        'ModuloDaCompilare' => ['id' => 'int', 'codice' => 'str?', 'nome' => 'str', 'istruzioni' => 'html?', 'regole' => 'str? Regole della scuola sugli orari', 'campi' => '[@Domanda]', 'allegati_richiesti' => 'str?', 'allegati_obbligatori' => 'bool',
            'studenti' => '[@Persona] Se non è vuoto serve alunno_id', 'classi' => '[@Voce] Valori per classe_id', 'classe_obbligatoria' => 'bool', 'colleghi' => '[@Voce] Valori per collega_id, solo per lo scambio d\'ora', 'ore' => '[@OraLezione]'],
        'Domanda' => ['id' => 'str Chiave da usare in "risposte"', 'tipo' => 'str testo, area, numero, data, ora, scelta, multipla, sino (si o no), dichiarazione (1), scala5, scala10', 'testo' => 'str', 'obbligatoria' => 'bool', 'opzioni' => '[str]'],
        'RichiestaElenco' => ['id' => 'int', 'titolo' => 'str', 'codice' => 'str?', 'stato' => 'str(inviata,accolta,respinta,annullata,archiviata)', 'esito' => 'str(accolta,respinta)?', 'stato_testo' => 'str', 'studente' => 'str?', 'classe' => 'str?', 'inviata_da' => 'str', 'inviata_il' => 'dataora', 'periodo' => 'str?', 'orario' => 'str?'],
        'Richiesta' => ['id' => 'int', 'titolo' => 'str', 'codice' => 'str?', 'stato' => 'str(inviata,accolta,respinta,annullata,archiviata)', 'esito' => 'str(accolta,respinta)?', 'stato_testo' => 'str', 'studente' => 'str?', 'classe' => 'str?', 'inviata_da' => 'str', 'inviata_il' => 'dataora', 'periodo' => 'str?', 'orario' => 'str?',
            'dal' => 'data?', 'al' => 'data?', 'ora' => 'int?', 'riservata' => 'bool Vero se la persona può leggere risposte, allegati e storico', 'risposte' => '[@RispostaRichiesta]', 'allegati' => '[@Allegato]', 'storico' => '[@PassaggioRichiesta]', 'approvazioni' => '[@Approvazione]', 'pdf' => 'url?',
            'annullabile' => 'bool', 'decidibile' => 'bool', 'archiviabile' => 'bool', 'usata_nel_registro' => 'bool'],
        'RispostaRichiesta' => ['domanda' => 'str', 'risposta' => 'str'],
        'PassaggioRichiesta' => ['stato' => 'str', 'data' => 'dataora', 'da' => 'str?', 'nota' => 'str?'],
        'Approvazione' => ['di' => 'str Ufficio dirigenza, un docente o, per le famiglie, il totale dei docenti', 'esito' => 'str(accolta,respinta)?', 'data' => 'dataora?', 'nota' => 'str?', 'approvate' => 'int? Solo per il totale dei docenti', 'totale' => 'int? Solo per il totale dei docenti'],
    ],
    'rotte' => [
        'GET richieste' => ['tutti', [RichiesteController::class, 'index'], 'Le proprie richieste', 'risposta' => '@RichiestaElenco', 'pagine' => true, 'note' => 'Il genitore vede anche quelle dell\'altro genitore che riguardano entrate e uscite.'],
        'GET richieste/moduli' => ['tutti', [RichiesteController::class, 'moduli'], 'Moduli che la persona può inviare', 'risposta' => '[@Modulo]'],
        'GET richieste/moduli/{modulo}' => ['tutti', [RichiesteController::class, 'modulo'], 'Ciò che serve per compilare un modulo', 'risposta' => '@ModuloDaCompilare'],
        'POST richieste/moduli/{modulo}' => ['tutti', [RichiesteController::class, 'store'], 'Invia una richiesta', 'corpo' => ['alunno_id' => 'int', 'classe_id' => 'int?', 'risposte' => 'libero Oggetto con la chiave di ogni domanda e la sua risposta', 'dal' => 'data', 'al' => 'data', 'ora' => 'int', 'ora_fine' => 'int?', 'verso' => 'str(entrata,uscita) Solo per la deroga', 'giorni' => '[int] Solo per la deroga: da 1 (lunedì) a 6',
            'collega_id' => 'int', 'rende_il' => 'data?', 'rende_ora' => 'int?', 'allegati' => '[file]'], 'note' => 'I campi necessari dipendono dal modulo: gli errori dicono quali mancano.'],
        'GET richieste/da-gestire' => ['personale', [RichiesteController::class, 'gestione'], 'Richieste da decidere o già decise', 'query' => ['stato' => 'str(inviata,accolta,respinta,annullata,archiviata,tutte) Di norma inviata', 'modulo' => 'int', 'classe' => 'int', 'giorno' => 'data Valide in quel giorno', 'q' => 'str Nome dello studente o cognome di chi l\'ha inviata'], 'risposta' => '@RichiestaElenco', 'pagine' => true, 'note' => 'Ognuno trova solo quelle che gli spettano.'],
        'POST richieste/insieme' => ['personale', [RichiesteController::class, 'insieme'], 'Accoglie o archivia più richieste', 'corpo' => ['azione' => 'str(accolta,archiviata)*', 'richieste' => '[int]* Massimo 100'], 'note' => 'Quelle che non si possono trattare sono saltate e indicate in "avvisi".'],
        'GET richieste/{richiesta}' => ['tutti', [RichiesteController::class, 'show'], 'Una richiesta', 'risposta' => '@Richiesta'],
        'POST richieste/{richiesta}/decisione' => ['personale', [RichiesteController::class, 'decidi'], 'Accoglie o respinge', 'corpo' => ['esito' => 'str(accolta,respinta)*', 'nota' => 'str? Obbligatoria se si respinge', 'per_tutti' => 'bool Solo dirigenza: decide senza attendere gli altri']],
        'POST richieste/{richiesta}/annulla' => ['tutti', [RichiesteController::class, 'annulla'], 'Annulla una propria richiesta'],
        'POST richieste/{richiesta}/archivia' => ['personale', [RichiesteController::class, 'archivia'], 'Archivia'],
        'POST richieste/{richiesta}/registro/{classe}' => ['personale', [RichiesteController::class, 'registra'], 'Segna nel registro l\'entrata o l\'uscita autorizzata', 'corpo' => ['data' => 'data*']],
    ]];
