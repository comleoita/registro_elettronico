<?php

namespace App\Casts;

use App\Support\TestoFormattato;
use Illuminate\Database\Eloquent\Model;

/** Testo del sito: ripulito come gli altri, ma con le immagini e i file del sito. */
class FormattatoSito extends Formattato
{
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return TestoFormattato::pulisci($value, true);
    }
}
