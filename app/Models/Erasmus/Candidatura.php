<?php

namespace App\Models\Erasmus;

use App\Models\Alunno;
use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Domanda di partecipazione. Quella di uno studente minorenne vale solo dopo la conferma di un genitore. */
class Candidatura extends Model
{
    use Protocollabile, Tracciabile;

    public const ESITI = ['ammesso' => 'Ammesso', 'riserva' => 'Riserva', 'non_idoneo' => 'Non idoneo', 'rinuncia' => 'Ha rinunciato'];

    protected $table = 'erasmus_candidature';

    protected $guarded = ['id'];

    protected $hidden = ['esigenze'];

    protected function casts(): array
    {
        return ['esigenze' => 'encrypted', 'punti' => 'array', 'totale' => 'float', 'confermata_il' => 'datetime', 'ritirata_il' => 'datetime', 'esclusa' => 'boolean'];
    }

    public function avviso(): BelongsTo
    {
        return $this->belongsTo(Avviso::class);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function documenti(): MorphMany
    {
        return $this->morphMany(Documento::class, 'soggetto')->latest('id');
    }

    public function getNominativoAttribute(): string
    {
        return $this->alunno?->nominativo ?? $this->user?->nominativo ?? '';
    }

    public function suo(User $u): bool
    {
        return $this->user_id === $u->id || ($this->alunno_id && $u->famiglia() && $u->alunniSeguiti()->contains('id', $this->alunno_id));
    }

    /** Può decidere per la candidatura: confermarla, ritirarla, rinunciare al posto. */
    public function firma(User $u): bool
    {
        return $this->alunno_id ? Partecipante::firma($u, $this->alunno) : $this->user_id === $u->id;
    }

    public function vede(User $u): bool
    {
        return $this->suo($u) || $this->avviso->valuta($u) || $this->avviso->progetto->contabilita($u);
    }

    /** Domande da valutare. */
    public function scopeValide(Builder $q): void
    {
        $q->whereNotNull('confermata_il')->whereNull('ritirata_il');
    }

    public function scopeDi(Builder $q, User $u): void
    {
        $q->where(fn ($w) => $w->where('user_id', $u->id)->when($u->famiglia(), fn ($x) => $x->orWhereIn('alunno_id', $u->alunniSeguiti()->pluck('id'))));
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['esigenze', 'motivazione', 'titoli', 'created_at', 'updated_at']));
    }
}
