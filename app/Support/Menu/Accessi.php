<?php

namespace App\Support\Menu;

use App\Models\User;

/** Configurazione di avvisi e accessi; avvisi e profilo si aprono dalla testata. */
class Accessi implements VociModulo
{
    public static function voci(User $u): array
    {
        return $u->dirigenza() ? ['Impostazioni' => ['Posta elettronica' => route('impostazioni.posta'), 'Circolari' => route('impostazioni.circolari'), 'Avvisi, Telegram e SMS' => route('impostazioni.notifiche'), 'Accessi e sicurezza' => route('impostazioni.accessi')] + ($u->dirigente() ? ['Dominio della scuola' => route('impostazioni.dominio'), 'Google Workspace' => route('impostazioni.google'), 'Servizi collegati' => route('impostazioni.servizi.index')] : [])] : [];
    }
}
