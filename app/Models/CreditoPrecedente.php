<?php

namespace App\Models;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;

/** Credito scolastico di un anno passato che non risulta dagli scrutini: altra scuola, altro registro, anno all'estero. */
class CreditoPrecedente extends Model
{
    use Tracciabile;

    protected $table = 'crediti_precedenti';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['anno_corso' => 'integer', 'credito' => 'integer'];
    }
}
