<?php

namespace App\Support\Menu;

use App\Models\Protocollo\Firma;
use App\Models\User;

class FirmaDigitale implements VociModulo
{
    public static function voci(User $u): array
    {
        if (! modulo('protocollo') || ! $u->personale() || (! $u->dirigenza() && ! Firma::where('user_id', $u->id)->exists())) {
            return [];
        }

        return ['Firma digitale' => ['icona' => 'firma', 'descrizione' => 'Documenti da firmare con la tessera o con un altro programma di firma', 'url' => route('firme.index')]];
    }
}
