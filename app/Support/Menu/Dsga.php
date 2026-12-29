<?php

namespace App\Support\Menu;

use App\Models\User;

class Dsga implements VociModulo
{
    public static function voci(User $u): array
    {
        return $u->vedeUfficioDsga() ? ['Ufficio del DSGA' => ['icona' => 'quadro', 'descrizione' => 'Compiti, scadenze e beni', 'url' => route('dsga.index')]] : [];
    }
}
