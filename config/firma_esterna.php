<?php

// Firme fatte da chi non ha un account, per esempio il legale rappresentante di un'azienda.
return [
    // Autorità del Ministero dell'Interno che rilasciano le carte d'identità elettroniche.
    'cie' => resource_path('certificati/cie.pem'),

    // Il servizio risponde solo in https, anche se nelle carte l'indirizzo è http.
    'cie_revoca' => 'https://ocsp.cie.interno.gov.it',

    'massimo' => 10 * 1024 * 1024,
];
