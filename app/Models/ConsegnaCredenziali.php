<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lettera con le credenziali stampata o spedita a una persona: serve a sapere chi le ha già ricevute. */
class ConsegnaCredenziali extends Model
{
    public const STATI = ['stampata' => 'Stampata', 'in_coda' => 'In partenza', 'inviata' => 'Inviata', 'errore' => 'Non inviata', 'annullata' => 'Annullata'];

    protected $table = 'consegne_credenziali';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['indirizzi' => 'array', 'anche_entrati' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
