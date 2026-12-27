<?php

namespace App\Support\Menu;

use App\Models\Fsl\Percorso;
use App\Models\User;
use App\Services\ScuolaLavoro as Servizio;

/** Formazione scuola-lavoro (ex PCTO), sotto "Attività". */
class ScuolaLavoro implements VociModulo
{
    public static function voci(User $u): array
    {
        if (! modulo('fsl')) {
            return [];
        }
        $nome = 'Scuola-lavoro (ex PCTO)';
        if ($u->famiglia()) {
            $servizio = app(Servizio::class);

            return $u->alunniSeguiti()->contains(fn ($a) => $a->classe && $servizio->nelTriennio($a->classe)) ? ['Attività' => [$nome => route('scuola-lavoro.index')]] : [];
        }
        $classi = $u->gestisceFsl() || $u->classiFsl()->isNotEmpty();
        $tutor = ! $classi && $u->insegnante() && Percorso::where('tutor_id', $u->docente->id)->exists();

        return array_filter(['Attività' => array_filter([
            $nome => $classi ? route('scuola-lavoro.index') : null,
            'Percorsi in azienda' => $classi || $tutor || $u->segreteria() ? route('scuola-lavoro.percorsi.index') : null,
            'Strutture e convenzioni' => $classi || $u->gestisceConvenzioni() ? route('scuola-lavoro.strutture.index') : null,
        ])]);
    }
}
