<?php

namespace App\Http\Api\Risorse;

use App\Models\EventoAgenda;
use App\Models\User;

class Impegno extends Risorsa
{
    public static function evento(EventoAgenda $e, User $u): array
    {
        return ['id' => $e->id, 'data' => self::giorno($e->data), 'ora' => $e->ora === null ? null : (int) $e->ora, 'tipo' => $e->tipo, 'titolo' => $e->titolo, 'descrizione' => $e->descrizione === null ? null : (string) $e->descrizione, 'classe' => self::classe($e->classe), 'gruppo' => $e->gruppo?->nome,
            'materia' => $e->materia?->nome, 'autore' => $e->autore->nominativo, 'elemento_id' => $e->elemento?->vede($u) ? $e->elemento_id : null, 'modificabile' => ! $e->elemento_id && ($e->autore_id === $u->id || $u->dirigenza())];
    }
}
