<?php

/*
 * Sito della scuola: sezioni, tipi di contenuto, voci di menu ed elenchi seguono il modello
 * per i siti delle scuole di Designers Italia. Le voci della trasparenza sono quelle
 * dell'allegato al D.Lgs. 33/2013.
 */
$editor = fn (string $nome, ?string $aiuto = null, bool $serve = false) => ['nome' => $nome, 'tipo' => 'editor', 'aiuto' => $aiuto, 'serve' => $serve];
$testo = fn (string $nome, ?string $aiuto = null, string $tipo = 'testo') => ['nome' => $nome, 'tipo' => $tipo, 'aiuto' => $aiuto, 'serve' => false];
$legame = fn (string $nome, string $con, bool $molti = false) => ['nome' => $nome, 'tipo' => $molti ? 'contenuti' : 'contenuto', 'con' => $con, 'aiuto' => null, 'serve' => false];
$contatti = ['telefono' => $testo('Telefono'), 'email' => $testo('Email', null, 'email'), 'pec' => $testo('PEC', null, 'email')];

return [
    // Indirizzo da cui si scarica il codice di questa installazione (richiesto dalla licenza AGPL).
    'sorgente' => env('REGISTRO_SORGENTE') ?: 'https://github.com/comleoita/registro_elettronico',

    // Facoltativo: altri nomi, separati da virgola, con cui si raggiunge il registro oltre ad APP_URL. Se ci sono, ogni nome sconosciuto riceve "pagina non trovata".
    'host' => array_values(array_filter(array_map('trim', explode(',', strtolower((string) env('REGISTRO_HOST')))))),

    'sezioni' => [
        'scuola' => ['Scuola', 'la-scuola'],
        'servizi' => ['Servizi', 'servizi'],
        'novita' => ['Novità', 'novita'],
        'didattica' => ['Didattica', 'didattica'],
    ],

    /*
     * Tipi di contenuto: nome, plurale, sezione, indirizzo, etichetta del testo principale, categorie e campi propri.
     * "serve" indica i campi richiesti dal modello ministeriale: se mancano il sito lo segnala, ma si può salvare.
     */
    'tipi' => [
        'notizia' => ['nome' => 'Notizia', 'plurale' => 'Notizie', 'sezione' => 'novita', 'percorso' => 'novita/notizie', 'testo' => 'Testo', 'icona' => 'circolari', 'articolo' => 'Nuova notizia',
            'categorie' => ['Notizie', 'Articoli', 'Rassegna stampa'], 'campi' => ['video' => $testo('Video', 'Indirizzo di un video di YouTube o Vimeo. Si carica solo quando il visitatore lo apre.', 'url')]],
        'evento' => ['nome' => 'Evento', 'plurale' => 'Eventi', 'sezione' => 'novita', 'percorso' => 'novita/eventi', 'testo' => 'Descrizione', 'icona' => 'calendario', 'articolo' => 'Nuovo evento', 'periodo' => true,
            'categorie' => ['Evento', 'Open day', 'Incontro', 'Spettacolo', 'Gara', 'Scadenza'], 'campi' => ['luogo' => $legame('Luogo della scuola', 'luogo'), 'dove' => $testo('Oppure altro luogo', 'Nome e indirizzo.'), 'destinatari' => $testo('A chi è rivolto'), 'costo' => $testo('Costo'), 'link' => $testo('Indirizzo per prenotare o partecipare', null, 'url')] + $contatti],
        'pagina' => ['nome' => 'Pagina', 'plurale' => 'Pagine', 'sezione' => null, 'percorso' => 'pagine', 'testo' => 'Testo', 'icona' => 'documenti', 'articolo' => 'Nuova pagina', 'categorie' => [], 'campi' => ['video' => $testo('Video', 'Indirizzo di un video di YouTube o Vimeo.', 'url')]],
        'servizio' => ['nome' => 'Servizio', 'plurale' => 'Servizi', 'sezione' => 'servizi', 'percorso' => 'servizi/scheda', 'testo' => 'Cos\'è', 'icona' => 'richieste', 'articolo' => 'Nuovo servizio', 'pubblico' => true,
            'categorie' => ['Famiglie e studenti', 'Personale scolastico', 'Tutti'], 'campi' => [
                'scopo' => $editor('A cosa serve', null, true), 'accesso' => $editor('Come si accede al servizio', null, true), 'link' => $testo('Indirizzo del servizio online', null, 'url'), 'link_nome' => $testo('Testo del pulsante', 'Per esempio: Accedi al registro.'),
                'occorrente' => $editor('Cosa serve', 'Credenziali, documenti, moduli.', true), 'scadenze' => $editor('Tempi e scadenze', 'Se non ci sono scadenze, scrivilo.', true), 'casi' => $editor('Casi particolari'),
                'struttura' => $legame('Ufficio responsabile', 'struttura'), 'sede' => $legame('Dove', 'luogo')] + $contatti + ['sospeso' => $testo('Servizio sospeso: motivo', 'Lascia vuoto se il servizio è attivo.')]],
        'percorso' => ['nome' => 'Percorso di studio', 'plurale' => 'Percorsi di studio', 'sezione' => 'servizi', 'percorso' => 'servizi/percorsi-di-studio', 'testo' => 'Cos\'è', 'icona' => 'indirizzi', 'articolo' => 'Nuovo percorso', 'pubblico' => true,
            'categorie' => ['Scuola dell\'infanzia', 'Scuola primaria', 'Scuola secondaria di primo grado', 'Licei', 'Istituti tecnici', 'Istituti professionali', 'Istruzione degli adulti', 'Altri percorsi'], 'campi' => [
                'scopo' => $editor('A cosa serve', 'Sbocchi e proseguimento degli studi.', true), 'accesso' => $editor('Come si accede', 'Iscrizione e requisiti.', true), 'indirizzo_id' => $testo('Quadro orario', null, 'indirizzo'), 'struttura' => $legame('Struttura responsabile', 'struttura'), 'sede' => $legame('Sede', 'luogo')] + $contatti],
        'luogo' => ['nome' => 'Luogo', 'plurale' => 'I luoghi', 'sezione' => 'scuola', 'percorso' => 'la-scuola/luoghi', 'testo' => 'Descrizione', 'icona' => 'istituto', 'articolo' => 'Nuovo luogo', 'pubblico' => true,
            'categorie' => ['Edificio scolastico', 'Laboratorio', 'Palestra', 'Biblioteca', 'Aula magna', 'Auditorium', 'Mensa', 'Teatro', 'Spazio all\'aperto'], 'campi' => [
                'indirizzo' => $testo('Indirizzo'), 'citta' => $testo('CAP, comune e provincia'), 'accesso' => $editor('Modalità di accesso', 'Ingressi, barriere architettoniche, mezzi pubblici.', true), 'orari' => $editor('Orario per il pubblico'),
                'parte_di' => $legame('Fa parte di', 'luogo'), 'struttura' => $legame('Gestito da', 'struttura'), 'posti' => $testo('Posti', null, 'numero')] + $contatti],
        'struttura' => ['nome' => 'Struttura organizzativa', 'plurale' => 'Organizzazione', 'sezione' => 'scuola', 'percorso' => 'la-scuola/organizzazione', 'testo' => 'Cosa fa', 'icona' => 'incarichi', 'articolo' => 'Nuova struttura', 'pubblico' => true,
            'categorie' => ['Istituto', 'Dirigenza scolastica', 'Segreteria', 'Organo collegiale', 'Dipartimento', 'Commissione', 'Associazione scolastica'], 'campi' => [
                'responsabile' => $legame('Responsabile', 'persona'), 'persone' => $legame('Persone', 'persona', true), 'sede' => $legame('Sede', 'luogo'), 'orari' => $editor('Orario di ricevimento')] + $contatti],
        'persona' => ['nome' => 'Persona', 'plurale' => 'Le persone', 'sezione' => 'scuola', 'percorso' => 'la-scuola/persone', 'testo' => 'Biografia', 'icona' => 'persona', 'articolo' => 'Nuova persona', 'pubblico' => true, 'titolo' => 'Nome e cognome',
            'categorie' => ['Dirigenza', 'Docenti', 'Personale ATA', 'Organi collegiali'], 'campi' => ['ruolo' => $testo('Ruolo nella scuola'), 'incarico' => $testo('Tipo e durata dell\'incarico'), 'materie' => $testo('Materie insegnate'), 'orari' => $testo('Orario di ricevimento')] + $contatti],
        'documento' => ['nome' => 'Documento', 'plurale' => 'Le carte della scuola', 'sezione' => 'scuola', 'percorso' => 'la-scuola/documenti', 'testo' => 'Descrizione', 'icona' => 'documenti', 'articolo' => 'Nuovo documento', 'pubblico' => true,
            'categorie' => ['Documento generico', 'Documento programmatico', 'Documento didattico', 'Regolamento', 'Modulistica', 'Bandi e gare', 'Contratto', 'Delibera', 'Verbale', 'Graduatoria', 'Convocazione', 'Elezioni', 'Sicurezza', 'Privacy', 'Albo sindacale'], 'campi' => [
                'protocollo' => $testo('Numero di protocollo'), 'protocollo_data' => $testo('Data del protocollo', null, 'date'), 'struttura' => $legame('Ufficio responsabile', 'struttura'), 'licenza' => $testo('Licenza', 'Per esempio: Pubblico dominio, CC BY 4.0.'), 'link' => $testo('Indirizzo esterno del documento', 'Se il documento sta su un altro sito.', 'url')]],
        'progetto' => ['nome' => 'Progetto', 'plurale' => 'I progetti delle classi', 'sezione' => 'didattica', 'percorso' => 'didattica/progetti', 'testo' => 'Descrizione', 'icona' => 'extra', 'articolo' => 'Nuovo progetto', 'pubblico' => true, 'periodo' => true,
            'categorie' => ['Didattica', 'Lingue e scambi', 'Scienze e tecnologia', 'Arte e spettacolo', 'Sport', 'Inclusione', 'Orientamento', 'PNRR e fondi europei'], 'campi' => [
                'obiettivi' => $editor('Obiettivi', null, true), 'stato' => ['nome' => 'Stato', 'tipo' => 'scelta', 'opzioni' => ['Presentato', 'In corso', 'Realizzato'], 'aiuto' => null, 'serve' => false], 'partecipanti' => $testo('Classi e partecipanti', 'Non scrivere nomi di studenti.'),
                'persone' => $legame('Organizzato da', 'persona', true), 'luogo' => $legame('Luogo', 'luogo'), 'risultati' => $editor('Risultati'), 'video' => $testo('Video', null, 'url')]],
        'scheda' => ['nome' => 'Scheda didattica', 'plurale' => 'Le schede didattiche', 'sezione' => 'didattica', 'percorso' => 'didattica/schede', 'testo' => 'Attività', 'icona' => 'materiali', 'articolo' => 'Nuova scheda', 'pubblico' => true,
            'categorie' => [], 'campi' => ['obiettivi' => $editor('Obiettivi', null, true), 'materia' => $testo('Materia'), 'classi' => $testo('Classi a cui si rivolge'), 'durata' => $testo('Tempo necessario'), 'occorrente' => $editor('Cosa serve'), 'verifica' => $editor('Verifica dell\'apprendimento')]],
    ],

    'visibilita' => ['tutti' => 'Tutti', 'accesso' => 'Solo chi ha accesso al registro', 'personale' => 'Solo il personale', 'docenti' => 'Solo i docenti', 'segreteria' => 'Solo la segreteria', 'studenti' => 'Solo gli studenti', 'famiglie' => 'Solo i genitori'],
    'stati' => ['bozza' => 'Bozza', 'da_approvare' => 'Da approvare', 'pubblicato' => 'Pubblicato'],

    /* Menu iniziale: sezione => voce => [nome, percorso]; senza percorso apre una pagina creata insieme al sito. Le voci si possono nascondere, non eliminare. */
    'menu' => [
        'scuola' => ['presentazione' => ['Presentazione', null], 'luoghi' => ['I luoghi', 'la-scuola/luoghi'], 'dove' => ['Dove si trova', 'la-scuola/dove-si-trova'], 'persone' => ['Le persone', 'la-scuola/persone'], 'numeri' => ['I numeri della scuola', 'la-scuola/numeri'], 'documenti' => ['Le carte della scuola', 'la-scuola/documenti'], 'organizzazione' => ['Organizzazione', 'la-scuola/organizzazione'], 'storia' => ['La storia', null]],
        'servizi' => ['personale' => ['Personale scolastico', 'servizi/personale'], 'famiglie' => ['Famiglie e studenti', 'servizi/famiglie'], 'percorsi' => ['Percorsi di studio', 'servizi/percorsi-di-studio']],
        'novita' => ['notizie' => ['Le notizie', 'novita/notizie'], 'circolari' => ['Le circolari', 'novita/circolari'], 'eventi' => ['Calendario eventi', 'novita/eventi'], 'albo' => ['Albo online', 'albo-online']],
        'didattica' => ['offerta' => ['Offerta formativa', null], 'schede' => ['Le schede didattiche', 'didattica/schede'], 'progetti' => ['I progetti delle classi', 'didattica/progetti'], 'orario' => ['Orario delle lezioni', 'orari'], 'libri' => ['Libri di testo', 'didattica/libri-di-testo']],
    ],

    /* Attributi richiesti dagli strumenti ufficiali che controllano i siti delle scuole. */
    'elementi' => ['scuola' => 'school-submenu', 'servizi' => 'services-submenu', 'novita' => 'news-submenu', 'didattica' => 'teaching-submenu'],

    /* Riquadri della home e delle pagine a riquadri: nome, spiegazione, contiene elementi scelti a mano. */
    'aree' => [
        'copertina' => ['Copertina', 'Nome della scuola su fondo rosso, con immagine e pulsante.', false],
        'notizie' => ['Notizie e circolari', 'Le ultime novità, in automatico.', false],
        'evidenza' => ['Contenuti in evidenza', 'Schede scelte da te, nell\'ordine che preferisci.', true],
        'carosello' => ['Immagini a scorrimento', 'Una o più immagini larghe, con titolo e collegamento.', true],
        'collegamenti' => ['Collegamenti rapidi', 'Pulsanti con titolo verso pagine o altri siti.', true],
        'calendario' => ['Prossimi eventi', 'Gli eventi in programma, in automatico.', false],
        'servizi' => ['Servizi', 'I servizi in evidenza su fondo viola.', false],
        'didattica' => ['Didattica', 'I percorsi di studio su fondo blu.', false],
        'risorse' => ['Risorse didattiche', 'Progetti, schede e orario delle lezioni.', false],
        'argomenti' => ['Argomenti', 'Gli argomenti usati nei contenuti.', false],
        'numeri' => ['I numeri della scuola', 'Studenti, classi e docenti presi dal registro.', false],
        'trasparenza' => ['Albo e trasparenza', 'Collegamenti ad Albo online e Amministrazione trasparente.', false],
        'testo' => ['Testo libero', 'Un titolo e un testo.', false],
        'galleria' => ['Galleria di immagini', 'Foto con didascalia, che si ingrandiscono.', true],
        'domande' => ['Domande frequenti', 'Domande che si aprono con la risposta.', true],
    ],

    'colori_avviso' => ['info' => 'Informazione (blu)', 'successo' => 'Buona notizia (verde)', 'attenzione' => 'Attenzione (giallo)', 'urgente' => 'Urgente (rosso)'],

    'sociali' => ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'youtube' => 'YouTube', 'telegram' => 'Telegram', 'linkedin' => 'LinkedIn', 'twitter' => 'X'],

    'esterni' => [
        'Ministero dell\'Istruzione e del Merito' => 'https://www.mim.gov.it/', 'Scuola in Chiaro' => 'https://unica.istruzione.gov.it/cercalatuascuola',
        'Iscrizioni online' => 'https://unica.istruzione.gov.it/it/orientamento/iscrizioni', 'Invalsi' => 'https://www.invalsi.it/',
    ],

    /* Tipologie dell'Albo online. */
    'albo' => ['Avvisi', 'Organi collegiali', 'Graduatorie', 'Nomine personale', 'Contabilità', 'Bandi di gara', 'Convenzioni', 'Incarichi e consulenze', 'Libri di testo', 'Sicurezza', 'Contratti', 'Regolamenti', 'Esami', 'Scrutini', 'Elezioni', 'Albo sindacale', 'Albo di altre amministrazioni', 'Altro'],

    /* Allegato al D.Lgs. 33/2013: sezioni di primo e secondo livello. Il secondo elemento indica quelle che riguardano le scuole. */
    'trasparenza' => [
        'Disposizioni generali' => [['Piano triennale per la prevenzione della corruzione e della trasparenza', 'Atti generali', 'Oneri informativi per cittadini e imprese'], true],
        'Organizzazione' => [['Titolari di incarichi politici, di amministrazione, di direzione o di governo', 'Sanzioni per mancata comunicazione dei dati', 'Articolazione degli uffici', 'Telefono e posta elettronica'], true],
        'Consulenti e collaboratori' => [['Titolari di incarichi di collaborazione o consulenza'], true],
        'Personale' => [['Titolari di incarichi dirigenziali amministrativi di vertice', 'Titolari di incarichi dirigenziali (dirigenti non generali)', 'Dirigenti cessati', 'Posizioni organizzative', 'Dotazione organica', 'Personale non a tempo indeterminato', 'Tassi di assenza', 'Incarichi conferiti e autorizzati ai dipendenti', 'Contrattazione collettiva', 'Contrattazione integrativa', 'OIV'], true],
        'Bandi di concorso' => [[], true],
        'Performance' => [['Sistema di misurazione e valutazione della performance', 'Piano della performance', 'Relazione sulla performance', 'Ammontare complessivo dei premi', 'Dati relativi ai premi'], false],
        'Enti controllati' => [['Enti pubblici vigilati', 'Società partecipate', 'Enti di diritto privato controllati', 'Rappresentazione grafica'], false],
        'Attività e procedimenti' => [['Tipologie di procedimento', 'Dichiarazioni sostitutive e acquisizione d\'ufficio dei dati'], true],
        'Provvedimenti' => [['Provvedimenti organi indirizzo politico', 'Provvedimenti dirigenti'], true],
        'Bandi di gara e contratti' => [['Informazioni sulle singole procedure in formato tabellare', 'Atti delle amministrazioni aggiudicatrici e degli enti aggiudicatori distintamente per ogni procedura'], true],
        'Sovvenzioni, contributi, sussidi, vantaggi economici' => [['Criteri e modalità', 'Atti di concessione'], true],
        'Bilanci' => [['Bilancio preventivo e consuntivo', 'Piano degli indicatori e dei risultati attesi di bilancio'], true],
        'Beni immobili e gestione patrimonio' => [['Patrimonio immobiliare', 'Canoni di locazione o affitto'], true],
        'Controlli e rilievi sull\'amministrazione' => [['Organismi indipendenti di valutazione o altri organismi con funzioni analoghe', 'Organi di revisione amministrativa e contabile', 'Corte dei conti'], true],
        'Servizi erogati' => [['Carta dei servizi e standard di qualità', 'Class action', 'Costi contabilizzati', 'Servizi in rete'], true],
        'Pagamenti dell\'amministrazione' => [['Dati sui pagamenti', 'Indicatore di tempestività dei pagamenti', 'IBAN e pagamenti informatici'], true],
        'Opere pubbliche' => [['Nuclei di valutazione e verifica degli investimenti pubblici', 'Atti di programmazione delle opere pubbliche', 'Tempi, costi e indicatori di realizzazione delle opere pubbliche'], false],
        'Pianificazione e governo del territorio' => [[], false],
        'Informazioni ambientali' => [[], false],
        'Strutture sanitarie private accreditate' => [[], false],
        'Interventi straordinari e di emergenza' => [[], false],
        'Altri contenuti' => [['Prevenzione della corruzione', 'Accesso civico', 'Accessibilità e catalogo di dati, metadati e banche dati', 'Dati ulteriori'], true],
    ],
];
