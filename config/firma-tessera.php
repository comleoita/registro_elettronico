<?php

use App\Http\Middleware\NomeServizioFirma;

return [

    // Nome mostrato nel programma di firma: NomeServizioFirma lo sostituisce con quello della scuola.
    'nome' => 'Registro elettronico',

    // Tipo di chiave dei tuoi modelli: int, uuid oppure ulid. Da decidere prima della migrazione.
    'chiavi' => 'int',

    'tabelle' => [
        'documenti' => 'firma_tessera_documenti',
        'firme' => 'firma_tessera_firme',
    ],

    // I documenti stanno nell'archivio cifrato del protocollo; qui resta solo l'elenco dei certificatori.
    'archivio' => [
        // Il disco non deve essere pubblico.
        'disco' => env('FIRMA_TESSERA_DISCO', 'local'),
        'cartella' => 'firma-tessera',
        // Cifra i file con APP_KEY: se la chiave si perde, i documenti non si leggono più.
        'cifra' => true,
    ],

    'rotte' => [
        // Con false le pagine e il dialogo con il programma vanno scritti nell'applicazione.
        'attive' => true,
        'prefisso' => 'firme',
        'middleware' => ['web', 'auth', 'utente', 'modulo:firma', 'can:personale'],
        // Il programma sul computer non ha una sessione: si presenta con un codice breve.
        'middleware_programma' => ['modulo:firma', 'throttle:600,1', NomeServizioFirma::class],
    ],

    // Vista che contiene le pagine del pacchetto: deve avere @yield('titolo') e @yield('contenuto').
    // Qui le pagine sono in resources/views/vendor/firma-tessera e non la usano.
    'layout' => 'firma-tessera::layout',

    'programma' => [
        // Schema dell'indirizzo che apre il programma: deve essere quello scelto alla compilazione.
        'schema' => 'firma-tessera',
        // File da far scaricare; vuoto = quello compreso nel pacchetto.
        'file' => null,
        // Durata del codice passato al programma.
        'minuti' => 20,
    ],

    'scritta' => [
        // Riga visibile in fondo all'ultima pagina dei PDF, con il nome preso dal certificato. null = nessuna scritta.
        'testo' => 'Documento informatico firmato digitalmente da :nome ai sensi del D.Lgs 82/2005 s.m.i. e norme collegate',
        // Distanza dal fondo della pagina, in punti (72 = 2,54 cm).
        'margine' => 13,
    ],

    'certificatori' => [
        // Elenco di fiducia pubblicato da AgID.
        'indirizzo' => 'https://eidas.agid.gov.it/TL/TSL-IT.xml',
        // Con true una firma si accetta solo se il servizio di revoca risponde.
        'revoca_obbligatoria' => false,
        // Certificato dell'autorità di prova, in PEM. Vale solo negli ambienti "local" e "testing".
        'prova' => env('FIRMA_TESSERA_CA_DI_PROVA'),
    ],

    'dimensione_massima' => 51200, // KB, per i file firmati caricati a mano

];
