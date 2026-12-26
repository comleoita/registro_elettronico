<?php

namespace App\Models\Concerns;

use App\Models\VersioneTesto;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Prima di cambiare il testo ne conserva la copia. Il campo è indicato da CAMPO_TESTO. */
trait ConVersioni
{
    protected static function bootConVersioni(): void
    {
        static::updating(function ($m) {
            $campo = static::CAMPO_TESTO;
            if ($m->isDirty($campo) && $m->getOriginal($campo)) {
                $m->versioni()->create(['testo' => $m->getOriginal($campo), 'autore_id' => auth()->id()]);
            }
        });
        static::deleting(fn ($m) => $m->versioni()->delete());
    }

    public function versioni(): MorphMany
    {
        return $this->morphMany(VersioneTesto::class, 'documento')->latest('id');
    }
}
