<?php

namespace App\Models\Concerns;

use App\Models\Alunno;
use App\Models\Classe;
use App\Models\GruppoClasse;
use App\Models\Materia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dati di una classe che possono riguardare solo una parte degli alunni: il gruppo di una classe articolata
 * (gruppo_id vuoto: tutta la classe) o chi ha fatto una certa scelta sull'ora di religione (lo dice la materia).
 */
trait PerGruppo
{
    public function initializePerGruppo(): void
    {
        $this->with[] = 'gruppo';
    }

    public function gruppo(): BelongsTo
    {
        return $this->belongsTo(GruppoClasse::class, 'gruppo_id');
    }

    /** Il docente di sostegno è contitolare della classe e non ha una materia propria. */
    public function sostegno(): bool
    {
        return $this->getAttribute('tipo') === 'sostegno' || $this->materia?->tipo === 'sostegno';
    }

    /** Educazione civica: la insegnano tutti i docenti della classe. */
    public function civica(): bool
    {
        return $this->materia?->tipo === 'civica';
    }

    public function interaClasse(): bool
    {
        return $this->sostegno() || ($this->gruppo_id === null && ! $this->materia?->oraDiReligione());
    }

    public function riguarda(Alunno $a, ?Classe $classe = null): bool
    {
        if ($this->interaClasse()) {
            return true;
        }

        return ($this->gruppo_id === null || ($classe ?? $this->classe)->gruppoDi($a)?->id === $this->gruppo_id)
            && (! $this->materia?->oraDiReligione() || $a->segue($this->materia->tipo));
    }

    /** Vero se nella stessa ora possono svolgersi entrambe, perché gli alunni sono diversi. */
    public function separataDa(Model $altra): bool
    {
        return ($this->gruppo_id !== null && $altra->gruppo_id !== null && $this->gruppo_id !== $altra->gruppo_id)
            || ($this->materia?->oraDiReligione() && $altra->materia?->oraDiReligione() && $this->materia->tipo !== $altra->materia->tipo);
    }

    /** Materia con l'indicazione del gruppo, se riguarda solo quello. */
    public function getMateriaGruppoAttribute(): string
    {
        return ($this->materia?->nome ?? '').($this->gruppo ? " ({$this->gruppo->nome})" : '');
    }

    /** Solo ciò che riguarda l'alunno. Il sostegno non compare mai: rivelerebbe che nella classe c'è chi è seguito. */
    public function scopePerAlunno(Builder $q, Alunno $a, Classe $classe): void
    {
        $escluse = Materia::whereIn('tipo', ['sostegno', ...array_filter(Materia::RELIGIONE, fn ($t) => ! $a->segue($t))])->select('id');
        if ($this->getTable() === 'lezioni') {
            $q->where('tipo', '!=', 'sostegno');
        }
        $q->where('classe_id', $classe->id)
            ->where(fn ($w) => $w->whereNull('gruppo_id')->orWhere('gruppo_id', $classe->gruppoDi($a)?->id))
            ->where(fn ($w) => $w->whereNull('materia_id')->orWhereNotIn('materia_id', $escluse));
    }
}
