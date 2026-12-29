<?php

namespace App\Support\Menu;

use App\Models\User;

/** Mensa: chi gestisce ha tutte le pagine, i docenti le presenze, le famiglie una sola voce. */
class Mensa implements VociModulo
{
    public static function voci(User $u): array
    {
        if (! $u->usaMensa() || ($u->ata() && ! $u->gestisceMensa())) {
            return [];
        }
        if (! $u->gestisceMensa() && ! $u->insegnante()) {
            return ['Mensa' => ['icona' => 'mensa', 'descrizione' => $u->famiglia() ? 'Menu, pasti, disdette e diete' : 'Menu della mensa', 'url' => route($u->famiglia() ? 'mensa.index' : 'mensa.menu')]];
        }
        $gestione = $u->gestisceMensa() ? [
            'Iscritti alla mensa' => route('mensa.iscritti'), 'Diete speciali' => route('mensa.diete.index'), 'Foglio per la cucina' => route('mensa.cucina'),
            'Pasti del mese' => route('mensa.conteggi'), 'Turni e impostazioni della mensa' => route('mensa.impostazioni'),
        ] : [];

        return ['Mensa' => ['icona' => 'mensa', 'descrizione' => 'Presenze a pasto, diete e cucina', 'voci' => ['Presenze a mensa' => route('mensa.index'), 'Menu della mensa' => route('mensa.menu'), ...$gestione]]];
    }
}
