<?php

use App\Http\Controllers\Api\V1\AttivitaController;

return ['nome' => 'Attività extrascolastiche', 'descrizione' => 'Per le famiglie attività, presenze e attestati; per i docenti referenti l\'appello degli incontri.', 'ordine' => 160,
    'schemi' => [
        'AttivitaStudente' => ['studente' => '@Persona', 'attivita' => '[@AttivitaSeguita]', 'attestati' => '[@Attestato]'],
        'AttivitaSeguita' => ['id' => 'int', 'titolo' => 'str', 'descrizione' => 'html?', 'dal' => 'data', 'al' => 'data', 'referente' => 'str', 'luogo' => 'str?', 'minuti_frequentati' => 'int', 'minuti_totali' => 'int', 'percentuale' => 'num?', 'incontri' => '[@IncontroSeguito]'],
        'IncontroSeguito' => ['id' => 'int', 'data' => 'data', 'inizio' => 'ora', 'fine' => 'ora', 'aula' => 'str?', 'argomento' => 'str?', 'presente' => 'bool? Vuoto se l\'appello non è ancora fatto', 'minuti' => 'int?'],
        'Attestato' => ['id' => 'int', 'attivita' => 'str', 'anno' => 'str', 'emesso_il' => 'data', 'pdf' => 'url'],
        'AttivitaElenco' => ['id' => 'int', 'titolo' => 'str', 'dal' => 'data', 'al' => 'data', 'referente' => 'str', 'studenti' => 'int', 'incontri' => 'int', 'conclusa' => 'bool'],
        'AttivitaScheda' => ['id' => 'int', 'titolo' => 'str', 'descrizione' => 'html?', 'dal' => 'data', 'al' => 'data', 'referente' => 'str', 'docenti' => '[str]', 'luogo' => 'str?', 'conclusa' => 'bool', 'incontri' => '[@IncontroElenco]', 'studenti' => '[@FrequenzaAttivita]'],
        'IncontroElenco' => ['id' => 'int', 'data' => 'data', 'inizio' => 'ora', 'fine' => 'ora', 'aula' => 'str?', 'gruppo' => 'str?', 'argomento' => 'str?', 'registrato' => 'bool'],
        'FrequenzaAttivita' => ['studente' => '@Persona', 'classe' => 'str?', 'gruppo' => 'str?', 'minuti_frequentati' => 'int', 'minuti_totali' => 'int', 'percentuale' => 'num?'],
        'IncontroAppello' => ['id' => 'int', 'attivita' => 'str', 'data' => 'data', 'inizio' => 'ora', 'fine' => 'ora', 'minuti' => 'int', 'argomento' => 'str?', 'registrato' => 'bool', 'modificabile' => 'bool', 'studenti' => '[@PresenzaIncontro]'],
        'PresenzaIncontro' => ['studente' => '@Persona', 'classe' => 'str?', 'minuti' => 'int? Vuoto se l\'appello non è ancora fatto, 0 se assente'],
    ],
    'rotte' => [
        'GET attivita/studenti' => ['famiglia', [AttivitaController::class, 'famiglia'], 'Attività e attestati dei propri studenti', 'risposta' => '[@AttivitaStudente]'],
        'GET attivita' => ['personale', [AttivitaController::class, 'index'], 'Attività che si seguono; tutte per segreteria e dirigenza', 'risposta' => '[@AttivitaElenco]'],
        'GET attivita/{attivita}' => ['personale', [AttivitaController::class, 'show'], 'Incontri e frequenza', 'risposta' => '@AttivitaScheda'],
        'GET attivita/incontri/{incontro}' => ['personale', [AttivitaController::class, 'incontro'], 'Appello di un incontro', 'risposta' => '@IncontroAppello'],
        'PUT attivita/incontri/{incontro}' => ['personale', [AttivitaController::class, 'presenze'], 'Salva l\'appello', 'corpo' => ['argomento' => 'str*', 'presenti' => 'libero Oggetto con il numero di ogni studente presente e valore 1', 'minuti' => 'libero Oggetto con il numero dello studente e i minuti, solo per chi arriva dopo o esce prima']],
    ]];
