<?php

namespace App\Console\Commands;

use App\Services\AccessoAtti as Servizio;
use Illuminate\Console\Command;

class AccessoAtti extends Command
{
    protected $signature = 'registro:accesso-atti';

    protected $description = 'Avvisa delle richieste di accesso in scadenza o scadute';

    public function handle(Servizio $servizio): int
    {
        $this->info('Avvisi mandati: '.$servizio->avvisa());

        return self::SUCCESS;
    }
}
