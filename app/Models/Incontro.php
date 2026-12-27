<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Incontro extends Model
{
    use Tracciabile;

    protected $table = 'attivita_incontri';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => Giorno::class, 'registrato_il' => 'datetime'];
    }

    /** Le ore di formazione scuola-lavoro seguono le presenze appena registrate o corrette. */
    protected static function booted(): void
    {
        $allinea = fn (self $i) => $i->attivita?->fsl_modo ? $i->attivita->allineaFsl() : null;
        static::saved($allinea);
        static::deleted($allinea);
    }

    public function attivita(): BelongsTo
    {
        return $this->belongsTo(Attivita::class);
    }

    public function gruppo(): BelongsTo
    {
        return $this->belongsTo(GruppoAttivita::class);
    }

    public function aula(): BelongsTo
    {
        return $this->belongsTo(Aula::class);
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function presenze(): HasMany
    {
        return $this->hasMany(PresenzaIncontro::class);
    }

    public function getMinutiAttribute(): int
    {
        return (int) Carbon::parse($this->inizio)->diffInMinutes(Carbon::parse($this->fine));
    }

    /** L'incontro è per tutti o per il gruppo dello studente, e lo studente non si era ancora ritirato. */
    public function riguarda(Alunno $a): bool
    {
        return ($this->gruppo_id === null || $this->gruppo_id === $a->pivot->gruppo_id)
            && (! $a->pivot->ritirato_il || $this->data->format('Y-m-d') < substr($a->pivot->ritirato_il, 0, 10));
    }
}
