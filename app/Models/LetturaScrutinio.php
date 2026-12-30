<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Quando una persona ha aperto un documento dello scrutinio e quando ne ha confermato la lettura. */
class LetturaScrutinio extends Model
{
    public $timestamps = false;

    protected $table = 'letture_scrutini';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['versione' => 'datetime', 'aperta_il' => 'datetime', 'confermata_il' => 'datetime'];
    }
}
