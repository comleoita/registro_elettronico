<?php

namespace App\Models;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;

/** Messaggio pronto da inviare con la convocazione; i dati della riunione si inseriscono da soli. */
class MessaggioRiunione extends Model
{
    use Tracciabile;

    public const SEGNAPOSTO = ['titolo', 'classe', 'materia', 'luogo', 'aula', 'data', 'orario'];

    protected $table = 'riunioni_messaggi';

    protected $guarded = ['id'];
}
