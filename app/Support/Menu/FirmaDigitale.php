<?php

namespace App\Support\Menu;

use App\Models\User;
use FirmaTessera\Modelli\Firma;

class FirmaDigitale implements VociModulo
{
    public static function voci(User $u): array
    {
        if (! modulo('firma') || ! $u->personale() || (! $u->dirigenza() && ! Firma::di($u)->exists())) {
            return [];
        }

        return ['Firma digitale' => ['icona' => 'firma', 'descrizione' => 'Documenti da firmare con la tessera o con un altro programma di firma', 'url' => route('firma-tessera.elenco')]];
    }
}
