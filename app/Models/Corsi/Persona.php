<?php

namespace App\Models\Corsi;

use App\Models\Alunno;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Docente, collega o singolo studente iscritto a un corso libero. */
class Persona extends Model
{
    public const RUOLI = ['docente' => 'Docente del corso', 'partecipante' => 'Partecipante'];

    protected $table = 'corso_persone';

    protected $guarded = ['id'];

    public $timestamps = false;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }
}
