<?php

namespace App\Models\Fsl;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/** Azienda, ente o professionista che accoglie gli studenti. */
class Struttura extends Model
{
    use Tracciabile;

    public const TIPI = ['impresa' => 'Impresa', 'pa' => 'Pubblica amministrazione', 'terzo_settore' => 'Associazione o terzo settore', 'professionista' => 'Studio o ordine professionale', 'altro' => 'Altro ente privato'];

    /** Classe di rischio => [nome, studenti per ogni tutor esterno] (art. 5 D.I. 195/2017). */
    public const RISCHI = ['basso' => ['Basso', 12], 'medio' => ['Medio', 8], 'alto' => ['Alto', 5]];

    protected $table = 'fsl_strutture';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['attiva' => 'boolean', 'posti' => 'integer'];
    }

    public function convenzioni(): HasMany
    {
        return $this->hasMany(Convenzione::class)->orderByDesc('al');
    }

    public function percorsi(): HasManyThrough
    {
        return $this->hasManyThrough(Percorso::class, Convenzione::class);
    }

    /** Un accordo con un'amministrazione firmato solo su carta è nullo (art. 15, comma 2-bis, L. 241/1990). */
    public function soloDigitale(): bool
    {
        return $this->tipo === 'pa';
    }

    /** Aggiunge "occupati": studenti che occupano oggi un posto o lo occuperanno. */
    public function scopeConOccupati(Builder $q): void
    {
        $q->withCount(['percorsi as occupati' => fn ($p) => $p->whereNull('chiuso_il')->where('fsl_percorsi.al', '>=', today()->format('Y-m-d'))]);
    }

    /** Posti ancora liberi, o null se la scuola non ha indicato un limite. */
    public function getLiberiAttribute(): ?int
    {
        $occupati = $this->attributes['occupati'] ?? $this->percorsi()->whereNull('chiuso_il')->where('fsl_percorsi.al', '>=', today()->format('Y-m-d'))->count();

        return $this->posti === null ? null : max(0, $this->posti - $occupati);
    }
}
