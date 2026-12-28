<?php

namespace App\Models\Concerns;

use App\Models\Alunno;
use App\Models\User;
use App\Services\FotoPersone;
use App\Support\CodiceFiscale;

/** Persone con codice fiscale e foto: sesso, data e luogo di nascita si ricavano dal codice. */
trait ConAnagrafica
{
    protected static function bootConAnagrafica(): void
    {
        static::saving(function (self $p) {
            if (! $p->isDirty('codice_fiscale')) {
                return;
            }
            $p->codice_fiscale = CodiceFiscale::pulito($p->codice_fiscale);
            $prima = CodiceFiscale::dati($p->getOriginal('codice_fiscale'), self::etaMinima());
            if ($d = CodiceFiscale::dati($p->codice_fiscale, self::etaMinima())) {
                $p->sesso = $d['sesso'];
                $p->data_nascita = $d['data_nascita'];
                // Il luogo scritto a mano resta, a meno che il codice di prima ne indicasse un altro.
                if ($d['luogo_nascita'] && (! $p->luogo_nascita || ($prima && $prima['belfiore'] !== $d['belfiore']))) {
                    $p->luogo_nascita = $d['luogo_nascita'];
                    $p->provincia_nascita = $d['provincia_nascita'];
                }
            }
        });
        // L'utenza di una scheda ha sempre lo stesso codice fiscale: è quello con cui si entra.
        static::updated(function (self $p) {
            if (! $p instanceof User && $p->wasChanged('codice_fiscale') && $p->codice_fiscale) {
                $p->user?->update(['codice_fiscale' => $p->codice_fiscale]);
            }
        });
        static::deleted(fn (self $p) => app(FotoPersone::class)->elimina($p->foto));
    }

    public static function etaMinima(): int
    {
        return static::class === Alunno::class ? 0 : CodiceFiscale::ETA_ADULTI;
    }
}
