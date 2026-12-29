<?php

namespace App\Models;

use App\Casts\Formattato;
use App\Casts\Giorno;
use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class Scrutinio extends Model
{
    use Protocollabile, Tracciabile;

    protected $table = 'scrutini';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['civica_discussa' => 'boolean', 'obiettivi' => 'array', 'verbale' => Formattato::class, 'data' => Giorno::class, 'data_integrativo' => Giorno::class, 'chiuso_il' => 'datetime', 'pubblicato_il' => 'datetime', 'integrativo_chiuso_il' => 'datetime'];
    }

    /**
     * Scrutinio chiuso che comprende quel giorno: lezioni, assenze e note già valutate non si toccano più.
     * I giorni dopo la seduta restano liberi, anche se il periodo non è finito.
     */
    public static function chiusoPer(int $classe, mixed $data): ?self
    {
        $g = Carbon::parse($data)->format('Y-m-d');
        $s = ($p = Periodo::per($g)) ? self::where(['classe_id' => $classe, 'periodo_id' => $p->id, 'stato' => 'chiuso'])->first() : null;

        return $s && $g <= ($s->data ?? $s->chiuso_il ?? $p->fine)->format('Y-m-d') ? $s->setRelation('periodo', $p) : null;
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(Periodo::class);
    }

    public function segretario(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function voti(): HasMany
    {
        return $this->hasMany(ScrutinioVoto::class);
    }

    public function esiti(): HasMany
    {
        return $this->hasMany(ScrutinioEsito::class);
    }

    public function presenze(): HasMany
    {
        return $this->hasMany(ScrutinioPresenza::class);
    }

    /** Riunione del Consiglio collegata: convocarla apre lo scrutinio e il suo verbale è quello dello scrutinio. */
    public function riunione(bool $integrativo = false): ?Riunione
    {
        return Riunione::where(['classe_id' => $this->classe_id, 'periodo_id' => $this->periodo_id, 'integrativo' => $integrativo])->where('stato', '!=', 'annullata')->latest('id')->first();
    }

    /** Scrutinio finale in cui il giudizio si può sospendere: secondo grado, tranne le quinte. */
    public function differibile(): bool
    {
        return $this->periodo->finale && $this->classe->ordine === 'secondo_grado' && ! $this->classe->terminale();
    }

    /** Discipline dello scrutinio. Uno scrutinio chiuso prima che l'educazione civica avesse un voto resta senza quella colonna. */
    public function materie(): Collection
    {
        return $this->classe->materie()->reject(fn ($m) => $m->tipo === 'civica' && $this->chiuso() && ! $this->voti()->where('materia_id', $m->id)->exists())->values();
    }

    public function chiuso(): bool
    {
        return $this->stato === 'chiuso';
    }
}
