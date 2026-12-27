<?php

namespace App\Support\Menu;

use App\Models\User;

class Certificati implements VociModulo
{
    public static function voci(User $u): array
    {
        return $u->gestione() ? ['Certificati' => ['icona' => 'competenze', 'descrizione' => 'Certificati per studenti e personale, con il loro registro', 'url' => route('certificati.index')]] : [];
    }
}
