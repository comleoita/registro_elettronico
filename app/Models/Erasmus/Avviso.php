<?php

namespace App\Models\Erasmus;

use App\Casts\Formattato;
use App\Casts\Giorno;
use App\Models\Alunno;
use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** Avviso interno di selezione, con criteri e punteggi conosciuti prima delle candidature. */
class Avviso extends Model
{
    use Protocollabile, Tracciabile;

    public const DESTINATARI = ['alunni' => 'Studenti', 'docenti' => 'Docenti', 'ata' => 'Personale ATA', 'personale' => 'Tutto il personale'];

    public const STATI = ['bozza' => 'Bozza', 'aperto' => 'Aperto', 'valutazione' => 'In valutazione', 'provvisoria' => 'Graduatoria provvisoria', 'definitiva' => 'Graduatoria definitiva'];

    protected $table = 'erasmus_avvisi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['classi' => 'array', 'criteri' => 'array', 'testo' => Formattato::class, 'soglia' => 'float', 'scade_il' => Giorno::class, 'pubblicato_il' => 'datetime', 'graduatoria_il' => 'datetime', 'definitiva_il' => 'datetime'];
    }

    public function progetto(): BelongsTo
    {
        return $this->belongsTo(Progetto::class);
    }

    public function mobilita(): BelongsTo
    {
        return $this->belongsTo(Mobilita::class);
    }

    public function candidature(): HasMany
    {
        return $this->hasMany(Candidatura::class);
    }

    public function getStatoAttribute(): string
    {
        return match (true) {
            ! $this->pubblicato_il => 'bozza',
            $this->definitiva_il !== null => 'definitiva',
            $this->graduatoria_il !== null => 'provvisoria',
            $this->scade_il >= today() => 'aperto',
            default => 'valutazione',
        };
    }

    /** Ultimo giorno per i reclami contro la graduatoria provvisoria. */
    public function getReclamiEntroAttribute(): ?string
    {
        return $this->graduatoria_il?->copy()->addDays($this->reclami_giorni)->format('d/m/Y');
    }

    /** Studenti seguiti dall'utente a cui l'avviso è rivolto. @return Collection<int, Alunno> */
    public function alunniDi(User $u): Collection
    {
        return $this->destinatari === 'alunni' && $u->famiglia() ? $u->alunniSeguiti()->filter(fn ($a) => $a->classe && $this->perClasse($a->classe->id))->values() : collect();
    }

    public function perClasse(int $classe): bool
    {
        return ! $this->classi || in_array($classe, $this->classi, true);
    }

    /** L'avviso è rivolto all'utente. */
    public function per(User $u): bool
    {
        $docente = $u->docente !== null;

        return match ($this->destinatari) {
            'alunni' => $this->alunniDi($u)->isNotEmpty(),
            'docenti' => $docente && $u->personale(),
            'ata' => $u->ata() || $u->segreteria(),
            default => $u->personale() || $u->ata(),
        };
    }

    public function vede(User $u): bool
    {
        return $this->progetto->vede($u) || ($this->pubblicato_il && $this->per($u)) || $this->candidature()->di($u)->exists();
    }

    /** Assegna i punteggi: la commissione o, se non c'è, chi gestisce il progetto. Mai chi si è candidato. */
    public function valuta(User $u): bool
    {
        $c = $this->progetto->commissione();

        return ($c->contains('id', $u->id) || ($c->isEmpty() && $this->progetto->gestisce($u)) || $u->dirigente()) && ! $this->candidature()->whereNull('ritirata_il')->where('user_id', $u->id)->exists();
    }

    public function massimo(): float
    {
        return (float) collect($this->criteri)->sum('massimo');
    }

    public function scopePubblicati(Builder $q): void
    {
        $q->whereNotNull('pubblicato_il');
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['testo', 'created_at', 'updated_at'])) + (isset($dati['testo']) ? ['testo' => 'aggiornato'] : []);
    }
}
