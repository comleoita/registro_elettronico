<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Account esterno associato in modo stabile a un utente: se l'indirizzo email passa a un'altra persona, non apre l'utenza di prima. */
class IdentitaEsterna extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'identita_esterne';

    protected $guarded = ['id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
