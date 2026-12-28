<?php

namespace FirmaTessera\Eventi;

use FirmaTessera\Modelli\Firma;
use Illuminate\Foundation\Events\Dispatchable;

/** Una persona ha un nuovo documento da firmare. */
class FirmaRichiesta
{
    use Dispatchable;

    public function __construct(public readonly Firma $firma) {}
}
