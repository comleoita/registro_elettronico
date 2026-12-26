<?php

namespace App\Models;

use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Attestato emesso: il testo resta quello del giorno dell'emissione, anche se poi cambia il modello. */
class Attestato extends Model
{
    use Protocollabile, Tracciabile;

    protected $table = 'attestati';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['emesso_il' => 'datetime', 'annullato_il' => 'datetime', 'ore' => 'float'];
    }

    public function attivita(): BelongsTo
    {
        return $this->belongsTo(Attivita::class);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function annoScolastico(): BelongsTo
    {
        return $this->belongsTo(AnnoScolastico::class);
    }

    /** Dirigente, studente e genitori, coordinatore della classe dello studente e docenti del corso. */
    public function visibileA(User $u): bool
    {
        return $u->dirigente() || $this->attivita->haDocente($u)
            || ($u->famiglia() && ! $this->annullato_il && $u->alunniSeguiti()->contains('id', $this->alunno_id))
            || ($this->alunno->classe && $u->coordina($this->alunno->classe));
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['testo', 'created_at', 'updated_at']));
    }
}
