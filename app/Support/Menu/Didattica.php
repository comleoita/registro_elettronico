<?php

namespace App\Support\Menu;

use App\Models\User;

class Didattica implements VociModulo
{
    public static function voci(User $u): array
    {
        return modulo('registro') && ($u->dirigenza() || $u->cattedreSostegno()->isNotEmpty()) ? ['Registro' => ['Registro di sostegno' => route('sostegno.index')]] : [];
    }
}
