<?php

namespace Tests;

use App\Models\Aula;
use App\Models\Aule\Edificio;
use App\Models\Aule\Regola;

/** Toglie il disegno e le regole dei dati dimostrativi: la scuola del test li crea da sé. */
trait SenzaDisegno
{
    protected function togliDisegno(): void
    {
        Edificio::all()->each->delete();
        Aula::whereIn('nome', ['Aula magna', 'Biblioteca'])->delete();
        Aula::query()->update(['pubblica' => false]);
        Regola::whereNotIn('tipo', array_keys(Regola::BASE))->delete();
    }
}
