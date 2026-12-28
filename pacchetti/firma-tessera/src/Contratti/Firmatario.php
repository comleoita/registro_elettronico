<?php

namespace FirmaTessera\Contratti;

/** Chi può firmare, di solito il modello User. Il tratto PuoFirmare contiene già una versione pronta. */
interface Firmatario
{
    /** Codice fiscale dell'account: deve essere verificato dall'applicazione, perché collega la persona al certificato. */
    public function codiceFiscaleFirma(): ?string;

    /** Nome mostrato nelle pagine e nel programma. Sul documento va invece quello del certificato. */
    public function nomeFirma(): string;

    /** False per gli account sospesi: ferma anche i collegamenti già aperti con il programma. */
    public function puoFirmare(): bool;
}
