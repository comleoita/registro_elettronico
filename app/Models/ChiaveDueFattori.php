<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Chiave del codice temporaneo, separata dall'utente perché non finisca per errore in elenchi o registri. */
class ChiaveDueFattori extends Model
{
    protected $table = 'due_fattori';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['segreto', 'recupero'];

    protected function casts(): array
    {
        return ['segreto' => 'encrypted', 'recupero' => 'encrypted:array', 'attivo_il' => 'datetime', 'ultimo_passo' => 'integer'];
    }
}
