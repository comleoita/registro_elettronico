<?php

use App\Http\Controllers\Api\V1\ColloquiController;

return ['modulo' => 'registro', 'nome' => 'Colloqui e materiali dei docenti', 'descrizione' => 'Ricevimenti con le prenotazioni e materiali condivisi. Le famiglie prenotano da alunni/{alunno}/colloqui.', 'ordine' => 130,
    'schemi' => [
        'Ricevimento' => ['id' => 'int', 'data' => 'data', 'inizio' => 'ora', 'fine' => 'ora', 'modalita' => 'str(presenza,distanza)', 'luogo' => 'str?', 'note' => 'str?', 'posti' => 'int', 'attivo' => 'bool', 'prenotazioni' => '[@PrenotazioneRicevuta]'],
        'PrenotazioneRicevuta' => ['id' => 'int', 'da' => 'str', 'studente' => '@Persona', 'classe' => 'str?', 'messaggio' => 'str?', 'esito' => 'str?'],
        'MaterialeDocente' => ['id' => 'int', 'titolo' => 'str', 'descrizione' => 'str?', 'classe' => '@Classe', 'materia' => 'str', 'link' => 'str?', 'allegati' => '[@Allegato]', 'solo_studenti_seguiti' => 'bool'],
    ],
    'rotte' => [
        'GET colloqui' => ['insegnante', [ColloquiController::class, 'index'], 'I propri ricevimenti', 'risposta' => '[@Ricevimento]'],
        'POST colloqui' => ['insegnante', [ColloquiController::class, 'store'], 'Aggiunge una disponibilità', 'corpo' => ['data' => 'data*', 'inizio' => 'ora*', 'fine' => 'ora*', 'posti' => 'int*', 'modalita' => 'str(presenza,distanza)*', 'luogo' => 'str? Aula o link', 'note' => 'str?', 'ripeti' => 'int* Per quante settimane, almeno 1']],
        'PUT colloqui/{disponibilita}' => ['insegnante', [ColloquiController::class, 'update'], 'Modifica una disponibilità', 'corpo' => ['inizio' => 'ora*', 'fine' => 'ora*', 'posti' => 'int* Zero chiude il giorno', 'modalita' => 'str(presenza,distanza)*', 'luogo' => 'str? Aula o link', 'note' => 'str?'], 'note' => 'Solo da oggi in poi. I posti non scendono sotto le prenotazioni fatte, salvo zero. Le famiglie sono avvisate se cambiano orario, luogo o modalità.'],
        'DELETE colloqui/{disponibilita}' => ['insegnante', [ColloquiController::class, 'destroy'], 'Elimina, sospende o riattiva', 'note' => 'Senza prenotazioni elimina; altrimenti sospende o riattiva e avvisa le famiglie.'],
        'PUT colloqui/prenotazioni/{prenotazione}' => ['insegnante', [ColloquiController::class, 'esito'], 'Annota l\'esito', 'corpo' => ['esito' => 'str?']],
        'GET materiali' => ['insegnante', [ColloquiController::class, 'materiali'], 'I propri materiali', 'risposta' => '@MaterialeDocente', 'pagine' => true],
        'POST materiali' => ['insegnante', [ColloquiController::class, 'condividi'], 'Condivide un materiale', 'corpo' => ['cattedra_id' => 'int*', 'titolo' => 'str*', 'descrizione' => 'str?', 'link' => 'url?', 'allegati' => '[file] Massimo 10, da 10 MB ciascuno']],
        'DELETE materiali/{materiale}' => ['insegnante', [ColloquiController::class, 'elimina'], 'Elimina un materiale'],
    ]];
