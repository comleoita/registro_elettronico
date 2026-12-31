<?php

namespace App\Support\Menu;

use App\Models\Scioperi\Sciopero;
use App\Models\User;

/** Chi gestisce ha sempre la voce; il resto del personale solo quando c'è una comunicazione a cui può rispondere. */
class Scioperi implements VociModulo
{
    public static function voci(User $u): array
    {
        if (! modulo('scioperi') || $u->famiglia()) {
            return [];
        }
        if (! $u->gestisceScioperi() && ! Sciopero::where('stato', 'attivo')->whereNotNull('invitati_il')->where('data', '>=', today()->format('Y-m-d'))->get()->contains->riguarda($u)) {
            return [];
        }

        return ['Scioperi' => ['icona' => 'consultazioni', 'descrizione' => $u->gestisceScioperi() ? 'Scadenze, classi, presenze e dati' : 'Comunica se vuoi la tua scelta', 'url' => route('scioperi.index')]];
    }
}
