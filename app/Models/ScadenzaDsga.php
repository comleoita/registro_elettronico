<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;

/** Scadenza dell'ufficio del DSGA: quelle di legge si salvano solo se cambiate o segnate come fatte. */
class ScadenzaDsga extends Model
{
    use Tracciabile;

    protected $table = 'dsga_scadenze';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['scadenza' => Giorno::class, 'fatto_il' => 'datetime'];
    }
}
