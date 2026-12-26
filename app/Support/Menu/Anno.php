<?php

namespace App\Support\Menu;

use App\Models\RegistroArchiviato;
use App\Models\User;

class Anno implements VociModulo
{
    public static function voci(User $u): array
    {
        return match (true) {
            $u->gestione() => ['Impostazioni' => ['Nuovo anno scolastico' => route('passaggio.index'), 'Archivio dei registri' => route('archivio.index')]],
            $u->insegnante() && RegistroArchiviato::visibiliA($u)->exists() => ['Documenti' => ['Archivio dei registri' => route('archivio.index')]],
            default => [],
        };
    }
}
