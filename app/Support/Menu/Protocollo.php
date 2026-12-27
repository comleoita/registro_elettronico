<?php

namespace App\Support\Menu;

use App\Models\Protocollo\Assegnazione;
use App\Models\User;

class Protocollo implements VociModulo
{
    public static function voci(User $u): array
    {
        if (! modulo('protocollo') || ! $u->personale() || (! $u->gestisceProtocollo() && ! Assegnazione::aperte()->where('user_id', $u->id)->exists())) {
            return [];
        }

        return ['Protocollo' => ['icona' => 'protocollo', 'descrizione' => 'Registro di protocollo, fascicoli e archivio dei documenti', 'url' => route('protocollo.index')]];
    }
}
