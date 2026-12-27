<?php

namespace App\Support\Menu;

use App\Models\User;

class ClasseVirtuale implements VociModulo
{
    public static function voci(User $u): array
    {
        return $u->segreteria() || ! modulo('corsi') ? [] : ['Classe virtuale' => ['icona' => 'aula-virtuale', 'descrizione' => $u->famiglia() ? 'Lezioni, compiti e quiz' : 'Materiali, compiti e quiz delle classi', 'url' => route('corsi.index')]];
    }
}
