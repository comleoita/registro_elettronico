<?php

namespace FirmaTessera\Eventi;

use FirmaTessera\Modelli\Firma;
use Illuminate\Foundation\Events\Dispatchable;

/** Una firma è stata controllata e conservata. */
class DocumentoFirmato
{
    use Dispatchable;

    public function __construct(public readonly Firma $firma) {}
}
