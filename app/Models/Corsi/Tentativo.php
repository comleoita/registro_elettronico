<?php

namespace App\Models\Corsi;

use App\Models\Alunno;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tentativo di uno studente. "punteggi" è domanda => punti: null finché una risposta aperta aspetta il docente.
 */
class Tentativo extends Model
{
    /** Secondi concessi oltre il tempo per l'invio automatico delle ultime risposte. */
    public const TOLLERANZA = 10;

    protected $table = 'corso_tentativi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['iniziato_il' => 'datetime', 'scade_il' => 'datetime', 'consegnato_il' => 'datetime', 'risposte' => 'array', 'punteggi' => 'array', 'seme' => 'integer'];
    }

    public function elemento(): BelongsTo
    {
        return $this->belongsTo(Elemento::class);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function aperto(): bool
    {
        return $this->consegnato_il === null;
    }

    public function tempoFinito(): bool
    {
        return $this->scade_il !== null && now() > $this->scade_il->copy()->addSeconds(self::TOLLERANZA);
    }

    /** Tutte le risposte hanno un punteggio. */
    public function corretto(): bool
    {
        return $this->consegnato_il !== null && ! in_array(null, $this->punteggi ?? [], true);
    }

    public function getPuntiAttribute(): float
    {
        return round(array_sum($this->punteggi ?? []), 2);
    }
}
