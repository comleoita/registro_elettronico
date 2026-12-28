<?php

namespace App\Console\Commands;

use App\Enums\Ruolo;
use App\Services\Credenziali;
use Illuminate\Console\Command;

/** Porta le utenze esistenti alla forma nome.cognome: password e collegamenti restano gli stessi. */
class NomiUtente extends Command
{
    protected $signature = 'registro:nomi-utente {--prova : Mostra i cambi senza salvarli}';

    protected $description = 'Rinomina studenti e docenti come nome.cognome e genitori come gen1.nome.cognome del figlio, con una cifra finale per gli omonimi';

    public function handle(Credenziali $credenziali): int
    {
        $cambi = $credenziali->uniforma([Ruolo::Studente, Ruolo::Genitore, Ruolo::Docente, Ruolo::Vicedirigente, Ruolo::Ata], (bool) $this->option('prova'));
        if ($this->option('prova') && $cambi) {
            $this->table(['Prima', 'Dopo'], array_map(null, array_keys($cambi), $cambi));
        }
        $this->info(($this->option('prova') ? 'Da rinominare: ' : 'Utenze rinominate: ').count($cambi).'.');

        return self::SUCCESS;
    }
}
