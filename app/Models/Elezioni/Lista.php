<?php

namespace App\Models\Elezioni;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lista extends Model
{
    use Tracciabile;

    public const STATI = ['raccolta' => 'Raccolta firme', 'presentata' => 'Da convalidare', 'ammessa' => 'Ammessa', 'esclusa' => 'Non ammessa'];

    protected $table = 'elezioni_liste';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['presentata_il' => 'datetime'];
    }

    public function collegio(): BelongsTo
    {
        return $this->belongsTo(Collegio::class);
    }

    public function candidati(): HasMany
    {
        return $this->hasMany(Candidato::class)->orderBy('ordine')->orderBy('id');
    }

    public function firme(): BelongsToMany
    {
        return $this->belongsToMany(Elettore::class, 'elezioni_firme')->withPivot('collegio_id');
    }

    public function firmeRaccolte(): int
    {
        return $this->firme_carta + $this->firme->count();
    }

    public function getRomanoAttribute(): string
    {
        $n = (int) $this->numero;
        $r = '';
        foreach (['X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1] as $s => $v) {
            while ($n >= $v) {
                $r .= $s;
                $n -= $v;
            }
        }

        return $r;
    }

    public function getNomeAttribute(): string
    {
        return ($this->numero ? "Lista {$this->romano} - " : '').$this->motto;
    }

    /** Che cosa manca per presentarla; vuoto se è completa. @return list<string> */
    public function mancanze(): array
    {
        $c = $this->collegio;
        $servono = $c->firmeNecessarie() - $this->firmeRaccolte();
        $attesi = $this->candidati->where('stato', 'invitato')->count();
        $validi = $this->candidati->where('stato', '!=', 'rifiutata')->count();

        return array_values(array_filter([
            $validi === 0 ? 'Aggiungi almeno un candidato.' : null,
            $validi > $c->candidatiMassimi() ? "I candidati possono essere al massimo {$c->candidatiMassimi()}." : null,
            $attesi ? ($attesi === 1 ? 'Un candidato deve ancora accettare.' : "$attesi candidati devono ancora accettare.") : null,
            $servono > 0 ? ($servono === 1 ? 'Manca una firma.' : "Mancano $servono firme.") : null,
        ]));
    }
}
