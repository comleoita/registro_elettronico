<?php

namespace FirmaTessera\Eventi;

use FirmaTessera\Modelli\Firma;
use Illuminate\Foundation\Events\Dispatchable;

/** La richiesta di firma è stata ritirata. */
class FirmaTolta
{
    use Dispatchable;

    public function __construct(public readonly Firma $firma) {}
}
