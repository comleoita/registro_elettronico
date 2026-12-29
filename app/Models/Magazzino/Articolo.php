<?php

namespace App\Models\Magazzino;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Materiale di consumo. La giacenza la cambia solo App\Services\Magazzino, insieme al movimento che la spiega. */
class Articolo extends Model
{
    use Tracciabile;

    protected $table = 'magazzino_articoli';

    protected $guarded = ['id', 'giacenza'];

    protected $attributes = ['giacenza' => 0, 'scorta_minima' => 0, 'unita' => 'pezzi', 'richiedibile' => true, 'attivo' => true];

    protected function casts(): array
    {
        return ['scorta_minima' => 'integer', 'giacenza' => 'integer', 'richiedibile' => 'boolean', 'attivo' => 'boolean'];
    }

    public function movimenti(): HasMany
    {
        return $this->hasMany(Movimento::class);
    }

    public function righe(): HasMany
    {
        return $this->hasMany(RigaRichiesta::class);
    }

    public function sottoScorta(): bool
    {
        return $this->attivo && $this->giacenza < $this->scorta_minima;
    }

    public function scopeInEsaurimento(Builder $q): void
    {
        $q->where('attivo', true)->whereColumn('giacenza', '<', 'scorta_minima');
    }

    /** Materiale che docenti e personale possono chiedere. */
    public function scopeRichiedibili(Builder $q): void
    {
        $q->where('attivo', true)->where('richiedibile', true);
    }

    public function scopeCerca(Builder $q, ?string $testo): void
    {
        foreach (preg_split('/\s+/', trim((string) $testo), -1, PREG_SPLIT_NO_EMPTY) as $p) {
            $q->where(fn ($w) => $w->where('nome', 'like', "%$p%")->orWhere('categoria', 'like', "%$p%")->orWhere('posto', 'like', "%$p%")->orWhere('codice_barre', $p));
        }
    }
}
