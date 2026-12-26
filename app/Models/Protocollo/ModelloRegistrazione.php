<?php

namespace App\Models\Protocollo;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;

/** Dati già pronti per le registrazioni che si ripetono. */
class ModelloRegistrazione extends Model
{
    use Tracciabile;

    protected $table = 'protocollo_modelli';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dati' => 'array'];
    }
}
