<?php

namespace App\Models\Recuperi;

use App\Casts\Giorno;
use App\Models\Aula;
use App\Models\Concerns\Tracciabile;
use App\Models\Materia;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Prova extends Model
{
    use Tracciabile;

    protected $table = 'recuperi_prove';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => Giorno::class];
    }

    public function sessione(): BelongsTo
    {
        return $this->belongsTo(Sessione::class);
    }

    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class);
    }

    public function aula(): BelongsTo
    {
        return $this->belongsTo(Aula::class);
    }

    public function studenti(): HasMany
    {
        return $this->hasMany(Studente::class, 'prova_id');
    }

    public function docenti(): HasMany
    {
        return $this->hasMany(Incaricato::class, 'prova_id')->orderByRaw("case ruolo when 'assistente' then 1 else 0 end")->orderBy('id');
    }

    public function getClassiAttribute(): string
    {
        return $this->studenti->pluck('classe.nome')->unique()->sort()->join(', ');
    }

    /** Presenze e voti: chi insegna la materia o chi è nominato al suo posto, e la dirigenza. */
    public function valuta(User $u): bool
    {
        return $u->dirigenza() || ($u->insegnante() && $this->docenti->contains(fn ($d) => $d->docente_id === $u->docente->id && $d->ruolo !== 'assistente' && $d->confermato));
    }

    public function vede(User $u): bool
    {
        return $u->gestione() || ($this->sessione->pubblicata_il && $u->insegnante() && $this->docenti->contains('docente_id', $u->docente->id));
    }
}
