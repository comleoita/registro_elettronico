<?php

namespace App\Console\Commands;

use App\Services\ClasseVirtuale as Servizio;
use Illuminate\Console\Command;

class ClasseVirtuale extends Command
{
    protected $signature = 'registro:corsi';

    protected $description = 'Classe virtuale: pubblica ciò che era programmato e chiude i quiz a tempo scaduto';

    public function handle(Servizio $s): int
    {
        if (! modulo('corsi')) {
            return self::SUCCESS;
        }
        if ($n = $s->aggiorna()) {
            $this->info("Aggiornamenti: $n.");
        }

        return self::SUCCESS;
    }
}
