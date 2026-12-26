<?php

namespace App\Models;

use App\Casts\Giorno;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DisponibilitaColloquio extends Model
{
    protected $table = 'disponibilita_colloqui';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => Giorno::class, 'attiva' => 'boolean'];
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function prenotazioni(): HasMany
    {
        return $this->hasMany(PrenotazioneColloquio::class, 'disponibilita_id');
    }
}
