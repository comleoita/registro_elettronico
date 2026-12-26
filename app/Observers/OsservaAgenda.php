<?php

namespace App\Observers;

use App\Models\EventoAgenda;
use App\Services\AvvisiAgenda;

/** Collega l'agenda agli avvisi da qualunque punto si inserisca un evento. Un errore non blocca il salvataggio. */
class OsservaAgenda
{
    public function __construct(private AvvisiAgenda $avvisi) {}

    private function prova(callable $azione): void
    {
        // Installazione e dati dimostrativi da riga di comando non avvisano nessuno.
        if (! app()->runningInConsole() || app()->runningUnitTests()) {
            rescue($azione);
        }
    }

    public function created(EventoAgenda $e): void
    {
        $this->prova(fn () => $this->avvisi->salvato($e));
    }

    public function updated(EventoAgenda $e): void
    {
        if ($e->wasChanged(['data', 'ora', 'titolo', 'descrizione', 'materia_id', 'gruppo_id'])) {
            $this->prova(fn () => $this->avvisi->salvato($e));
        }
    }

    public function deleted(EventoAgenda $e): void
    {
        $this->prova(fn () => $this->avvisi->eliminato($e));
    }
}
