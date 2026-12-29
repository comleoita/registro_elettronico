<?php

namespace App\Models\Inventario;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use App\Models\Magazzino\Bene;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Scrittura d'inventario, in ordine di data. Non si modifica e non si cancella: un errore si corregge con un'altra scrittura. */
class Variazione extends Model
{
    use Tracciabile;

    public const UPDATED_AT = null;

    public const TIPI = ['carico' => 'Carico', 'scarico' => 'Scarico', 'valore' => 'Aggiornamento del valore', 'rettifica' => 'Correzione', 'rinnovo' => 'Rinnovo degli inventari'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Le scritture d\'inventario non si modificano.'));
        static::deleting(fn () => throw new LogicException('Le scritture d\'inventario non si cancellano.'));
    }

    protected $table = 'inventario_variazioni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => Giorno::class, 'variazione' => 'decimal:2', 'valore' => 'decimal:2'];
    }

    public function registro(): BelongsTo
    {
        return $this->belongsTo(Registro::class);
    }

    public function bene(): BelongsTo
    {
        return $this->belongsTo(Bene::class);
    }

    public function discarico(): BelongsTo
    {
        return $this->belongsTo(Discarico::class);
    }

    public function ricognizione(): BelongsTo
    {
        return $this->belongsTo(Ricognizione::class);
    }
}
