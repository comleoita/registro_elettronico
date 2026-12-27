<?php

namespace App\Console\Commands;

use App\Services\Elezioni as Servizio;
use Illuminate\Console\Command;

class Elezioni extends Command
{
    protected $signature = 'registro:elezioni';

    protected $description = 'Apre le votazioni arrivate all\'ora di inizio e avvisa gli elettori';

    public function handle(Servizio $elezioni): int
    {
        if (! modulo('elezioni')) {
            return self::SUCCESS;
        }
        $this->line('Votazioni aperte: '.$elezioni->apriPronte().'.');

        return self::SUCCESS;
    }
}
