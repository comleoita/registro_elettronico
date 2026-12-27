<?php

namespace App\Support\Menu;

use App\Models\Elezioni\Elezione;
use App\Models\User;

class Elezioni implements VociModulo
{
    public static function voci(User $u): array
    {
        // Chi non gestisce la trova solo quando c'è un'elezione che lo riguarda.
        $vede = modulo('elezioni') && ($u->dirigenza() || once(fn () => Elezione::visibiliA($u)->exists()));

        return $vede ? ['Elezioni' => ['icona' => 'elezioni', 'descrizione' => 'Voto per gli organi collegiali, candidature ed eletti', 'url' => route('elezioni.index')]] : [];
    }
}
