<?php

namespace App\Support\Menu;

use App\Models\User;

/** Voce per chi cura un minisito senza gestire il sito della scuola, studenti compresi. */
class Minisiti implements VociModulo
{
    public static function voci(User $u): array
    {
        return ! $u->gestisceSito() && $u->minisitiAffidati()->isNotEmpty() ? ['Minisiti' => ['icona' => 'minisiti', 'descrizione' => 'I minisiti che curi', 'url' => route('gestione-minisiti.index')]] : [];
    }
}
