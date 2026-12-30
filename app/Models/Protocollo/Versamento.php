<?php

namespace App\Models\Protocollo;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;

/** Pacchetto preparato per il conservatore. */
class Versamento extends Model
{
    use Tracciabile;

    protected $table = 'protocollo_versamenti';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dal' => Giorno::class, 'al' => Giorno::class, 'consegnato_il' => Giorno::class, 'inviato_il' => 'datetime'];
    }
}
