<?php

namespace App\Models\Recuperi;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use App\Models\ScrutinioVoto;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Esito del recupero di un'insufficienza durante l'anno: niente calendario, lo scrive il docente della materia. */
class InCorso extends Model
{
    use Tracciabile;

    protected $table = 'recuperi_in_corso';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => Giorno::class, 'voto' => 'integer'];
    }

    public function scrutinioVoto(): BelongsTo
    {
        return $this->belongsTo(ScrutinioVoto::class);
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function recuperata(): bool
    {
        return $this->voto >= 6;
    }
}
