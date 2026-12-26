<?php

namespace App\Models;

use App\Casts\Giorno;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Appunto che vede solo chi lo ha scritto. Di proposito non è tracciato nel registro delle attività. */
class AppuntoPersonale extends Model
{
    protected $table = 'appunti_personali';

    protected $guarded = ['id'];

    protected $hidden = ['testo'];

    protected function casts(): array
    {
        return ['data' => Giorno::class, 'testo' => 'encrypted'];
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function scopeDi(Builder $q, User $u): void
    {
        $q->where('user_id', $u->id);
    }
}
