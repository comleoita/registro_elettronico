<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\ConAnagrafica;
use App\Models\Concerns\Tracciabile;
use App\Models\Fsl\Percorso;
use App\Models\Mensa\Dieta;
use App\Services\ArchivioProtocollo;
use App\Services\GestoreScrutinio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Alunno extends Model
{
    use ConAnagrafica, Tracciabile;

    protected $table = 'alunni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data_nascita' => Giorno::class, 'irc' => 'boolean', 'uscita_autonoma' => 'boolean', 'note_riservate' => 'encrypted', 'avviso_ritiro' => 'encrypted'];
    }

    /** Scelta sull'ora di religione; irc resta come sì/no per importazione, esportazione e filtri. */
    protected static function booted(): void
    {
        // I certificati della mensa sono file: la cancellazione a catena del database non li toglie.
        static::deleting(fn (self $a) => app(ArchivioProtocollo::class)->scarta(Dieta::where('alunno_id', $a->id)->whereNotNull('percorso')->pluck('percorso')->all()));
        static::saving(function (self $a) {
            if ($a->isDirty('religione') && $a->religione !== null) {
                $a->irc = $a->religione === 'avvale';
            } elseif ($a->isDirty('irc')) {
                $a->religione = $a->irc ? 'avvale' : (in_array($a->religione, [null, 'avvale'], true) ? 'non_avvale' : $a->religione);
            }
        });
        static::updated(fn (self $a) => $a->wasChanged('religione') ? GestoreScrutinio::allinea($a) : null);
    }

    /** Vero se frequenta il tipo di attività svolto nell'ora di religione. */
    public function segue(string $tipo): bool
    {
        return ['irc' => 'avvale', 'alternativa' => 'alternativa', 'studio' => 'assistito'][$tipo] === ($this->religione ?? 'avvale');
    }

    /** Ha scelto di non restare a scuola quando l'ora di religione è la prima o l'ultima. */
    public function esceDaReligione(): bool
    {
        return $this->religione === 'uscita';
    }

    public function getNominativoAttribute(): string
    {
        return $this->cognome.' '.$this->nome;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function iscrizioni(): HasMany
    {
        return $this->hasMany(Iscrizione::class);
    }

    public function voti(): HasMany
    {
        return $this->hasMany(Voto::class);
    }

    public function eventiPresenza(): HasMany
    {
        return $this->hasMany(EventoPresenza::class);
    }

    public function periodiEstero(): HasMany
    {
        return $this->hasMany(PeriodoEstero::class)->orderBy('dal');
    }

    public function documenti(): HasMany
    {
        return $this->hasMany(DocumentoAlunno::class);
    }

    /** Cattedre di sostegno che seguono l'alunno. */
    public function cattedreSostegno(): BelongsToMany
    {
        return $this->belongsToMany(Cattedra::class, 'alunno_cattedra');
    }

    public function attivitaSostegno(): HasMany
    {
        return $this->hasMany(AttivitaSostegno::class);
    }

    public function formazioneLavoro(): HasMany
    {
        return $this->hasMany(FormazioneLavoro::class);
    }

    public function percorsiFsl(): HasMany
    {
        return $this->hasMany(Percorso::class)->orderByDesc('dal');
    }

    public function genitori(): BelongsToMany
    {
        return $this->belongsToMany(Genitore::class, 'alunno_genitore')->withPivot('parentela');
    }

    public function delegheRitiro(): HasMany
    {
        return $this->hasMany(DelegaRitiro::class);
    }

    /** Iscrizione dell'anno corrente, ancora aperta o più recente. */
    public function iscrizioneCorrente(): HasOne
    {
        return $this->hasOne(Iscrizione::class)->ofMany(['dal' => 'max', 'id' => 'max'],
            fn ($q) => $q->whereIn('classe_id', Classe::where('anno_scolastico_id', anno_corrente()?->id)->select('id')));
    }

    public function getClasseAttribute(): ?Classe
    {
        return $this->iscrizioneCorrente?->classe;
    }

    /** Gruppo di appartenenza, se la classe è articolata. */
    public function getGruppoAttribute(): ?GruppoClasse
    {
        return $this->iscrizioneCorrente?->gruppo;
    }

    /** Indirizzo di studio frequentato: quello del gruppo o, nelle altre classi, quello della classe. */
    public function getIndirizzoFrequentatoAttribute(): ?string
    {
        return $this->gruppo?->denominazione ?? $this->classe?->indirizzo;
    }

    public function maggiorenne(): bool
    {
        return $this->data_nascita !== null && $this->data_nascita->age >= 18;
    }

    /**
     * Chi può giustificare, chiedere permessi e prenotare colloqui: i genitori finché lo studente è minorenne.
     * Da maggiorenne decide lui; i genitori continuano a vedere tutto e agiscono solo se la scuola lo consente.
     */
    public function rappresentatoDa(User $u): bool
    {
        if ($this->maggiorenne()) {
            return $u->alunno?->id === $this->id || (impostazione('maggiorenni_genitori', '1') === '1' && $u->genitore && $u->alunniSeguiti()->contains('id', $this->id));
        }

        return $u->genitore && $u->alunniSeguiti()->contains('id', $this->id);
    }

    public function scopeCerca(Builder $q, ?string $testo): void
    {
        foreach (array_filter(explode(' ', trim((string) $testo))) as $parola) {
            $q->where(fn ($w) => $w->where('cognome', 'like', "%$parola%")->orWhere('nome', 'like', "%$parola%")->orWhere('codice_fiscale', 'like', "%$parola%"));
        }
    }
}
