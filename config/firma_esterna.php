<?php

// Firme fatte da chi non ha un account, per esempio il legale rappresentante di un'azienda.
return [
    // Autorità del Ministero dell'Interno che rilasciano le carte d'identità elettroniche.
    'cie' => resource_path('certificati/cie.pem'),

    // Il servizio risponde solo in https, anche se nelle carte l'indirizzo è http.
    'cie_revoca' => 'https://ocsp.cie.interno.gov.it',

    // Il certificato https del servizio è scaduto il 16 dicembre 2026. Si può accettare perché ogni risposta è firmata
    // dall'autorità della carta e il registro controlla firma, data e numero di serie. Da rimettere a true quando lo rinnovano.
    'cie_revoca_tls' => false,

    'massimo' => 10 * 1024 * 1024,
];
