<?php

namespace App\Models\Protocollo;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Offerta di gara in busta chiusa: prima dell'apertura i file non li legge nessuno, nemmeno il dirigente. */
class Busta extends Model
{
    protected $table = 'protocollo_buste';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['scade_il' => 'datetime', 'aperta_il' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $b) {
            if ($b->getOriginal('aperta_il')) {
                throw new LogicException('L\'apertura di una busta non si modifica.');
            }
        });
        static::deleting(fn () => throw new LogicException('Una busta di gara non si toglie.'));
    }

    public function registrazione(): BelongsTo
    {
        return $this->belongsTo(Registrazione::class);
    }

    /** Arrivata dopo il termine per presentare le offerte. */
    public function tardiva(): bool
    {
        return ($this->registrazione->arrivata_il ?? $this->registrazione->registrata_il) > $this->scade_il;
    }
}
