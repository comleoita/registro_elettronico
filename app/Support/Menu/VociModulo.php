<?php

namespace App\Support\Menu;

use App\Models\User;

/** Voci di menu aggiunte da un modulo: le classi di questa cartella si caricano da sole. */
interface VociModulo
{
    /**
     * Nome della voce principale => sottovoci (nome => url, i null si ignorano).
     * Per una voce nuova si indicano anche icona e descrizione: ['icona' => ..., 'descrizione' => ..., 'url' => ... oppure 'voci' => [...]].
     *
     * @return array<string, array>
     */
    public static function voci(User $u): array;
}
