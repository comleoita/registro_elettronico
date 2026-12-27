<?php

use App\Http\Controllers\Api\V1\LibriController;

return ['modulo' => 'libri', 'nome' => 'Libri di testo', 'descrizione' => 'Elenchi deliberati delle classi dei propri studenti, anche per l\'anno prossimo se già pubblicati.', 'ordine' => 150,
    'schemi' => [
        'LibriStudente' => ['studente' => '@Persona', 'elenchi' => '[@ElencoLibri]'],
        'ElencoLibri' => ['id' => 'int', 'classe' => 'str', 'anno' => 'str', 'pdf' => 'url', 'libri' => '[@LibroDiTesto]'],
        'LibroDiTesto' => ['disciplina' => 'str', 'gruppo' => 'str?', 'titolo' => 'str', 'volume' => 'str?', 'autori' => 'str?', 'editore' => 'str?', 'isbn' => 'str?', 'prezzo' => 'num?', 'da_acquistare' => 'bool', 'consigliato' => 'bool', 'nuova_adozione' => 'bool'],
    ],
    'rotte' => ['GET libri' => ['famiglia', [LibriController::class, 'index'], 'Libri dei propri studenti', 'risposta' => '[@LibriStudente]']]];
