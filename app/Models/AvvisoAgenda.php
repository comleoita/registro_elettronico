<?php

namespace App\Models;

use App\Casts\Giorno;
use Illuminate\Database\Eloquent\Model;

/** Avviso su un evento dell'agenda: parte dopo il ritardo scelto dalla scuola, se nel frattempo l'evento non è cancellato. */
class AvvisoAgenda extends Model
{
    protected $table = 'avvisi_agenda';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['data' => Giorno::class, 'inviato' => 'boolean', 'invia_dal' => 'datetime'];
    }
}
