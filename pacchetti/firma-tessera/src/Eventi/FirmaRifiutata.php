<?php

namespace FirmaTessera\Eventi;

use FirmaTessera\Modelli\Firma;
use Illuminate\Foundation\Events\Dispatchable;

/** Chi doveva firmare ha rifiutato; il motivo è nella nota della firma. */
class FirmaRifiutata
{
    use Dispatchable;

    public function __construct(public readonly Firma $firma) {}
}
