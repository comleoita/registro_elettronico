<?php

/*
 * Documenti del registro che possono ricevere un numero di protocollo.
 * Ogni voce: nome, quando scatta, verso, titolario, modo predefinito (automatico, proposta, no),
 * anni di conservazione del massimario per le scuole (9999 = senza limite), riservata.
 * La scuola cambia modo, titolario e riservatezza dalle impostazioni del protocollo.
 */
return [
    'tipi' => [
        'circolare' => ['nome' => 'Circolari', 'quando' => 'alla pubblicazione', 'verso' => 'interno', 'voce' => 'I.1', 'modo' => 'automatico', 'conservazione' => 9999],
        'comunicazione' => ['nome' => 'Comunicazioni', 'quando' => 'alla pubblicazione', 'verso' => 'interno', 'voce' => 'I.1', 'modo' => 'proposta', 'conservazione' => 9999],
        'richiesta_docente' => ['breve' => 'richiesta', 'nome' => 'Richieste di ferie, permesso e scambio', 'quando' => 'quando il docente le invia', 'verso' => 'entrata', 'voce' => 'VII.4', 'modo' => 'automatico', 'conservazione' => 6],
        'esito_docente' => ['breve' => 'risposta', 'nome' => 'Risposte a ferie, permessi e scambi', 'quando' => 'quando si decide', 'verso' => 'uscita', 'voce' => 'VII.4', 'modo' => 'automatico', 'conservazione' => 6],
        'richiesta_gita' => ['breve' => 'richiesta', 'nome' => 'Richieste di gita', 'quando' => 'quando il docente le invia', 'verso' => 'entrata', 'voce' => 'IV.6', 'modo' => 'automatico', 'conservazione' => 6],
        'esito_gita' => ['breve' => 'risposta', 'nome' => 'Risposte alle richieste di gita', 'quando' => 'quando si decide', 'verso' => 'uscita', 'voce' => 'IV.6', 'modo' => 'automatico', 'conservazione' => 6],
        'richiesta_famiglia' => ['breve' => 'richiesta', 'nome' => 'Richieste di famiglie e studenti', 'quando' => 'quando arrivano', 'verso' => 'entrata', 'voce' => 'V.4', 'modo' => 'automatico', 'conservazione' => null],
        'esito_famiglia' => ['breve' => 'risposta', 'nome' => 'Risposte a famiglie e studenti', 'quando' => 'quando si decide', 'verso' => 'uscita', 'voce' => 'V.4', 'modo' => 'automatico', 'conservazione' => null],
        'richiesta_assemblea' => ['breve' => 'richiesta', 'nome' => 'Richieste di assemblea degli studenti', 'quando' => 'quando arrivano', 'verso' => 'entrata', 'voce' => 'II.8', 'modo' => 'automatico', 'conservazione' => 6],
        'esito_assemblea' => ['breve' => 'risposta', 'nome' => 'Risposte alle richieste di assemblea', 'quando' => 'quando si decide', 'verso' => 'uscita', 'voce' => 'II.8', 'modo' => 'automatico', 'conservazione' => 6],
        'evacuazione' => ['nome' => 'Verbali delle prove di evacuazione', 'quando' => 'quando arrivano', 'verso' => 'interno', 'voce' => 'VI.9', 'modo' => 'proposta', 'conservazione' => null],
        'autorizzazione' => ['nome' => 'Autorizzazioni per uscite e iniziative', 'quando' => 'alla pubblicazione', 'verso' => 'uscita', 'voce' => 'IV.6', 'modo' => 'automatico', 'conservazione' => 6],
        'documento_maggio' => ['nome' => 'Documento del 15 maggio', 'quando' => 'all\'approvazione', 'verso' => 'interno', 'voce' => 'IV.5', 'modo' => 'automatico', 'conservazione' => 9999],
        'documento_didattico' => ['nome' => 'Piani di lavoro, programmi e relazioni finali', 'quando' => 'all\'approvazione', 'verso' => 'interno', 'voce' => 'IV.5', 'modo' => 'proposta', 'conservazione' => 9999],
        'pagella' => ['nome' => 'Pagelle', 'quando' => 'quando si pubblicano alle famiglie', 'verso' => 'interno', 'voce' => 'V.4', 'modo' => 'automatico', 'conservazione' => 9999],
        'tabellone' => ['breve' => 'tabellone', 'nome' => 'Tabelloni degli scrutini', 'quando' => 'alla chiusura dello scrutinio', 'verso' => 'interno', 'voce' => 'IV.10', 'modo' => 'automatico', 'conservazione' => 9999],
        'verbale_scrutinio' => ['breve' => 'verbale', 'nome' => 'Verbali degli scrutini', 'quando' => 'alla chiusura dello scrutinio', 'verso' => 'interno', 'voce' => 'II.2', 'modo' => 'automatico', 'conservazione' => 9999],
        'competenze' => ['nome' => 'Certificazioni delle competenze', 'quando' => 'al rilascio', 'verso' => 'uscita', 'voce' => 'V.4', 'modo' => 'automatico', 'conservazione' => 9999],
        'nota' => ['nome' => 'Note disciplinari', 'quando' => 'quando si scrivono', 'verso' => 'interno', 'voce' => 'V.5', 'modo' => 'no', 'conservazione' => 9999, 'riservata' => true],
        'provvedimento' => ['nome' => 'Richiami e provvedimenti disciplinari', 'quando' => 'quando la dirigenza indica il provvedimento', 'verso' => 'interno', 'voce' => 'V.5', 'modo' => 'automatico', 'conservazione' => 9999, 'riservata' => true],
        'convocazione' => ['breve' => 'convocazione', 'nome' => 'Convocazioni delle riunioni', 'quando' => 'all\'invio', 'verso' => 'interno', 'voce' => null, 'modo' => 'automatico', 'conservazione' => 6],
        'verbale' => ['breve' => 'verbale', 'nome' => 'Verbali delle riunioni', 'quando' => 'quando la riunione è terminata', 'verso' => 'interno', 'voce' => null, 'modo' => 'automatico', 'conservazione' => 9999],
        'delibera' => ['nome' => 'Delibere', 'quando' => 'quando la riunione è terminata', 'verso' => 'interno', 'voce' => null, 'modo' => 'automatico', 'conservazione' => 9999],
        'attestato' => ['nome' => 'Attestati', 'quando' => 'all\'emissione', 'verso' => 'uscita', 'voce' => 'IV.2', 'modo' => 'automatico', 'conservazione' => null],
        'certificato' => ['nome' => 'Certificati della segreteria', 'quando' => 'all\'emissione', 'verso' => 'uscita', 'voce' => null, 'modo' => 'automatico', 'conservazione' => null],
        'manifesto_elezione' => ['breve' => 'manifesto', 'nome' => 'Manifesti delle elezioni', 'quando' => 'quando si pubblicano', 'verso' => 'interno', 'voce' => 'I.7', 'modo' => 'automatico', 'conservazione' => 6],
        'verbale_elezione' => ['breve' => 'verbale', 'nome' => 'Verbali delle elezioni', 'quando' => 'alla proclamazione', 'verso' => 'interno', 'voce' => 'I.7', 'modo' => 'automatico', 'conservazione' => 9999],
        'eletti_elezione' => ['breve' => 'manifesto degli eletti', 'nome' => 'Manifesti degli eletti', 'quando' => 'alla proclamazione', 'verso' => 'interno', 'voce' => 'I.7', 'modo' => 'automatico', 'conservazione' => 9999],
        'nomina_elezione' => ['nome' => 'Decreti di nomina degli eletti', 'quando' => 'alla proclamazione', 'verso' => 'uscita', 'voce' => 'I.7', 'modo' => 'automatico', 'conservazione' => 9999],
        'nomina_incarico' => ['nome' => 'Decreti di nomina per gli incarichi', 'quando' => 'quando lo chiede chi nomina', 'verso' => 'uscita', 'voce' => null, 'modo' => 'automatico', 'conservazione' => 9999],
        'verbale_affidamento' => ['nome' => 'Verbali di consegna dei beni affidati', 'quando' => 'quando lo chiede chi affida il bene', 'verso' => 'interno', 'voce' => 'VI.10', 'modo' => 'automatico', 'conservazione' => null],
        'verbale_riconsegna' => ['nome' => 'Verbali di riconsegna dei beni affidati', 'quando' => 'alla riconsegna', 'verso' => 'interno', 'voce' => 'VI.10', 'modo' => 'automatico', 'conservazione' => null],
        'discarico_inventario' => ['breve' => 'provvedimento', 'nome' => 'Provvedimenti di discarico dall\'inventario', 'quando' => 'all\'emissione', 'verso' => 'interno', 'voce' => 'VI.7', 'modo' => 'automatico', 'conservazione' => 9999],
        'verbale_ricognizione' => ['breve' => 'verbale', 'nome' => 'Verbali di ricognizione dei beni inventariati', 'quando' => 'alla chiusura', 'verso' => 'interno', 'voce' => 'VI.7', 'modo' => 'automatico', 'conservazione' => 9999],
        'convenzione_fsl' => ['nome' => 'Convenzioni per la formazione scuola-lavoro', 'quando' => 'quando si carica la copia firmata', 'verso' => 'entrata', 'voce' => 'IV.6', 'modo' => 'automatico', 'conservazione' => null],
        'patto_fsl' => ['nome' => 'Patti formativi della scuola-lavoro', 'quando' => 'quando si carica la copia firmata', 'verso' => 'entrata', 'voce' => 'IV.6', 'modo' => 'automatico', 'conservazione' => null],
        'avviso_erasmus' => ['breve' => 'avviso', 'nome' => 'Avvisi di selezione Erasmus', 'quando' => 'alla pubblicazione', 'verso' => 'interno', 'voce' => 'IV.6', 'modo' => 'automatico', 'conservazione' => null],
        'candidatura_erasmus' => ['breve' => 'candidatura', 'nome' => 'Candidature Erasmus', 'quando' => 'quando si inviano o un genitore le conferma', 'verso' => 'entrata', 'voce' => 'IV.6', 'modo' => 'automatico', 'conservazione' => null],
        'graduatoria_erasmus' => ['breve' => 'graduatoria', 'nome' => 'Graduatorie Erasmus', 'quando' => 'quando diventano definitive', 'verso' => 'interno', 'voce' => 'IV.6', 'modo' => 'automatico', 'conservazione' => null],
        'atto_erasmus' => ['breve' => 'documento', 'nome' => 'Lettere di incarico, programmi e attestati Erasmus', 'quando' => 'quando si emettono', 'verso' => 'uscita', 'voce' => 'IV.6', 'modo' => 'automatico', 'conservazione' => null],
        'documento_erasmus' => ['nome' => 'Convenzioni, accordi e rapporti Erasmus firmati', 'quando' => 'quando lo chiede chi carica il file', 'verso' => 'entrata', 'voce' => 'IV.6', 'modo' => 'automatico', 'conservazione' => null],
        'documento_riservato' => ['nome' => 'PEI, PDP e documenti riservati degli studenti', 'quando' => 'al caricamento', 'verso' => 'interno', 'voce' => null, 'modo' => 'automatico', 'conservazione' => 9999, 'riservata' => true, 'sempre_riservata' => true],
        'richiesta_accesso' => ['breve' => 'richiesta', 'nome' => 'Richieste di accesso ai documenti', 'quando' => 'quando si registrano', 'verso' => 'entrata', 'voce' => 'I.4', 'modo' => 'automatico', 'conservazione' => null, 'riservata' => true, 'sempre_riservata' => true],
        'esito_accesso' => ['breve' => 'provvedimento', 'nome' => 'Provvedimenti sulle richieste di accesso', 'quando' => 'quando si decide', 'verso' => 'uscita', 'voce' => 'I.4', 'modo' => 'automatico', 'conservazione' => null, 'riservata' => true, 'sempre_riservata' => true],
        'documento_studente' => ['nome' => 'Altri documenti degli studenti', 'quando' => 'al caricamento', 'verso' => 'interno', 'voce' => 'V.4', 'modo' => 'proposta', 'conservazione' => 9999],
    ],

    'modi' => ['automatico' => 'Subito, da solo', 'proposta' => 'Lo decide la segreteria', 'no' => 'No'],
    'versi' => ['entrata' => 'Entrata', 'uscita' => 'Uscita', 'interno' => 'Interno'],
    'mezzi' => ['registro' => 'Registro elettronico', 'pec' => 'PEC', 'email' => 'Email', 'consegna' => 'Consegna a mano', 'posta' => 'Posta', 'raccomandata' => 'Raccomandata', 'web' => 'Portale o sito web', 'altro' => 'Altro'],
    'soggetti' => ['ente' => 'Ente o azienda', 'pa' => 'Pubblica amministrazione', 'persona' => 'Persona', 'anonimo' => 'Mittente sconosciuto o anonimo'],
    'fascicoli' => ['studente' => 'Studenti', 'personale' => 'Personale', 'classe' => 'Classi', 'affare' => 'Affari e procedimenti', 'serie' => 'Serie annuali'],
    'conservazione' => [1 => '1 anno', 5 => '5 anni', 6 => '6 anni', 10 => '10 anni', 50 => '50 anni', 9999 => 'Senza limite'],
    'uffici' => 'Didattica, Personale, Amministrazione, Affari generali, Dirigenza',

    /* Organo della riunione (dal nome del tipo) => titolario. */
    'organi' => ['consiglio di istituto' => 'II.1', 'consiglio di circolo' => 'II.1', 'giunta' => 'II.4', 'collegio' => 'II.3', 'consiglio di classe' => 'II.2', 'interclasse' => 'II.2', 'intersezione' => 'II.2', 'scrutinio' => 'II.2', 'comitato di valutazione' => 'II.7'],
];
