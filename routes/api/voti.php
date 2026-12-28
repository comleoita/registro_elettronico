<?php

use App\Http\Controllers\Api\V1\VotiController;

return ['modulo' => 'registro', 'nome' => 'Voti dei docenti', 'descrizione' => 'Voti delle proprie materie e quadro delle medie per coordinatore e dirigenza. La segreteria non vede i voti giornalieri.', 'ordine' => 90,
    'schemi' => [
        'MaterieVoti' => ['cattedre' => '[@CattedraVoti]', 'classi' => '[@Classe] Classi di cui si può vedere il quadro delle medie'],
        'CattedraVoti' => ['id' => 'int', 'classe' => '@Classe', 'materia' => '@Materia', 'nome' => 'str Materia con l\'eventuale gruppo'],
        'Griglia' => ['cattedra' => '@CattedraVoti', 'scelte' => '[@Voce] Voti ammessi per questa materia', 'periodi' => '[@GrigliaPeriodo]'],
        'GrigliaPeriodo' => ['periodo' => '@Periodo', 'chiuso' => 'bool Scrutinio chiuso: i voti non si modificano', 'puo_scrivere' => 'bool', 'studenti' => '[@StudenteVoti]'],
        'StudenteVoti' => ['studente' => '@Persona', 'media' => 'num?', 'media_testo' => 'str', 'insufficiente' => 'bool', 'voti' => '[@VotoDocente]'],
        'VotoDocente' => ['id' => 'int', 'data' => 'data', 'voto' => 'str', 'valore' => 'num?', 'tipo' => 'str(orale,scritto,pratico)', 'peso' => 'int', 'descrizione' => 'str?', 'commento' => 'str? Lo legge la famiglia', 'nota_interna' => 'str? Solo quando il voto è modificabile', 'recuperato' => 'bool', 'colonna' => 'int?', 'docente' => 'str?', 'modificabile' => 'bool'],
        'QuadroMedie' => ['classe' => '@Classe', 'periodo' => '@Periodo', 'materie' => '[@Materia]', 'studenti' => '[@MedieStudente]'],
        'MedieStudente' => ['studente' => '@Persona', 'medie' => '[@MediaMateria]'],
        'MediaMateria' => ['materia_id' => 'int', 'media' => 'num', 'media_testo' => 'str', 'insufficiente' => 'bool'],
    ],
    'rotte' => [
        'GET voti' => ['personale', [VotiController::class, 'index'], 'Materie e classi di cui si vedono i voti', 'risposta' => '@MaterieVoti'],
        'GET voti/cattedre/{cattedra}' => ['personale', [VotiController::class, 'show'], 'Voti di una materia in una classe', 'risposta' => '@Griglia'],
        'POST voti/cattedre/{cattedra}' => ['personale', [VotiController::class, 'store'], 'Registra un voto o quelli di tutta la classe', 'corpo' => ['data' => 'data*', 'tipo' => 'str(orale,scritto,pratico)*', 'peso' => 'int* Da 0 a 100; 0 non fa media', 'descrizione' => 'str?', 'alunno_id' => 'int Per un solo voto', 'voto' => 'str Per un solo voto, per esempio "7+" o "NC"', 'commento' => 'str? Lo legge la famiglia', 'nota_interna' => 'str?', 'senza_voto' => 'bool Solo un\'annotazione',
            'voti' => 'libero Per la classe: oggetto con il numero dello studente e il voto come testo', 'commenti' => 'libero Per la classe: oggetto con il numero dello studente e il commento', 'colonna' => 'int?']],
        'PUT voti/{voto}' => ['personale', [VotiController::class, 'update'], 'Corregge un voto', 'corpo' => ['voto' => 'str*', 'data' => 'data*', 'tipo' => 'str(orale,scritto,pratico)*', 'peso' => 'int*', 'descrizione' => 'str?', 'commento' => 'str?', 'nota_interna' => 'str?', 'recuperato' => 'bool'], 'note' => 'Vanno inviati tutti i campi, anche quelli che non cambiano.'],
        'DELETE voti/{voto}' => ['personale', [VotiController::class, 'destroy'], 'Elimina un voto'],
        'GET voti/classi/{classe}' => ['personale', [VotiController::class, 'classe'], 'Quadro delle medie di una classe', 'query' => ['periodo' => 'int Di norma quello in corso'], 'risposta' => '@QuadroMedie'],
    ]];
