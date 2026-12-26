<?php

namespace App\Console\Commands;

use App\Models\LogAttivita;
use App\Models\User;
use App\Services\DueFattori;
use App\Services\Sessioni;
use Illuminate\Console\Command;

/** Per il caso in cui sia il dirigente ad aver perso telefono e codici di recupero: serve l'accesso al server. */
class AzzeraCodice extends Command
{
    protected $signature = 'registro:azzera-codice {utente : Nome utente}';

    protected $description = 'Toglie il codice temporaneo a un utente che non può più accedere';

    public function handle(DueFattori $dueFattori, Sessioni $sessioni): int
    {
        $u = User::firstWhere('username', $this->argument('utente'));
        if (! $u) {
            $this->error('Nome utente non trovato.');

            return self::FAILURE;
        }
        $dueFattori->azzera($u);
        $sessioni->chiudiTutte($u);
        LogAttivita::create(['azione' => 'sicurezza', 'oggetto' => 'User', 'oggetto_id' => $u->id, 'dati' => ['evento' => 'codice temporaneo azzerato dal server'], 'creato_il' => now()]);
        $this->info("Codice temporaneo di {$u->nominativo} azzerato.");

        return self::SUCCESS;
    }
}
