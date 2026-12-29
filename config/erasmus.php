<?php

/*
 * Regole e importi di Erasmus+ per l'istruzione scolastica, call 2026.
 * Gli importi cambiano ogni anno: la scuola li aggiorna dalla pagina "Importi europei", senza toccare questo file.
 * Fonti: Guida al programma 2026 (azione chiave 1, scuola) e Disposizioni nazionali 2026 di INDIRE.
 */
return [
    'anno' => 2026,

    /** Paesi partecipanti: codice => nome, gruppo di spesa. */
    'paesi' => [
        'AT' => ['Austria', 1], 'BE' => ['Belgio', 1], 'DK' => ['Danimarca', 1], 'FI' => ['Finlandia', 1], 'FR' => ['Francia', 1], 'DE' => ['Germania', 1], 'IE' => ['Irlanda', 1], 'IS' => ['Islanda', 1], 'IT' => ['Italia', 1],
        'LI' => ['Liechtenstein', 1], 'LU' => ['Lussemburgo', 1], 'NO' => ['Norvegia', 1], 'NL' => ['Paesi Bassi', 1], 'SE' => ['Svezia', 1],
        'CZ' => ['Cechia', 2], 'CY' => ['Cipro', 2], 'EE' => ['Estonia', 2], 'GR' => ['Grecia', 2], 'LV' => ['Lettonia', 2], 'MT' => ['Malta', 2], 'PT' => ['Portogallo', 2], 'SK' => ['Slovacchia', 2], 'SI' => ['Slovenia', 2], 'ES' => ['Spagna', 2],
        'BG' => ['Bulgaria', 3], 'HR' => ['Croazia', 3], 'LT' => ['Lituania', 3], 'MK' => ['Macedonia del Nord', 3], 'PL' => ['Polonia', 3], 'RO' => ['Romania', 3], 'RS' => ['Serbia', 3], 'TR' => ['Turchia', 3], 'HU' => ['Ungheria', 3],
        'XX' => ['Altro Paese', null],
    ],

    /** Fasce di distanza in linea d'aria, sola andata: codice => nome, contributo con viaggio verde, contributo normale. */
    'viaggio' => [
        'a' => ['10 - 99 km', 56, 28], 'b' => ['100 - 499 km', 285, 211], 'c' => ['500 - 1999 km', 417, 309], 'd' => ['2000 - 2999 km', 535, 395],
        'e' => ['3000 - 3999 km', 785, 580], 'f' => ['4000 - 7999 km', 1180, 1180], 'g' => ['8000 km o più', 1735, 1735],
    ],

    /** Soggiorno al giorno, per gruppo di Paesi: fino al 14° giorno e dal 15°. */
    'soggiorno' => [
        'alunni' => [1 => [63, 44], 2 => [55, 38], 3 => [47, 33]],
        'personale' => [1 => [141, 99], 2 => [125, 88], 3 => [110, 77]],
    ],

    'importi' => ['visita' => 680, 'corso' => 80, 'lingua' => 150, 'inclusione' => 125, 'organizzativo_base' => 100, 'organizzativo_medio' => 350, 'organizzativo_ridotto' => 200, 'organizzativo_lungo' => 500],
];
