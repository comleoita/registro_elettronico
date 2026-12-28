<?php

use App\Http\Controllers\Api\V1\AgendaController;

return ['modulo' => 'registro', 'nome' => 'Agenda dei docenti', 'descrizione' => 'Compiti, verifiche e comunicazioni delle classi. Per studenti e genitori c\'è GET alunni/{alunno}/agenda.', 'ordine' => 100,
    'schemi' => [
        'EventoAgenda' => ['id' => 'int', 'data' => 'data', 'ora' => 'int?', 'tipo' => 'str(compito,verifica,comunicazione)', 'titolo' => 'str', 'descrizione' => 'html?', 'classe' => '@Classe', 'gruppo' => 'str?', 'materia' => 'str?', 'autore' => 'str', 'elemento_id' => 'int? Compito nella classe virtuale, se si può aprire', 'modificabile' => 'bool'],
        'ScelteAgenda' => ['cattedre' => '[@Voce] Per compiti e verifiche: numero in cattedra_id', 'classi' => '[@Voce] Per le comunicazioni: codici in classi'],
    ],
    'rotte' => [
        'GET agenda' => ['personale', [AgendaController::class, 'index'], 'Eventi di un mese', 'query' => ['mese' => 'str AAAA-MM, di norma quello in corso', 'classe' => 'int Di norma le proprie classi', 'tipo' => 'str(compito,verifica,comunicazione)'], 'risposta' => '[@EventoAgenda]', 'note' => 'Comprende i giorni che completano la prima e l\'ultima settimana.'],
        'GET agenda/scelte' => ['personale', [AgendaController::class, 'scelte'], 'Classi e materie per cui si può scrivere', 'risposta' => '@ScelteAgenda'],
        'POST agenda' => ['personale', [AgendaController::class, 'store'], 'Aggiunge un evento', 'corpo' => ['tipo' => 'str(compito,verifica,comunicazione)*', 'data' => 'data*', 'ora' => 'int?', 'titolo' => 'str*', 'descrizione' => 'html?', 'cattedra_id' => 'int Per compiti e verifiche', 'classi' => '[str] Per le comunicazioni'], 'note' => 'La segreteria non scrive in agenda.'],
        'PUT agenda/{evento}' => ['personale', [AgendaController::class, 'update'], 'Modifica un proprio evento', 'corpo' => ['data' => 'data*', 'ora' => 'int?', 'titolo' => 'str*', 'descrizione' => 'html?']],
        'DELETE agenda/{evento}' => ['personale', [AgendaController::class, 'destroy'], 'Elimina un proprio evento'],
    ]];
