<?php

namespace App\Models;

use App\Casts\Giorno;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Diario del docente di sostegno. Non finisce nel registro delle attività: il contenuto è riservato e cifrato. */
class AttivitaSostegno extends Model
{
    protected $table = 'attivita_sostegno';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => Giorno::class, 'ora' => 'integer', 'testo' => 'encrypted', 'visibile_famiglia' => 'boolean'];
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }
}
