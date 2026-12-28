<?php

namespace App\Support\Menu;

use App\Models\User;

class Documenti implements VociModulo
{
    public static function voci(User $u): array
    {
        if (! $u->personale()) {
            return [];
        }
        $didattica = $u->dirigenza() || $u->insegnante();

        return (! modulo('registro') ? [] : [
            'Documenti' => ['icona' => 'fascicolo', 'descrizione' => 'Programmi, relazioni, osservazioni e certificazioni', 'voci' => [
                $u->insegnante() ? 'I tuoi documenti' : 'Documenti pubblicati' => $u->insegnante() || $u->segreteria() ? route('documenti.index') : null,
                'Quadro delle consegne' => $u->dirigenza() || $u->classiCoordinate()->isNotEmpty() ? route('documenti.quadro') : null,
                'Osservazioni' => $didattica ? route('osservazioni.index') : null,
                'Appunti personali' => $didattica ? route('osservazioni.appunti') : null,
                'Certificazione delle competenze' => route('competenze.classi'),
                'Fascicoli PEI e PDP' => $u->dirigenza() || $u->responsabileBes() ? route('fascicoli.index') : null,
            ]],
        ]) + ($u->gestione() ? ['Personale' => ['Incarichi e rappresentanti' => route('incarichi.index')]] : []);
    }
}
