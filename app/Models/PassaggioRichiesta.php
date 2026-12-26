<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Storico di una richiesta: invio, decisioni, annullamento e archiviazione. */
class PassaggioRichiesta extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'richieste_passaggi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['nota' => 'encrypted'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
