<?php

namespace App\Support\Menu;

use App\Models\User;

class Libri implements VociModulo
{
    public static function voci(User $u): array
    {
        if (! modulo('libri')) {
            return [];
        }
        if ($u->famiglia()) {
            return ['Libri di testo' => ['icona' => 'libri', 'descrizione' => 'Elenco dei libri della classe, con prezzi', 'url' => route('libri.famiglia')]];
        }
        if (! $u->personale()) {
            return [];
        }

        return ['Libri di testo' => ['icona' => 'libri', 'descrizione' => 'Adozioni, spesa e tetti di ogni classe'] + ($u->gestione() ? ['voci' => [
            'Adozioni per classe' => route('libri.index'), 'Catalogo dei libri' => route('libri.catalogo'), 'Tetti di spesa' => route('libri.tetti'), 'Importa dal Ministero' => route('libri.importa'),
        ]] : ['url' => route('libri.index')])];
    }
}
