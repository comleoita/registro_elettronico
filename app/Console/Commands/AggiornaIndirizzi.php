<?php

namespace App\Console\Commands;

use App\Services\CaricaIndirizzi;
use Illuminate\Console\Command;

class AggiornaIndirizzi extends Command
{
    protected $signature = 'registro:indirizzi';

    protected $description = 'Ricarica indirizzi di studio e quadri orari ministeriali, salvo quelli modificati dalla scuola';

    public function handle(CaricaIndirizzi $carica): int
    {
        $this->info($carica->esegui().' indirizzi aggiornati.');

        return self::SUCCESS;
    }
}
