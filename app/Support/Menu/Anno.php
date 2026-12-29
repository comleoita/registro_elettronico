<?php

namespace App\Support\Menu;

use App\Models\RegistroArchiviato;
use App\Models\User;

class Anno implements VociModulo
{
    public static function voci(User $u): array
    {
        return match (true) {
            $u->gestione() => ['Impostazioni' => ['Scuola e plessi' => route('impostazioni.plessi'), 'Nuovo anno scolastico' => route('passaggio.index'), 'Archivio dei registri' => route('archivio.index')] + ($u->can('dirigenza') ? ['Importa da un altro registro' => route('importa.index')] : [])],
            $u->insegnante() && RegistroArchiviato::visibiliA($u)->exists() => ['Documenti' => ['Archivio dei registri' => route('archivio.index')]],
            default => [],
        };
    }
}
