<?php

namespace App\Models\Mensa;

use App\Casts\Giorno;
use App\Models\Alunno;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Presenza a un pasto confermata da un docente o da chi gestisce la mensa.
 * Non usa Tracciabile (sarebbero mille righe al giorno): le correzioni dopo l'ora limite si registrano a parte.
 */
class Pasto extends Model
{
    protected $table = 'mensa_pasti';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => Giorno::class, 'presente' => 'boolean', 'da_casa' => 'boolean', 'corretto_il' => 'datetime'];
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function correttore(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corretto_da');
    }
}
