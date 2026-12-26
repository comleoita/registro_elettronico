<?php

namespace App\Models;

use App\Casts\Formattato;
use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** Attività extrascolastica: corso o progetto con studenti di più classi. */
class Attivita extends Model
{
    use Tracciabile;

    protected $table = 'attivita_extra';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dal' => Giorno::class, 'al' => Giorno::class, 'descrizione' => Formattato::class, 'conclusa_il' => 'datetime', 'soglia' => 'integer', 'sul_sito' => 'boolean'];
    }

    public function annoScolastico(): BelongsTo
    {
        return $this->belongsTo(AnnoScolastico::class);
    }

    public function referente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function docenti(): BelongsToMany
    {
        return $this->belongsToMany(Docente::class, 'attivita_docente');
    }

    public function gruppi(): HasMany
    {
        return $this->hasMany(GruppoAttivita::class)->orderBy('nome');
    }

    public function alunni(): BelongsToMany
    {
        return $this->belongsToMany(Alunno::class, 'attivita_alunno')->withPivot('gruppo_id', 'ritirato_il')->orderBy('cognome')->orderBy('nome');
    }

    public function incontri(): HasMany
    {
        return $this->hasMany(Incontro::class)->orderBy('data')->orderBy('inizio');
    }

    public function attestati(): HasMany
    {
        return $this->hasMany(Attestato::class)->whereNull('annullato_il');
    }

    public function modello(): BelongsTo
    {
        return $this->belongsTo(Modello::class);
    }

    public function modelloAttestato(): Modello
    {
        return $this->modello ?? Modello::predefinito('attestato');
    }

    public function eReferente(User $u): bool
    {
        return $u->insegnante() && $this->referente_id === $u->docente->id;
    }

    /** Docente del corso: referente o collaboratore. */
    public function haDocente(User $u): bool
    {
        return $this->eReferente($u) || ($u->insegnante() && $this->docenti->contains('id', $u->docente->id));
    }

    /** Iscrizioni, gruppi, calendario e attestati. */
    public function gestisce(User $u): bool
    {
        return $u->gestione() || $this->eReferente($u);
    }

    /** Emissione degli attestati: il referente e il dirigente. */
    public function emette(User $u): bool
    {
        return $u->dirigente() || $this->eReferente($u);
    }

    /**
     * Minuti svolti e frequentati da ciascuno studente, sugli incontri già registrati del suo gruppo.
     *
     * @return Collection<int, array{totale: int, frequentati: int, percentuale: ?float}>
     */
    public function frequenze(): Collection
    {
        $incontri = $this->incontri()->whereNotNull('registrato_il')->with('presenze')->get();

        return $this->alunni->mapWithKeys(function ($a) use ($incontri) {
            $suoi = $incontri->filter(fn ($i) => $i->riguarda($a));
            $totale = $suoi->sum('minuti');
            $presenti = $suoi->sum(fn ($i) => $i->presenze->firstWhere('alunno_id', $a->id)?->minuti ?? 0);

            return [$a->id => ['totale' => $totale, 'frequentati' => $presenti, 'percentuale' => $totale ? round($presenti / $totale * 100, 1) : null]];
        });
    }
}
