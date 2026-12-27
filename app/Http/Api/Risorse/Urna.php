<?php

namespace App\Http\Api\Risorse;

use App\Models\Elezioni\Elettore;
use App\Models\Elezioni\Elezione;
use App\Models\Elezioni\Nomina;

/** Stato delle elezioni: mai schede, preferenze o numero dei votanti a voto aperto. */
class Urna extends Risorsa
{
    public static function daVotare(Elettore $x): array
    {
        $e = $x->collegio->elezione;

        return ['elezione_id' => $e->id, 'titolo' => $e->titolo, 'collegio' => $x->collegio->nome, 'fino_al' => self::momento($e->chiude), 'online' => $e->online(), 'pagina' => route('elezioni.index')];
    }

    public static function nomina(Nomina $n): array
    {
        return ['id' => $n->id, 'carica' => $n->carica, 'dal' => self::giorno($n->dal), 'stato' => Nomina::STATI[$n->stato], 'decreto' => self::url('file.nomina', $n)];
    }

    public static function elezione(Elezione $e): array
    {
        return ['id' => $e->id, 'titolo' => $e->titolo, 'anno' => $e->annoScolastico->nome, 'periodo' => $e->periodo, 'apre' => self::momento($e->apre), 'chiude' => self::momento($e->chiude), 'stato' => $e->fase_nome, 'pagina' => route('elezioni.show', $e)];
    }
}
