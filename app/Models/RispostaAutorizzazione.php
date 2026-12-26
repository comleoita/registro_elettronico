<?php

namespace App\Models;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Risposta di un genitore, dello studente maggiorenne o consegnata su carta. Non si modifica: una nuova risposta si aggiunge. */
class RispostaAutorizzazione extends Model
{
    use Tracciabile;

    public const UPDATED_AT = null;

    public const COME = ['genitore' => 'Genitore', 'studente' => 'Studente maggiorenne', 'carta' => 'Modulo su carta'];

    protected $table = 'autorizzazione_risposte';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['esito' => 'boolean', 'nota' => 'encrypted'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['nota', 'created_at']));
    }
}
