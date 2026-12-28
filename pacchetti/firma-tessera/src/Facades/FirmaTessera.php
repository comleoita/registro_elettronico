<?php

namespace FirmaTessera\Facades;

use FirmaTessera\Servizi\FirmeDigitali;
use Illuminate\Support\Facades\Facade;

/** @mixin FirmeDigitali */
class FirmaTessera extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return FirmeDigitali::class;
    }
}
