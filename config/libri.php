<?php

/*
 * Libri di testo. Tetti di spesa del D.M. 51 del 26 marzo 2026, allegati 1 e 2 (anno scolastico 2026/2027):
 * per ogni percorso il nome e gli importi in euro dal primo all'ultimo anno; null dove il decreto non indica un importo.
 * Gli importi degli anni successivi si scrivono dal registro, in Libri di testo > Tetti di spesa.
 */
return [
    'anno' => 2026,

    'fonte' => 'D.M. 51/2026',

    // Incremento massimo del tetto, da motivare in collegio e far approvare dal consiglio di istituto (art. 1, c. 4).
    'incremento' => 20,

    'tetti' => [
        'primo_grado' => ['Scuola secondaria di primo grado', [303, 121, 136]],
        'classico' => ['Liceo classico', [346, 199, 395, 326, 336]],
        'scientifico' => ['Liceo scientifico', [331, 230, 331, 297, 321]],
        'applicate' => ['Liceo scientifico, opzione scienze applicate', [314, 215, 331, 297, 321]],
        'sportivo' => ['Liceo scientifico, sezione a indirizzo sportivo', [314, 215, 331, 297, 321]],
        'artistico' => ['Liceo artistico', [283, 189, 267, 203, 213]],
        'umane' => ['Liceo delle scienze umane', [331, 189, 321, 244, 256]],
        'economico_sociale' => ['Liceo delle scienze umane, opzione economico-sociale', [331, 189, 321, 244, 256]],
        'made_in_italy' => ['Liceo del made in Italy', [331, 189, 321, null, null]],
        'linguistico' => ['Liceo linguistico', [346, 199, 321, 326, 336]],
        'musicale' => ['Liceo musicale e coreutico, sezione musicale', [293, 189, 314, 203, 213]],
        'coreutico' => ['Liceo musicale e coreutico, sezione coreutica', [273, 168, 314, 203, 213]],
        'tecnico_economico' => ['Istituti tecnici, settore economico', [329, 215, 297, 267, 233]],
        'tecnico_tecnologico' => ['Istituti tecnici, settore tecnologico-ambientale', [346, 230, 321, 285, 244]],
        'agricoltura' => ['Professionale: agricoltura, sviluppo rurale e risorse forestali e montane', [298, 168, 213, 192, 149]],
        'sanita' => ['Professionale: servizi per la sanità e l\'assistenza sociale', [278, 152, 210, 192, 128]],
        'odontotecnico' => ['Professionale: odontotecnico', [293, 157, 210, 192, 128]],
        'ottico' => ['Professionale: ottico', [293, 157, 210, 192, 128]],
        'alberghiero' => ['Professionale: enogastronomia e ospitalità alberghiera', [324, 167, 205, 228, 138]],
        'commerciale' => ['Professionale: servizi commerciali', [278, 167, 233, 192, 138]],
        'industria' => ['Professionale: industria e artigianato per il made in Italy', [278, 152, 173, 182, 133]],
        'manutenzione' => ['Professionale: manutenzione e assistenza tecnica', [267, 147, 173, 182, 133]],
        'pesca' => ['Professionale: pesca commerciale e produzioni ittiche', [278, 152, 173, 182, 133]],
        'acque' => ['Professionale: gestione delle acque e risanamento ambientale', [278, 152, 173, 182, 133]],
        'cultura' => ['Professionale: servizi per la cultura e lo spettacolo', [278, 152, 173, 182, 133]],
    ],

    // Dal nome dell'indirizzo al percorso della tabella: vale la prima espressione trovata in "gruppo nome".
    'percorsi' => [
        'liceo.*scienze applicate' => 'applicate', 'liceo.*sportivo' => 'sportivo', 'liceo scientifico' => 'scientifico', 'liceo classico' => 'classico', 'liceo linguistico' => 'linguistico', 'liceo artistico' => 'artistico',
        'liceo.*economico-sociale' => 'economico_sociale', 'liceo.*scienze umane' => 'umane', 'liceo.*made in italy' => 'made_in_italy', 'liceo.*sezione coreutica' => 'coreutico', 'liceo.*sezione musicale' => 'musicale',
        'tecnici, settore economico' => 'tecnico_economico', 'tecnici, settore tecnologico' => 'tecnico_tecnologico',
        'professionali agricoltura' => 'agricoltura', 'odontotecnico' => 'odontotecnico', 'ottico' => 'ottico', 'professionali.*sanità' => 'sanita', 'professionali enogastronomia' => 'alberghiero', 'professionali servizi commerciali' => 'commerciale',
        'professionali industria' => 'industria', 'professionali manutenzione' => 'manutenzione', 'professionali pesca' => 'pesca', 'professionali gestione delle acque' => 'acque', 'professionali servizi (per la cultura|culturali)' => 'cultura',
    ],

    // Elenchi delle adozioni pubblicati dal Ministero, uno per regione.
    'catalogo' => 'https://dati.istruzione.it/opendata/opendata/catalogo/elements1/leaf/?datasetId=',
    'regioni' => [
        'DS0701ALTABRUZZO' => 'Abruzzo', 'DS0702ALTBASILICATA' => 'Basilicata', 'DS0703ALTCALABRIA' => 'Calabria', 'DS0704ALTCAMPANIA' => 'Campania', 'DS0705ALTEMILIAROMAGNA' => 'Emilia-Romagna', 'DS0706ALTFRIULIVENEZIAGIULIA' => 'Friuli-Venezia Giulia',
        'DS0707ALTLAZIO' => 'Lazio', 'DS0708ALTLIGURIA' => 'Liguria', 'DS0709ALTLOMBARDIA' => 'Lombardia', 'DS0710ALTMARCHE' => 'Marche', 'DS0711ALTMOLISE' => 'Molise', 'DS0712ALTPIEMONTE' => 'Piemonte', 'DS0713ALTPUGLIA' => 'Puglia',
        'DS0714ALTSARDEGNA' => 'Sardegna', 'DS0715ALTSICILIA' => 'Sicilia', 'DS0716ALTTOSCANA' => 'Toscana', 'DS0717ALTTRENTINOALTOADIGE' => 'Trentino-Alto Adige', 'DS0718ALTUMBRIA' => 'Umbria', 'DS0719ALTVALLEDAOSTA' => 'Valle d\'Aosta', 'DS0720ALTVENETO' => 'Veneto',
    ],

    // Copertine: si prova ogni servizio nell'ordine. Al posto di {isbn} va il codice del libro.
    'copertine' => [
        'biblioteche' => 'https://covers.biblioteche.cloud/covers/{isbn}',
        'openlibrary' => 'https://covers.openlibrary.org/b/isbn/{isbn}-L.jpg?default=false',
    ],

    // Dati dei libri che mancano negli elenchi del Ministero: catalogo del Servizio bibliotecario nazionale.
    'sbn' => 'https://opac.sbn.it/opacmobilegw/search.json',
];
