<?php

namespace App\Models\Protocollo;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Spedizione di un'email protocollata a un destinatario. */
class Invio extends Model
{
    public const STATI = ['coda' => 'In attesa', 'invio' => 'In invio', 'inviato' => 'Inviata', 'accettato' => 'Accettata dal gestore PEC', 'consegnato' => 'Consegnata', 'errore' => 'Non riuscita'];

    protected $table = 'protocollo_invii';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['inviato_il' => 'datetime', 'esito_il' => 'datetime'];
    }

    public function messaggio(): BelongsTo
    {
        return $this->belongsTo(Messaggio::class);
    }

    /** Si riprova dopo un errore, oppure se l'invio si è interrotto a metà. */
    public function ripetibile(): bool
    {
        return $this->stato === 'errore' || (in_array($this->stato, ['coda', 'invio'], true) && $this->updated_at < now()->subMinutes(10));
    }
}
