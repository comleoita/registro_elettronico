<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Approvazione necessaria per un'entrata o un'uscita: di un docente oppure, senza utente, dell'ufficio dirigenza. */
class ApprovazioneRichiesta extends Model
{
    protected $table = 'richieste_approvazioni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['decisa_il' => 'datetime'];
    }

    public function richiesta(): BelongsTo
    {
        return $this->belongsTo(Richiesta::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function decisore(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decisa_da');
    }

    public function spettaA(User $u): bool
    {
        return ! $this->esito && ($this->user_id ? $this->user_id === $u->id : $u->dirigenza());
    }
}
