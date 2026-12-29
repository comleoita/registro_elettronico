<?php

namespace App\Console\Commands;

use App\Models\ImportazioneLamp;
use Illuminate\Console\Command;

class ImportaLampSchool extends Command
{
    protected $signature = 'registro:importa-lampschool';

    protected $description = 'Esegue l\'importazione da un altro registro già confermata, anche se nessuno ha la pagina aperta';

    public function handle(): int
    {
        if ($i = ImportazioneLamp::firstWhere('stato', 'copia')) {
            $i->copiatore()->esegui($i);
            $this->info(ImportazioneLamp::STATI[$i->refresh()->stato].'.');
        }

        return self::SUCCESS;
    }
}
