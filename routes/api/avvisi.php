<?php

use App\Http\Controllers\Api\V1\AvvisiController;

return ['nome' => 'Avvisi', 'descrizione' => 'Notifiche ricevute nel registro. Per ora l\'app le legge da qui: le notifiche push non sono ancora inviate.', 'ordine' => 30,
    'schemi' => ['Avviso' => ['id' => 'int', 'argomento' => 'str Per esempio circolare, voto, colloquio, richiesta', 'titolo' => 'str', 'testo' => 'str?', 'data' => 'dataora', 'letto' => 'bool', 'pagina' => 'url? Pagina del registro a cui si riferisce']],
    'rotte' => [
        'GET avvisi' => ['tutti', [AvvisiController::class, 'index'], 'Avvisi ricevuti, dal più recente', 'query' => ['vista' => 'str(nuovi,tutti) Di norma solo quelli da leggere'], 'risposta' => '@Avviso', 'pagine' => true],
        'POST avvisi/letti' => ['tutti', [AvvisiController::class, 'letti'], 'Segna come letti', 'corpo' => ['avvisi' => '[int] Senza elenco li segna tutti']],
    ]];
