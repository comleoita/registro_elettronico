<?php

namespace App\Support\Menu;

use App\Models\User;
use App\Services\RitiroAlunni as Servizio;

class RitiroAlunni implements VociModulo
{
    public static function voci(User $u): array
    {
        if (! app(Servizio::class)->vede($u)) {
            return [];
        }

        return $u->gestione() ? ['Anagrafiche' => ['Ritiro degli alunni' => route('ritiro.index')]]
            : ['Ritiro degli alunni' => ['icona' => 'uscita', 'descrizione' => $u->famiglia() ? 'Chi può venire a prendere tuo figlio' : 'Chi può ritirare gli alunni all\'uscita', 'url' => route('ritiro.index')]];
    }
}
