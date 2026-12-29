<?php

namespace App\Models\Concerns;

use App\Models\LogAttivita;

/** Registra nel log chi ha creato, modificato o eliminato il dato (accountability, art. 5 GDPR). */
trait Tracciabile
{
    protected static function bootTracciabile(): void
    {
        static::created(fn ($m) => LogAttivita::scrivi('creazione', $m, $m->datiPerLog($m->getAttributes())));
        static::updated(function ($m) {
            $nuovi = $m->datiPerLog($m->getChanges());
            if ($nuovi) {
                $prima = array_intersect_key($m->getPrevious(), $nuovi);
                LogAttivita::scrivi('modifica', $m, ['prima' => $prima, 'dopo' => $nuovi]);
            }
        });
        static::deleted(fn ($m) => LogAttivita::scrivi('eliminazione', $m, $m->datiPerLog($m->getOriginal())));
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['password', 'remember_token', 'created_at', 'updated_at', 'note_riservate', 'avviso_ritiro', 'bes', 'irc', 'religione', 'verbale', 'ultimo_accesso']));
    }
}
