<?php

namespace FirmaTessera\Tratti;

use FirmaTessera\Modelli\Firma;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Versione pronta di Firmatario: legge le colonne "codice_fiscale" e "name". */
trait PuoFirmare
{
    public function firmeDigitali(): MorphMany
    {
        return $this->morphMany(Firma::class, 'firmatario');
    }

    public function codiceFiscaleFirma(): ?string
    {
        return $this->codice_fiscale;
    }

    public function nomeFirma(): string
    {
        return (string) $this->name;
    }

    public function puoFirmare(): bool
    {
        return true;
    }
}
