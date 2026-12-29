<?php

namespace App\Models\Magazzino;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/** Riga del giornale di magazzino: non si modifica e non si cancella, si annulla con un movimento contrario. */
class Movimento extends Model
{
    use Tracciabile;

    public const UPDATED_AT = null;

    public const TIPI = ['carico' => 'Carico', 'scarico' => 'Scarico', 'consegna' => 'Consegna', 'rettifica' => 'Rettifica', 'annullo' => 'Annullo'];

    protected $table = 'magazzino_movimenti';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('I movimenti di magazzino non si modificano.'));
        static::deleting(fn () => throw new LogicException('I movimenti di magazzino non si cancellano.'));
    }

    protected function casts(): array
    {
        return ['quantita' => 'integer', 'saldo' => 'integer', 'prezzo' => 'decimal:2'];
    }

    public function articolo(): BelongsTo
    {
        return $this->belongsTo(Articolo::class);
    }

    public function richiesta(): BelongsTo
    {
        return $this->belongsTo(RichiestaMateriale::class, 'richiesta_id');
    }

    /** Movimento annullato da questo. */
    public function annulla(): BelongsTo
    {
        return $this->belongsTo(self::class, 'annulla_id');
    }

    /** Movimento che ha annullato questo. */
    public function annullato(): HasOne
    {
        return $this->hasOne(self::class, 'annulla_id');
    }

    /** Le consegne si annullano tutte insieme dalla loro richiesta. */
    public function annullabile(): bool
    {
        return in_array($this->tipo, ['carico', 'scarico', 'rettifica'], true) && $this->quantita !== 0 && ! $this->annullato;
    }
}
