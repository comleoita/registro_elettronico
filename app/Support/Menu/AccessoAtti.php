<?php

namespace App\Support\Menu;

use App\Models\User;

class AccessoAtti implements VociModulo
{
    public static function voci(User $u): array
    {
        return $u->gestisceAccessoAtti() ? ['Accesso agli atti' => ['icona' => 'accesso-atti', 'descrizione' => 'Richieste di accesso ai documenti, con le scadenze', 'url' => route('accesso-atti.index')]] : [];
    }
}
