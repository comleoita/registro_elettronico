<?php

namespace FirmaTessera\Tratti;

use FirmaTessera\Contratti\Firmatario;
use FirmaTessera\Modelli\Documento;
use FirmaTessera\Servizi\FirmeDigitali;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Per i modelli dell'applicazione che hanno documenti da firmare. */
trait SiFirma
{
    public function documentiFirma(): MorphMany
    {
        return $this->morphMany(Documento::class, 'modello');
    }

    /**
     * @param  Firmatario|iterable<Firmatario>  $persone
     * @param  mixed  ...$altro  gli altri argomenti di FirmeDigitali::chiedi, per nome
     */
    public function chiediFirma(string $contenuto, string $nome, Firmatario|iterable $persone, mixed ...$altro): Documento
    {
        return app(FirmeDigitali::class)->chiedi($contenuto, $nome, $persone, ...$altro, modello: $this);
    }
}
