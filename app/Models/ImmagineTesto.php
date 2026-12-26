<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Immagine inserita nel testo di un documento del registro: non è pubblica e segue i permessi del documento. */
class ImmagineTesto extends Model
{
    protected $table = 'immagini_testi';

    protected $guarded = ['id'];

    public function getRouteKeyName(): string
    {
        return 'chiave';
    }

    public function usi(): HasMany
    {
        return $this->hasMany(ImmagineTestoUso::class, 'immagine_id');
    }

    public function getIndirizzoAttribute(): string
    {
        return route('immagini-testo.mostra', $this->chiave, false);
    }
}
