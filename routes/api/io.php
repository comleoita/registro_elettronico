<?php

use App\Http\Controllers\Api\V1\IoController;

// Schemi usati da più gruppi: Voce, Allegato, Materia, Classe, Persona.
return ['nome' => 'Profilo e scuola', 'descrizione' => 'Chi ha fatto l\'accesso, che cosa può fare, dati della scuola e dispositivo in uso.', 'ordine' => 10,
    'schemi' => [
        'Voce' => ['codice' => 'str', 'nome' => 'str'],
        'Allegato' => ['id' => 'int', 'nome' => 'str', 'tipo' => 'str?', 'dimensione' => 'int Byte', 'url' => 'url Si scarica con lo stesso token'],
        'Materia' => ['id' => 'int', 'nome' => 'str', 'sigla' => 'str?'],
        'Classe' => ['id' => 'int', 'nome' => 'str'],
        'Persona' => ['id' => 'int', 'nominativo' => 'str'],
        'Io' => ['id' => 'int', 'nome' => 'str', 'cognome' => 'str', 'nome_utente' => 'str', 'ruolo' => 'str(dirigente,vicedirigente,segreteria,ata,docente,studente,genitore)', 'ruolo_testo' => 'str', 'email' => 'email?', 'email_confermata' => 'bool',
            'gruppi' => '[str(famiglia,personale,insegnante,gestione,dirigenza,dirigente)] Permessi generali, come nella descrizione di ogni rotta', 'alunni' => '[@AlunnoSeguito] Per lo studente sé stesso, per il genitore i figli', 'avvisi_da_leggere' => 'int'],
        'AlunnoSeguito' => ['id' => 'int', 'nome' => 'str', 'cognome' => 'str', 'classe' => '@Classe?', 'classe_completa' => 'str?', 'maggiorenne' => 'bool', 'puo_agire' => 'bool Vero se chi usa l\'app può giustificare, chiedere permessi e prenotare colloqui'],
        'Istituto' => ['nome' => 'str?', 'anno' => 'str?', 'periodi' => '[@Periodo]', 'ore' => '[@OraLezione]', 'giorni' => '[@Voce]', 'chiusure' => '[@Chiusura]', 'moduli' => '[str(registro,orario,sostituzioni,aule,protocollo,firma,corsi,libri,fsl,sito,elezioni,erasmus,magazzino,sidi,mensa)] Parti del registro che la scuola usa: quelle spente rispondono 404 modulo_spento'],
        'Periodo' => ['id' => 'int', 'nome' => 'str', 'inizio' => 'data', 'fine' => 'data'],
        'OraLezione' => ['numero' => 'int', 'inizio' => 'ora', 'fine' => 'ora'],
        'Chiusura' => ['dal' => 'data', 'al' => 'data', 'descrizione' => 'str'],
        'Dispositivo' => ['id' => 'int', 'nome' => 'str', 'app' => 'str', 'collegato_il' => 'dataora', 'ultimo_uso' => 'dataora', 'scade_il' => 'dataora', 'questo' => 'bool', 'spinta' => 'bool Vero se il dispositivo si è registrato per le notifiche push'],
    ],
    'rotte' => [
        'GET io' => ['tutti', [IoController::class, 'io'], 'La persona che ha fatto l\'accesso', 'risposta' => '@Io'],
        'GET istituto' => ['tutti', [IoController::class, 'istituto'], 'Anno scolastico, periodi, orari e chiusure', 'risposta' => '@Istituto'],
        'GET io/dispositivi' => ['tutti', [IoController::class, 'dispositivi'], 'I propri dispositivi collegati', 'risposta' => '[@Dispositivo]'],
        'DELETE io/dispositivi/{dispositivo}' => ['tutti', [IoController::class, 'scollega'], 'Scollega un proprio dispositivo', 'note' => 'Per uscire dall\'app basta scollegare quello in uso.'],
        'PUT io/dispositivo/spinta' => ['tutti', [IoController::class, 'spinta'], 'Registra questo dispositivo per le notifiche push', 'corpo' => ['piattaforma' => 'str(android,ios)*', 'token' => 'str* Rilasciato dal servizio del telefono, massimo 4096 caratteri'],
            'note' => 'Conserva il codice cifrato, ma per ora il registro non invia notifiche push: gli avvisi si leggono da GET avvisi.'],
        'DELETE io/dispositivo/spinta' => ['tutti', [IoController::class, 'togliSpinta'], 'Dimentica il codice per le notifiche push'],
    ]];
