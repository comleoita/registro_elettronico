<?php

namespace App\Models\Protocollo;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;

/** Voce della rubrica. */
class Corrispondente extends Model
{
    use Tracciabile;

    protected $table = 'protocollo_corrispondenti';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['attivo' => 'boolean'];
    }
}
