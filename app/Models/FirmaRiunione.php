<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Firma di un partecipante su un singolo documento della riunione. */
class FirmaRiunione extends Model
{
    protected $table = 'riunione_firme';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['firmata_il' => 'datetime'];
    }
}
