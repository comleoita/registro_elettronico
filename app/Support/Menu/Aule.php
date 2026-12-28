<?php

namespace App\Support\Menu;

use App\Models\User;

class Aule implements VociModulo
{
    public static function voci(User $u): array
    {
        if (! modulo('aule')) {
            return [];
        }
        if (! $u->gestione()) {
            return ['Dove si trova' => ['icona' => 'aule', 'descrizione' => 'Cerca un\'aula e guarda come arrivarci', 'url' => route('aule.dove')]];
        }

        return ['Aule e spazi' => ['icona' => 'aule', 'descrizione' => 'Disegno della scuola e disposizione delle classi', 'voci' => [
            'Panoramica delle aule' => route('aule.index'), 'Dove si trova' => route('aule.dove'), 'Disegno della scuola' => route('aule.disegno'), 'Aule e capienza' => route('aule.capienza'), 'Disposizione delle classi' => route('aule.disposizione'), ...(modulo('orario') ? ['Aule per materia (DADA)' => route('aule.dada')] : []), 'Planimetrie da stampare' => route('aule.stampe'), 'Che cosa vedono gli esterni' => route('aule.esterni'),
        ]]];
    }
}
