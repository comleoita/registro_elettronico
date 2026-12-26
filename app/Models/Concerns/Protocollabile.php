<?php

namespace App\Models\Concerns;

use App\Models\Protocollo\Registrazione;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Per i modelli del registro che possono ricevere un numero di protocollo. */
trait Protocollabile
{
    /** Registrazioni valide, dalla più recente. */
    public function protocolli(): MorphMany
    {
        return $this->morphMany(Registrazione::class, 'origine')->whereNull('annullata_il')->orderByDesc('id');
    }

    /** L'ultima registrazione valida, eventualmente di un solo tipo e di una sola fase (per esempio lo studente di una pagella). */
    public function ultimoProtocollo(?string $tipo = null, ?string $fase = null): ?Registrazione
    {
        return $this->protocolli->first(fn ($p) => (! $tipo || $p->tipo === $tipo) && ($fase === null || $p->fase === $fase));
    }
}
