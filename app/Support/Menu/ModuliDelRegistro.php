<?php

namespace App\Support\Menu;

use App\Models\User;

/** Scelta delle parti del registro da usare. */
class ModuliDelRegistro implements VociModulo
{
    public static function voci(User $u): array
    {
        return $u->dirigenza() ? ['Impostazioni' => ['Moduli del registro' => route('impostazioni.moduli')]] : [];
    }
}
