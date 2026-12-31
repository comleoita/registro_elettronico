<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una classe entra più tardi, esce prima o non fa lezione perché mancano i docenti: le ore indicate non si svolgono. */
class VariazioneOrario extends Model
{
    use Tracciabile;

    protected $table = 'variazioni_orario';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => Giorno::class, 'ora_da' => 'integer', 'ora_a' => 'integer'];
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function evento(): BelongsTo
    {
        return $this->belongsTo(EventoAgenda::class);
    }

    public function copre(int $ora): bool
    {
        return $ora >= $this->ora_da && $ora <= $this->ora_a;
    }

    /** Per esempio "Uscita anticipata alle 12:00, dopo la 4ª ora". */
    public function getTestoAttribute(): string
    {
        if ($this->tipo === 'sospesa') {
            return 'Lezioni sospese';
        }
        $ore = $this->classe->ore()->keyBy('numero');

        return $this->tipo === 'uscita'
            ? 'Uscita anticipata'.(($o = $ore->get($this->ora_da - 1)) ? " alle {$o->fine}" : '').', dopo la '.($this->ora_da - 1).'ª ora'
            : 'Entrata posticipata'.(($o = $ore->get($this->ora_a + 1)) ? " alle {$o->inizio}" : '').', alla '.($this->ora_a + 1).'ª ora';
    }

    /** @return array<string, list<int>> ore non svolte da una classe, per giorno */
    public static function oreTolte(int $classe): array
    {
        return self::where('classe_id', $classe)->get()->groupBy(fn ($v) => $v->data->format('Y-m-d'))->map(fn ($l) => $l->flatMap(fn ($v) => range($v->ora_da, $v->ora_a))->all())->all();
    }
}
