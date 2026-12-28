<?php

namespace App\Support\Menu;

use App\Models\User;
use App\Support\TipoScuola;

/** Moduli per le famiglie: richieste, autorizzazioni e consultazioni. */
class Famiglie implements VociModulo
{
    public static function voci(User $u): array
    {
        return ['Moduli' => ['icona' => 'moduli', 'descrizione' => 'Richieste, autorizzazioni, assemblee e consultazioni', 'voci' => array_filter([
            'Richieste' => route('moduli.richieste.index'),
            'Gite e autorizzazioni' => route('moduli.autorizzazioni.index'),
            'Assemblee' => isset(TipoScuola::ordini()['secondo_grado']) ? route('moduli.assemblee.index') : null,
            'Consultazioni' => route('moduli.consultazioni.index'),
            'Prove di evacuazione' => $u->gestione() ? route('moduli.evacuazione') : null,
            'Tipi di modulo' => $u->gestione() ? route('moduli.tipi.index') : null,
        ])]];
    }
}
