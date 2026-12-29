<?php

namespace App\Support\Menu;

use App\Models\User;

class Sidi implements VociModulo
{
    public static function voci(User $u): array
    {
        return modulo('sidi') && $u->gestione() ? ['Scambio con il SIDI' => ['icona' => 'accessi', 'descrizione' => 'File da scaricare e caricare sul portale del Ministero', 'url' => route('sidi.index')]] : [];
    }
}
