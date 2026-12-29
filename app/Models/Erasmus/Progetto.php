<?php

namespace App\Models\Erasmus;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use App\Models\Incarico;
use App\Models\Sito\Minisito;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;

/** Progetto Erasmus+ oppure eTwinning. */
class Progetto extends Model
{
    use Tracciabile;

    public const TIPI = [
        'ka121' => 'KA121 - Mobilità con accreditamento', 'ka122' => 'KA122 - Progetto di breve termine', 'consorzio' => 'Mobilità in un consorzio', 'ospite' => 'Accoglienza di una scuola estera',
        'ka210' => 'KA210 - Partenariato su piccola scala', 'ka220' => 'KA220 - Partenariato di cooperazione', 'ka240' => 'KA240 - Partenariato europeo per la scuola', 'etwinning' => 'eTwinning', 'altro' => 'Altro programma internazionale',
    ];

    public const STATI = ['idea' => 'In preparazione', 'candidato' => 'Candidatura inviata', 'attivo' => 'In corso', 'concluso' => 'Concluso', 'respinto' => 'Non finanziato'];

    public const SQUADRA = ['squadra' => 'Gruppo di progetto', 'commissione' => 'Commissione di selezione'];

    protected $table = 'erasmus_progetti';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['inizio' => Giorno::class, 'fine' => Giorno::class, 'contributo' => 'decimal:2', 'autovalutazione' => 'array'];
    }

    public function referente(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function minisito(): BelongsTo
    {
        return $this->belongsTo(Minisito::class);
    }

    public function persone(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'erasmus_squadra')->withPivot('ruolo')->orderBy('cognome')->orderBy('nome');
    }

    public function partner(): HasMany
    {
        return $this->hasMany(Partner::class)->orderBy('nome');
    }

    public function mobilita(): HasMany
    {
        return $this->hasMany(Mobilita::class)->orderBy('dal');
    }

    public function avvisi(): HasMany
    {
        return $this->hasMany(Avviso::class)->latest('id');
    }

    public function spese(): HasMany
    {
        return $this->hasMany(Spesa::class)->orderBy('data')->orderBy('id');
    }

    public function scadenze(): HasMany
    {
        return $this->hasMany(Scadenza::class)->orderBy('ordine')->orderBy('id');
    }

    public function documenti(): MorphMany
    {
        return $this->morphMany(Documento::class, 'soggetto')->latest('id');
    }

    public function alunni(): HasMany
    {
        return $this->hasMany(AlunnoEtwinning::class);
    }

    public function riconoscimenti(): HasMany
    {
        return $this->hasMany(Riconoscimento::class)->latest('data');
    }

    public function etwinning(): bool
    {
        return $this->tipo === 'etwinning';
    }

    public function getNomeAttribute(): string
    {
        return $this->titolo.($this->codice ? " ({$this->codice})" : '');
    }

    public function getPeriodoAttribute(): ?string
    {
        return $this->inizio && $this->fine ? $this->inizio->format('d/m/Y').' - '.$this->fine->format('d/m/Y') : null;
    }

    /** Chi fa parte del gruppo o della commissione vede il progetto, senza modificarlo. */
    public function vede(User $u): bool
    {
        return $u->vedeErasmus() || $this->referente_id === $u->id || $this->persone->contains('id', $u->id);
    }

    /** Referenti di istituto, dirigenza e il referente indicato per questo progetto. */
    public function gestisce(User $u): bool
    {
        return $u->gestisceErasmus() || ($this->referente_id === $u->id && $u->personale() && modulo('erasmus'));
    }

    /** Spese e scadenze: anche segreteria e DSGA. */
    public function contabilita(User $u): bool
    {
        return $this->gestisce($u) || $u->vedeErasmus();
    }

    public function scopeVisibiliA(Builder $q, User $u): void
    {
        if (! $u->vedeErasmus()) {
            $q->where(fn ($w) => $w->where('referente_id', $u->id)->orWhereHas('persone', fn ($p) => $p->where('users.id', $u->id)));
        }
    }

    public function commissione(): Collection
    {
        return $this->persone->filter(fn ($p) => $p->pivot->ruolo === 'commissione')->values();
    }

    /** Chi riceve gli avvisi del progetto: il suo referente, altrimenti quelli di istituto, altrimenti il dirigente. @return Collection<int, int> */
    public function daAvvisare(): Collection
    {
        if ($this->referente_id) {
            return collect([$this->referente_id]);
        }
        $referenti = Incarico::attivi()->where('tipo', 'erasmus')->pluck('user_id');

        return $referenti->isNotEmpty() ? $referenti : User::where(['ruolo' => 'dirigente', 'attivo' => true])->pluck('id');
    }
}
