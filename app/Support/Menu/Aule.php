<?php

namespace App\Support\Menu;

use App\Models\User;

class Aule implements VociModulo
{
    public static function voci(User $u): array
    {
        if (! modulo('aule') || ! $u->gestione()) {
            return [];
        }

        return ['Aule e spazi' => ['icona' => 'aule', 'descrizione' => 'Disegno della scuola e disposizione delle classi', 'voci' => [
            'Panoramica delle aule' => route('aule.index'), 'Disegno della scuola' => route('aule.disegno'), 'Aule e capienza' => route('aule.capienza'),
        ]]];
    }
}
