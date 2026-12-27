<?php

use App\Http\Controllers\Api\V1\ElezioniController;

return ['modulo' => 'elezioni', 'nome' => 'Elezioni', 'descrizione' => 'Solo lo stato delle elezioni e le nomine. Non si vota da qui: un\'app riceverebbe la scelta insieme al token che dice chi è l\'elettore, e la segretezza dipenderebbe da chi l\'ha scritta. Il voto avviene nella pagina del registro, aperta nel browser.', 'ordine' => 180,
    'schemi' => [
        'Elezioni' => ['si_vota' => '[@DaVotare] Votazioni aperte in cui la persona non ha ancora votato', 'nomine' => '[@NominaElettiva]'],
        'DaVotare' => ['elezione_id' => 'int', 'titolo' => 'str', 'collegio' => 'str', 'fino_al' => 'dataora', 'online' => 'bool Falso se si vota solo al seggio', 'pagina' => 'url Da aprire nel browser per votare'],
        'NominaElettiva' => ['id' => 'int', 'carica' => 'str', 'dal' => 'data', 'stato' => 'str', 'decreto' => 'url'],
        'ElezioneElenco' => ['id' => 'int', 'titolo' => 'str', 'anno' => 'str', 'periodo' => 'str', 'apre' => 'dataora', 'chiude' => 'dataora', 'stato' => 'str', 'pagina' => 'url'],
    ],
    'rotte' => [
        'GET elezioni/mie' => ['tutti', [ElezioniController::class, 'mie'], 'Voti da esprimere e nomine ricevute', 'risposta' => '@Elezioni'],
        'GET elezioni' => ['tutti', [ElezioniController::class, 'index'], 'Elezioni che riguardano la persona', 'risposta' => '@ElezioneElenco', 'pagine' => true],
    ]];
