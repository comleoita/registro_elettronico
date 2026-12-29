<?php

namespace App\Models\Mensa;

use App\Models\Classe;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Turno di mensa di un plesso: a che ora mangiano alcune classi. */
class Turno extends Model
{
    use Tracciabile;

    protected $table = 'mensa_turni';

    protected $guarded = ['id'];

    public function classi(): BelongsToMany
    {
        return $this->belongsToMany(Classe::class, 'mensa_turno_classi', 'turno_id', 'classe_id');
    }
}
