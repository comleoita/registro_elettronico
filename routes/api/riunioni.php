<?php

use App\Http\Controllers\Api\V1\RiunioniController;

return ['nome' => 'Riunioni', 'descrizione' => 'Convocazioni, ordine del giorno, verbali da firmare e voti palesi. Il voto segreto e la firma con la password si fanno solo dal sito.', 'ordine' => 170,
    'schemi' => [
        'RiunioneElenco' => ['id' => 'int', 'titolo' => 'str', 'tipo' => 'str?', 'classe' => 'str?', 'data' => 'data', 'inizio' => 'ora', 'fine' => 'ora', 'sede' => 'str', 'stato' => 'str(calendarizzata,convocata,in_corso,in_firma,terminata,annullata)', 'stato_testo' => 'str'],
        'Riunione' => ['id' => 'int', 'titolo' => 'str', 'tipo' => 'str?', 'classe' => 'str?', 'data' => 'data', 'inizio' => 'ora', 'fine' => 'ora', 'sede' => 'str', 'stato' => 'str(calendarizzata,convocata,in_corso,in_firma,terminata,annullata)', 'stato_testo' => 'str', 'in_diretta' => 'bool', 'collegamento' => 'url? Prima della seduta. A seduta iniziata si entra dal sito, che registra la presenza',
            'ordine_del_giorno' => '[str]', 'convocazione' => 'html?', 'convocazione_pdf' => 'url?', 'verbale_pdf' => 'url?', 'partecipanti' => '[@PartecipanteRiunione]', 'votazioni' => '[@Votazione]', 'delibere' => '[@Delibera]', 'allegati' => '[@Allegato]', 'da_firmare' => 'bool'],
        'PartecipanteRiunione' => ['nome' => 'str', 'ruolo' => 'str', 'presenza' => 'str? A riunione chiusa'],
        'Votazione' => ['id' => 'int', 'domanda' => 'str', 'segreta' => 'bool', 'stato' => 'str(da_avviare,in_corso,conclusa)', 'scade_il' => 'dataora?', 'votanti' => 'int', 'aventi_diritto' => 'int?', 'hai_votato' => 'bool', 'puoi_votare' => 'bool Vero solo per un voto palese aperto', 'opzioni' => '[@OpzioneVoto]'],
        'OpzioneVoto' => ['id' => 'int', 'nome' => 'str', 'voti' => 'int? A votazione conclusa', 'nomi' => '[str] Solo per il voto palese concluso'],
        'Delibera' => ['id' => 'int', 'numero' => 'int', 'oggetto' => 'str', 'testo' => 'html?', 'approvata' => 'bool', 'favorevoli' => 'int', 'contrari' => 'int', 'astenuti' => 'int', 'pdf' => 'url?'],
        'DaFirmare' => ['riunione_id' => 'int', 'titolo' => 'str', 'data' => 'data', 'firma' => 'str(codice,grafica,presa_visione) Con "codice" si firma solo dal sito', 'documenti' => '[@DocumentoDaFirmare]'],
        'DocumentoDaFirmare' => ['codice' => 'str', 'nome' => 'str', 'url' => 'url', 'firmato' => 'bool'],
    ],
    'rotte' => [
        'GET riunioni' => ['tutti', [RiunioniController::class, 'index'], 'Riunioni', 'query' => ['vista' => 'str(mie,tutte) Tutte solo per il personale', 'q' => 'str', 'stato' => 'str', 'classe' => 'int', 'dal' => 'data', 'al' => 'data'], 'risposta' => '@RiunioneElenco', 'pagine' => true],
        'GET riunioni/firma' => ['tutti', [RiunioniController::class, 'daFirmare'], 'Documenti che aspettano la propria firma', 'risposta' => '[@DaFirmare]'],
        'POST riunioni/firma' => ['tutti', [RiunioniController::class, 'firma'], 'Firma i documenti scelti', 'corpo' => ['documenti' => 'libero* Oggetto con il numero della riunione e l\'elenco dei codici', 'firma' => 'str(grafica,presa_visione)*', 'immagine' => 'str Per la firma disegnata: data:image/jpeg;base64 con un\'immagine fino a 1200x600', 'confermo' => 'bool* La persona dichiara di aver letto i documenti'],
            'note' => 'Sono firme elettroniche interne al registro. La firma confermata con la password si fa solo dal sito: un\'app non deve mai chiedere la password.'],
        'GET riunioni/{riunione}' => ['tutti', [RiunioniController::class, 'show'], 'Una riunione', 'risposta' => '@Riunione', 'note' => 'Segna come letta la convocazione.'],
        'POST riunioni/votazioni/{votazione}/voto' => ['tutti', [RiunioniController::class, 'vota'], 'Voto palese', 'corpo' => ['opzione' => 'int*'], 'note' => 'Solo per chi ha diritto di voto e risulta presente. Le votazioni segrete rispondono 422: si vota dal sito.'],
    ]];
