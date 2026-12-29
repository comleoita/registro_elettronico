<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class AssenzaDocente extends Model
{
    use Tracciabile;

    protected $table = 'assenze_docenti';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dal' => Giorno::class, 'al' => Giorno::class, 'ora_da' => 'integer', 'ora_a' => 'integer'];
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function richiesta(): BelongsTo
    {
        return $this->belongsTo(Richiesta::class);
    }

    /** Iniziativa pubblicata di cui il docente è accompagnatore. */
    public function autorizzazione(): BelongsTo
    {
        return $this->belongsTo(Autorizzazione::class);
    }

    /** Vero se il docente è assente in quell'ora: senza ore l'assenza vale per tutto il giorno. */
    public function copre(int $ora): bool
    {
        return $this->ora_da === null || ($ora >= $this->ora_da && $ora <= ($this->ora_a ?? $this->ora_da));
    }

    public function getOreAttribute(): string
    {
        return match (true) {
            $this->ora_da === null => 'Tutto il giorno',
            $this->ora_a === null || $this->ora_a === $this->ora_da => "{$this->ora_da}ª ora",
            default => "Dalla {$this->ora_da}ª alla {$this->ora_a}ª ora",
        };
    }

    /**
     * Assenza già registrata che si sovrappone a questa, oppure null. Non contano le uscite da accompagnatore e le mobilità Erasmus
     * (chi si ammala va comunque registrato) né uno scambio di un'ora, se il docente manca anche nelle altre.
     */
    public function doppione(): ?self
    {
        return self::where('docente_id', $this->docente_id)->where('dal', '<=', $this->al->format('Y-m-d'))->where('al', '>=', $this->dal->format('Y-m-d'))
            ->whereNull('autorizzazione_id')->whereNull('mobilita_id')->orderBy('dal')->get()
            ->first(fn ($a) => $a->id !== $this->id && ($this->richiesta_id === null || $a->richiesta_id !== $this->richiesta_id) && $this->stesseOre($a) && ($a->motivo !== 'scambio' || $this->dentro($a)));
    }

    private function stesseOre(self $a): bool
    {
        return $this->ora_da === null || $a->ora_da === null || ($this->ora_da <= ($a->ora_a ?? $a->ora_da) && $a->ora_da <= ($this->ora_a ?? $this->ora_da));
    }

    private function dentro(self $a): bool
    {
        return $this->ora_da !== null && $a->copre($this->ora_da) && $a->copre($this->ora_a ?? $this->ora_da);
    }

    public function getDescrizioneAttribute(): string
    {
        $quando = $this->dal->equalTo($this->al) ? 'il '.$this->dal->format('d/m/Y') : 'dal '.$this->dal->format('d/m/Y').' al '.$this->al->format('d/m/Y');

        return $quando.', '.mb_strtolower($this->ore).' ('.mb_strtolower(etichetta('motivi_assenza_docente', $this->motivo)).')';
    }

    /** Righe valide in una certa data (estremi inclusi, null = senza limite). */
    public function scopeValideIl(Builder $q, mixed $data = null): void
    {
        $g = Carbon::parse($data ?? today())->format('Y-m-d');
        $q->where(fn ($w) => $w->whereNull($this->getTable().'.dal')->orWhere($this->getTable().'.dal', '<=', $g))
            ->where(fn ($w) => $w->whereNull($this->getTable().'.al')->orWhere($this->getTable().'.al', '>=', $g));
    }
}
