<?php

namespace App\Models\Corsi;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Commento a un annuncio, oppure messaggio privato fra docente e studente su una consegna. */
class Commento extends Model
{
    protected $table = 'corso_commenti';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['nascosto_il' => 'datetime'];
    }

    public function commentabile(): MorphTo
    {
        return $this->morphTo();
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
