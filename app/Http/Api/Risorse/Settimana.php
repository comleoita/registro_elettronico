<?php

namespace App\Http\Api\Risorse;

use App\Models\OrarioLezione;
use Illuminate\Support\Collection;

class Settimana extends Risorsa
{
    public static function lezione(OrarioLezione $l): array
    {
        $c = $l->cattedra;

        return ['giorno' => (int) $l->giorno, 'ora' => (int) $l->ora, 'classe' => $c->classe_gruppo, 'materia' => self::materia($c->materia), 'docente' => $c->docente->nominativo, 'supplente' => $c->sostituzioni->first()?->supplente->nominativo, 'aula' => $l->locale ?: null];
    }

    /** Le ore arrivano come "giorno-ora". */
    public static function disposizioni(?Collection $ore): array
    {
        return self::tutte($ore?->keys()->sort() ?? [], function ($x) {
            [$giorno, $ora] = explode('-', $x);

            return ['giorno' => (int) $giorno, 'ora' => (int) $ora];
        });
    }
}
