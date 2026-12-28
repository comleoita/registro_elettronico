<?php

use App\Http\Controllers\Api\V1\OrarioController;

return ['modulo' => 'orario', 'nome' => 'Orario', 'descrizione' => 'Orario di classi, docenti e aule. Le ore di sostegno le vede solo il personale.', 'ordine' => 110,
    'schemi' => [
        'SoggettiOrario' => ['proprio' => '@SoggettoOrario? Da cui partire: la propria classe o il proprio orario di docente', 'classi' => '[@Voce]', 'docenti' => '[@Voce]', 'aule' => '[@Voce]'],
        'SoggettoOrario' => ['tipo' => 'str(classe,docente,aula)', 'id' => 'int', 'gruppo_id' => 'int?'],
        'OrarioCompleto' => ['tipo' => 'str(classe,docente,aula)', 'id' => 'int', 'nome' => 'str', 'gruppi' => '[@GruppoClasse] Solo per una classe articolata', 'lezioni' => '[@LezioneSettimana]', 'disposizioni' => '[@OraSettimana] Ore a disposizione, solo per un docente'],
        'LezioneSettimana' => ['giorno' => 'int Da 1 (lunedì) a 6', 'ora' => 'int', 'classe' => 'str Con l\'eventuale gruppo', 'materia' => '@Materia', 'docente' => 'str', 'supplente' => 'str?', 'aula' => 'str?'],
        'OraSettimana' => ['giorno' => 'int', 'ora' => 'int'],
    ],
    'rotte' => [
        'GET orario' => ['tutti', [OrarioController::class, 'index'], 'Classi, docenti e aule di cui si può vedere l\'orario', 'risposta' => '@SoggettiOrario'],
        'GET orario/{tipo}/{id}' => ['tutti', [OrarioController::class, 'show'], 'Orario settimanale', 'testi' => ['tipo' => ['classe', 'docente', 'aula']], 'query' => ['gruppo' => 'int Per una classe articolata: solo le lezioni di quel gruppo'], 'risposta' => '@OrarioCompleto'],
    ]];
