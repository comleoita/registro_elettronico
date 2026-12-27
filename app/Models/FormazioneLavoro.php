<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use App\Models\Fsl\Percorso;
use App\Services\ScuolaLavoro;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ore di formazione scuola-lavoro (ex PCTO) di uno studente: una riga per attività.
 * Le righe con attivita_id o percorso_id le tiene aggiornate il registro e non si modificano a mano.
 */
class FormazioneLavoro extends Model
{
    use Tracciabile;

    public const TIPI = ['struttura' => 'Presso una struttura', 'interna' => 'Attività della scuola', 'sicurezza' => 'Formazione sulla sicurezza', 'riconosciuta' => 'Riconosciuta (altra scuola, estero)'];

    protected $table = 'formazione_lavoro';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dal' => Giorno::class, 'al' => Giorno::class, 'nel_triennio' => 'boolean', 'minuti' => 'integer'];
    }

    protected static function booted(): void
    {
        // Classe frequentata in quel periodo: decide se le ore entrano nel monte ore del triennio.
        static::saving(function (self $f) {
            if (! $f->isDirty('nel_triennio') && $f->isDirty(['alunno_id', 'dal'])) {
                $f->fill(app(ScuolaLavoro::class)->collocazioni([$f->alunno_id])($f->alunno_id, $f->dal));
            }
        });
    }

    protected function ore(): Attribute
    {
        return Attribute::make(get: fn () => round($this->minuti / 60, 2), set: fn ($v) => ['minuti' => (int) round((float) $v * 60)]);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function attivita(): BelongsTo
    {
        return $this->belongsTo(Attivita::class);
    }

    public function percorso(): BelongsTo
    {
        return $this->belongsTo(Percorso::class);
    }

    public function automatica(): bool
    {
        return $this->attivita_id !== null || $this->percorso_id !== null;
    }

    /** Anno scolastico in cui cade l'attività, per esempio "2026/27". */
    public function getAnnoAttribute(): string
    {
        return ScuolaLavoro::annoDi($this->dal);
    }
}
