<?php

namespace App\Support\Menu;

use App\Models\User;

/** API per l'app: accensione, app riconosciute e dispositivi collegati. */
class Api implements VociModulo
{
    public static function voci(User $u): array
    {
        return $u->dirigenza() ? ['Impostazioni' => ['API' => route('impostazioni.api.index')]] : [];
    }
}
