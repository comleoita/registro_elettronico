<?php

use App\Http\Controllers\Api\V1\SostituzioniController;

return ['modulo' => 'sostituzioni', 'nome' => 'Sostituzioni', 'descrizione' => 'Per i docenti le sostituzioni ricevute; per la dirigenza il pannello del giorno; per segreteria e dirigenza le assenze dei docenti.', 'ordine' => 120,
    'schemi' => [
        'SostituzioneAssegnata' => ['id' => 'int', 'data' => 'data', 'ora' => 'int', 'classe' => '@Classe', 'al_posto_di' => 'str?'],
        'QuadroSostituzioni' => ['data' => 'data', 'chiusura' => 'str?', 'assenti' => '[@AssenteGiorno]', 'righe' => '[@RigaSostituzione]', 'da_avvisare' => 'int', 'disposizione' => '[@DisposizioneOra]', 'variazioni' => '[@VariazioneClasse] Già comunicate', 'proposte' => '[@VariazioneClasse] Entrate o uscite possibili perché l\'ora resta scoperta', 'classi' => '[@Voce]', 'docenti' => '[@Voce]'],
        'AssenteGiorno' => ['docente' => 'str', 'motivo' => 'str', 'ore' => 'str? Vuoto se assente tutto il giorno', 'al' => 'data'],
        'RigaSostituzione' => ['ora' => 'int', 'classe' => 'str', 'aula' => 'str?', 'materia' => 'str?', 'assenti' => '[str]', 'cattedra_id' => 'int?', 'stato' => 'str(scoperta,coperta,pagamento,uscita,compresenza,orario)', 'stato_testo' => 'str', 'nota' => 'str?', 'sostituzione' => '@SostituzioneFatta?', 'scelte' => '[@SceltaSostituto] Docenti liberi, solo per le ore scoperte'],
        'SostituzioneFatta' => ['id' => 'int', 'docente' => 'str', 'tipo' => 'str', 'automatica' => 'bool', 'avvisato' => 'bool'],
        'SceltaSostituto' => ['gruppo' => 'str', 'docenti' => '[@Voce]'],
        'DisposizioneOra' => ['ora' => 'int', 'docenti' => '[str]'],
        'VariazioneClasse' => ['id' => 'int?', 'classe' => '@Classe', 'tipo' => 'str(entrata,uscita)', 'testo' => 'str'],
        'AssenzeDocenti' => ['data' => 'data', 'assenze' => '[@AssenzaDocente]', 'docenti' => '[@Voce]', 'motivi' => '[@Voce]'],
        'AssenzaDocente' => ['id' => 'int', 'docente' => 'str', 'dal' => 'data', 'al' => 'data', 'ore' => 'str?', 'motivo' => 'str', 'eliminabile' => 'bool Falso se dipende da un\'uscita con la classe'],
    ],
    'rotte' => [
        'GET sostituzioni/assegnate' => ['insegnante', [SostituzioniController::class, 'assegnate'], 'Le proprie sostituzioni, da oggi in poi', 'risposta' => '[@SostituzioneAssegnata]'],
        'GET sostituzioni' => ['dirigenza', [SostituzioniController::class, 'index'], 'Quadro di un giorno', 'query' => ['data' => 'data Di norma oggi'], 'risposta' => '@QuadroSostituzioni'],
        'POST sostituzioni/genera' => ['dirigenza', [SostituzioniController::class, 'genera'], 'Copre le ore scoperte con chi è a disposizione', 'corpo' => ['data' => 'data']],
        'POST sostituzioni/azzera' => ['dirigenza', [SostituzioniController::class, 'azzera'], 'Toglie gli abbinamenti automatici', 'corpo' => ['data' => 'data']],
        'POST sostituzioni/avvisa' => ['dirigenza', [SostituzioniController::class, 'avvisa'], 'Avvisa i docenti non ancora avvisati', 'corpo' => ['data' => 'data']],
        'POST sostituzioni' => ['dirigenza', [SostituzioniController::class, 'store'], 'Assegna un\'ora a un docente', 'corpo' => ['data' => 'data', 'ora' => 'int*', 'supplente_id' => 'int*', 'cattedra_id' => 'int? Dalla riga da coprire', 'classe_id' => 'int? Per un\'ora fuori orario, al posto della cattedra', 'tipo' => 'str(disposizione,recupero,eccedente,potenziamento)?', 'note' => 'str?']],
        'DELETE sostituzioni/{supplenza}' => ['dirigenza', [SostituzioniController::class, 'destroy'], 'Annulla una sostituzione'],
        'POST sostituzioni/variazioni' => ['dirigenza', [SostituzioniController::class, 'riduci'], 'Entrata posticipata o uscita anticipata di una classe', 'corpo' => ['data' => 'data', 'classe_id' => 'int*', 'tipo' => 'str(entrata,uscita)*'], 'note' => 'Avvisa studenti e genitori. Vale solo per le proposte del quadro.'],
        'DELETE sostituzioni/variazioni/{variazione}' => ['dirigenza', [SostituzioniController::class, 'ripristina'], 'Annulla una variazione e avvisa di nuovo'],
        'GET assenze-docenti' => ['gestione', [SostituzioniController::class, 'assenze'], 'Docenti assenti in un giorno', 'modulo' => null, 'query' => ['data' => 'data'], 'risposta' => '@AssenzeDocenti'],
        'POST assenze-docenti' => ['gestione', [SostituzioniController::class, 'assenza'], 'Registra un\'assenza', 'modulo' => null, 'corpo' => ['docente_id' => 'int*', 'dal' => 'data*', 'al' => 'data*', 'motivo' => 'str* Codice da motivi', 'ora_da' => 'int? Solo per l\'assenza di un giorno', 'ora_a' => 'int?']],
        'DELETE assenze-docenti/{assenza}' => ['gestione', [SostituzioniController::class, 'eliminaAssenza'], 'Elimina un\'assenza', 'modulo' => null],
    ]];
