<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\PerGruppo;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Cattedra extends Model
{
    use PerGruppo, Tracciabile;

    protected $table = 'cattedre';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dal' => Giorno::class, 'al' => Giorno::class, 'ore_settimanali' => 'integer', 'ore_speciali' => 'integer'];
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class);
    }

    public function classeConcorso(): BelongsTo
    {
        return $this->belongsTo(ClasseConcorso::class);
    }

    /** Alunni seguiti da una cattedra di sostegno: dato riservato, mai mostrato alle altre famiglie. */
    public function alunniSeguiti(): BelongsToMany
    {
        return $this->belongsToMany(Alunno::class, 'alunno_cattedra')->orderBy('cognome')->orderBy('nome');
    }

    /** Alunni a cui si insegna: tutta la classe, il gruppo o chi ha fatto quella scelta sull'ora di religione. */
    public function alunniIl(mixed $data = null): Collection
    {
        return $this->classe->alunniIl($data)->filter(fn ($a) => $this->riguarda($a))->values();
    }

    /** Classe con il nome del gruppo, se la cattedra riguarda solo quello. */
    public function getClasseGruppoAttribute(): string
    {
        return $this->classe->nome.($this->gruppo ? ' '.$this->gruppo->nome : '');
    }

    /** Senza le cattedre di sostegno: famiglie e pubblico non devono sapere in quali classi ci sono alunni seguiti. */
    public function scopeSenzaSostegno(Builder $q): void
    {
        $q->where('cattedre.tipo', '!=', 'sostegno')->whereRelation('materia', 'tipo', '!=', 'sostegno');
    }

    public function sostituzioni(): HasMany
    {
        return $this->hasMany(Sostituzione::class);
    }

    public function orario(): HasMany
    {
        return $this->hasMany(OrarioLezione::class);
    }

    /** Righe valide in una certa data (estremi inclusi, null = senza limite). */
    public function scopeValideIl(Builder $q, mixed $data = null): void
    {
        $g = Carbon::parse($data ?? today())->format('Y-m-d');
        $q->where(fn ($w) => $w->whereNull($this->getTable().'.dal')->orWhere($this->getTable().'.dal', '<=', $g))
            ->where(fn ($w) => $w->whereNull($this->getTable().'.al')->orWhere($this->getTable().'.al', '>=', $g));
    }
}
