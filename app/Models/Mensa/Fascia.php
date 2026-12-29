<?php

namespace App\Models\Mensa;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;

/** Prezzo per pasto assegnato a mano: serve solo ai conteggi, non è collegato al reddito. */
class Fascia extends Model
{
    use Tracciabile;

    protected $table = 'mensa_fasce';

    protected $guarded = ['id'];
}
