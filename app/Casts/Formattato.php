<?php

namespace App\Casts;

use App\Support\TestoFormattato;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/** Testo con formattazione: viene ripulito prima del salvataggio, da qualunque parte arrivi. */
class Formattato implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return TestoFormattato::pulisci($value);
    }
}
