<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Stato di uno studente in una sola ora, quando è diverso da quello della giornata. */
class PresenzaOra extends Model
{
    use Tracciabile;

    protected $table = 'presenze_ore';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => Giorno::class];
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }
}
