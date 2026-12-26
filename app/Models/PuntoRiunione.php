<?php

namespace App\Models;

use App\Casts\Formattato;
use Illuminate\Database\Eloquent\Model;

/** Punto dell'ordine del giorno, con la discussione da riportare nel verbale. */
class PuntoRiunione extends Model
{
    protected $table = 'riunione_punti';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['testo' => Formattato::class];
    }
}
