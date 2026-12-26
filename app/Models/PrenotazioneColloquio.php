<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrenotazioneColloquio extends Model
{
    protected $table = 'prenotazioni_colloqui';

    protected $guarded = ['id'];

    /** Vero per chi ha prenotato: un genitore o lo studente maggiorenne. */
    public function di(User $u): bool
    {
        return $this->genitore_id ? $u->genitore?->id === $this->genitore_id : $u->alunno?->id === $this->alunno_id;
    }

    public function disponibilita(): BelongsTo
    {
        return $this->belongsTo(DisponibilitaColloquio::class);
    }

    public function genitore(): BelongsTo
    {
        return $this->belongsTo(Genitore::class);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }
}
