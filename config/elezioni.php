<?php

/*
 * Elezioni degli organi collegiali: valori previsti dalle norme, proposti e quasi tutti modificabili a ogni elezione.
 * Fonti: D.Lgs. 297/1994 (artt. 5, 8, 30-38), O.M. 215/1991 e modifiche, D.P.R. 567/1996 art. 6, D.P.R. 249/1998 art. 5.
 */
return [
    'tipi' => [
        'classe' => ['nome' => 'Consigli di classe', 'descrizione' => 'Rappresentanti di studenti e genitori in ogni classe. Senza liste: si vota chiunque della propria componente.', 'icona' => 'classi', 'componenti' => ['studenti', 'genitori'], 'modo' => 'tutti'],
        'istituto' => ['nome' => 'Consiglio di istituto', 'descrizione' => 'Docenti, personale ATA, genitori e studenti. Con liste di candidati.', 'icona' => 'istituto', 'componenti' => ['docenti', 'ata', 'genitori', 'studenti'], 'modo' => 'liste'],
        'consulta' => ['nome' => 'Consulta provinciale degli studenti', 'descrizione' => 'Due studenti della scuola, per due anni. Con liste di candidati.', 'icona' => 'studenti', 'componenti' => ['studenti'], 'modo' => 'liste'],
        'garanzia' => ['nome' => 'Organo di garanzia', 'descrizione' => 'Decide sui ricorsi contro le sanzioni disciplinari. Con candidature singole.', 'icona' => 'delibere', 'componenti' => ['studenti', 'genitori'], 'modo' => 'singole'],
    ],

    /* Spenti finché il dirigente non li attiva. */
    'da_attivare' => [
        'consulta' => 'Obbligatoria per le scuole secondarie di secondo grado: ogni istituto elegge due studenti ogni due anni, entro il 31 ottobre (D.P.R. 567/1996, art. 6). Non riguarda il primo ciclo.',
        'garanzia' => 'Obbligatorio in tutte le scuole secondarie (D.P.R. 249/1998, art. 5). Composizione e modo di elezione li stabilisce il regolamento di istituto; di norma: dirigente, un docente scelto dal consiglio di istituto e, nel secondo grado, uno studente e un genitore eletti, nel primo grado due genitori eletti.',
    ],

    'componenti' => ['docenti' => 'Docenti', 'ata' => 'Personale ATA', 'genitori' => 'Genitori', 'studenti' => 'Studenti'],

    /* Parole del tagliando con il codice. */
    'votazione' => ['classe' => 'il Consiglio di classe', 'istituto' => 'il Consiglio di istituto', 'consulta' => 'la Consulta provinciale degli studenti', 'garanzia' => 'l\'Organo di garanzia'],
    'votante' => ['docenti' => 'Docente', 'ata' => 'Personale ATA', 'genitori' => 'Genitore', 'studenti' => 'Studente'],

    /* Come si vota: lo sceglie la dirigenza quando prepara l'elezione. */
    'modi' => [
        'online' => ['nome' => 'Solo online', 'descrizione' => 'Si vota dal registro con le proprie credenziali. Non si allestisce il seggio: chi non ha le credenziali non può votare.', 'verbale' => 'online', 'luogo' => 'Solo online, dal registro elettronico', 'manifesto' => 'Si vota solo online: si entra nel registro elettronico con le proprie credenziali e si apre la voce "Elezioni".'],
        'entrambi' => ['nome' => 'Online e a scuola', 'descrizione' => 'Si vota dal registro oppure al seggio, con un codice dato dalla commissione.', 'verbale' => 'online e al seggio allestito a scuola', 'luogo' => 'Online dal registro elettronico, oppure al seggio a scuola', 'manifesto' => 'Si entra nel registro elettronico con le proprie credenziali e si apre la voce "Elezioni". In alternativa si vota a scuola, al seggio, con un codice consegnato dalla commissione elettorale.'],
        'scuola' => ['nome' => 'Solo a scuola', 'descrizione' => 'Tutti votano al seggio, con un codice dato dalla commissione. Dal registro di casa non si vota.', 'verbale' => 'al seggio allestito a scuola', 'luogo' => 'Solo a scuola, al seggio', 'manifesto' => 'Si vota solo a scuola: al seggio la commissione elettorale controlla il documento e consegna un codice per votare.'],
    ],

    /* Tagliandi vuoti da ritagliare: misure del foglio in millimetri e quanti ce ne stanno. */
    'fogli' => [
        'a4' => ['largo' => 210, 'alto' => 297, 'colonne' => 2, 'righe' => 5],
        'a3' => ['largo' => 297, 'alto' => 420, 'colonne' => 3, 'righe' => 7],
    ],

    /* Documenti accettati al seggio, se l'elezione li richiede. */
    'documenti' => [
        'carta' => "Carta d'identità",
        'cie' => "Carta d'identità elettronica",
        'patente' => 'Patente',
        'soggiorno' => 'Permesso di soggiorno',
        'altro' => 'Altro documento (art. 35 D.P.R. 445/2000)',
    ],

    /* Seggio a scuola. I codici a voce sono pochi rispetto a quelli casuali: per questo scadono. */
    'seggio' => ['codice' => 'voce', 'carta' => 58, 'stampa' => false],
    'codici' => ['voce' => 'Da dire a voce, per esempio BRESCIA-5003', 'casuale' => 'Lettere e numeri, per esempio K7MPQ-4XR9T'],
    'codici_esempio' => ['voce' => 'BRESCIA-5003', 'casuale' => 'K7MPQ-4XR9T'],
    'minuti_codice_a_voce' => 30,
    /* Solo province di una parola, senza accenti né apostrofi: si dettano e si scrivono senza dubbi. */
    'province' => ['AGRIGENTO', 'ALESSANDRIA', 'ANCONA', 'AREZZO', 'ASTI', 'AVELLINO', 'BARI', 'BELLUNO', 'BENEVENTO', 'BERGAMO', 'BIELLA', 'BOLOGNA', 'BOLZANO', 'BRESCIA', 'BRINDISI', 'CAGLIARI', 'CALTANISSETTA', 'CAMPOBASSO', 'CASERTA', 'CATANIA', 'CATANZARO', 'CHIETI', 'COMO', 'COSENZA', 'CREMONA', 'CROTONE', 'CUNEO', 'ENNA', 'FERMO', 'FERRARA', 'FIRENZE', 'FOGGIA', 'FROSINONE', 'GENOVA', 'GORIZIA', 'GROSSETO', 'IMPERIA', 'ISERNIA', 'LATINA', 'LECCE', 'LECCO', 'LIVORNO', 'LODI', 'LUCCA', 'MACERATA', 'MANTOVA', 'MATERA', 'MESSINA', 'MILANO', 'MODENA', 'NAPOLI', 'NOVARA', 'NUORO', 'ORISTANO', 'PADOVA', 'PALERMO', 'PARMA', 'PAVIA', 'PERUGIA', 'PESCARA', 'PIACENZA', 'PISA', 'PISTOIA', 'PORDENONE', 'POTENZA', 'PRATO', 'RAGUSA', 'RAVENNA', 'RIETI', 'RIMINI', 'ROMA', 'ROVIGO', 'SALERNO', 'SASSARI', 'SAVONA', 'SIENA', 'SIRACUSA', 'SONDRIO', 'TARANTO', 'TERAMO', 'TERNI', 'TORINO', 'TRAPANI', 'TRENTO', 'TREVISO', 'TRIESTE', 'UDINE', 'VARESE', 'VENEZIA', 'VERCELLI', 'VERONA', 'VICENZA', 'VITERBO'],

    /* Consigli di classe (art. 5 D.Lgs. 297/1994): ordine di scuola => componente => rappresentanti. */
    'classe' => ['infanzia' => ['genitori' => 1], 'primaria' => ['genitori' => 1], 'primo_grado' => ['genitori' => 4], 'secondo_grado' => ['studenti' => 2, 'genitori' => 2]],

    /* Consiglio di istituto (art. 8): fino a 500 alunni, oltre 500. Nel secondo grado i posti dei genitori si dividono con gli studenti. */
    'istituto' => [
        'primo' => ['docenti' => [6, 8], 'ata' => [1, 2], 'genitori' => [6, 8]],
        'secondo' => ['docenti' => [6, 8], 'ata' => [1, 2], 'genitori' => [3, 4], 'studenti' => [3, 4]],
    ],
    'garanzia' => ['primo' => ['genitori' => 2], 'secondo' => ['studenti' => 1, 'genitori' => 1]],

    'commissione' => ['presidente' => 'Presidente', 'segretario' => 'Segretario', 'membro' => 'Componente'],

    /* Con meno votanti i voti dei singoli candidati non si scrivono: si capirebbe chi ha votato chi. */
    'minimo_votanti' => 3,
];
