<?php

namespace App\Models\Corsi;

use App\Casts\Formattato;
use App\Models\Allegato;
use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;

/** Annuncio nella bacheca di un corso. */
class Annuncio extends Model
{
    use Tracciabile;

    protected $table = 'corso_annunci';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['testo' => Formattato::class, 'commenti' => 'boolean', 'in_alto' => 'boolean'];
    }

    public function corso(): BelongsTo
    {
        return $this->belongsTo(Corso::class);
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function allegati(): MorphMany
    {
        return $this->morphMany(Allegato::class, 'allegabile');
    }

    /** I commenti li leggono docenti e studenti del corso, mai i genitori. */
    public function messaggi(): MorphMany
    {
        return $this->morphMany(Commento::class, 'commentabile')->orderBy('id');
    }

    /** Commenti e risposte che l'utente può leggere, nell'ordine in cui si mostrano. */
    public function commentiPer(User $u, bool $gestisce): Collection
    {
        return $u->genitore ? collect() : Commento::inOrdine($this->messaggi, $gestisce);
    }

    public function vede(User $u): bool
    {
        return $this->corso->vede($u);
    }

    public function commentabile(User $u): bool
    {
        return $this->commenti && $this->corso->commenta($u);
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['testo', 'created_at', 'updated_at']));
    }
}
