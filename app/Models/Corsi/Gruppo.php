<?php

namespace App\Models\Corsi;

use App\Models\Alunno;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Gruppo di lavoro formato dal docente. Gli studenti non ne vedono il nome: può dire qualcosa su chi ne fa parte. */
class Gruppo extends Model
{
    protected $table = 'corso_gruppi';

    protected $guarded = ['id'];

    public function corso(): BelongsTo
    {
        return $this->belongsTo(Corso::class);
    }

    public function alunni(): BelongsToMany
    {
        return $this->belongsToMany(Alunno::class, 'corso_gruppo_alunno', 'gruppo_id')->orderBy('cognome')->orderBy('nome');
    }
}
