<?php

namespace FirmaTessera\Tests;

use FirmaTessera\Contratti\Firmatario;
use FirmaTessera\Tratti\PuoFirmare;
use Illuminate\Foundation\Auth\User;

class Utente extends User implements Firmatario
{
    use PuoFirmare;

    protected $table = 'utenti';

    protected $guarded = [];

    public $timestamps = false;

    public function puoFirmare(): bool
    {
        return ! $this->sospeso;
    }
}
