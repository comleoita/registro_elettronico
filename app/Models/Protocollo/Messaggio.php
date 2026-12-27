<?php

namespace App\Models\Protocollo;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Email spedita dal protocollo. */
class Messaggio extends Model
{
    protected $table = 'protocollo_messaggi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['testo' => 'encrypted'];
    }

    public function registrazione(): BelongsTo
    {
        return $this->belongsTo(Registrazione::class);
    }

    public function invii(): HasMany
    {
        return $this->hasMany(Invio::class)->orderBy('id');
    }
}
