<?php

namespace App\Console\Commands;

use App\Models\ImportazioneLamp;
use App\Services\Lamp\Copia;
use Illuminate\Console\Command;

class ImportaLampSchool extends Command
{
    protected $signature = 'registro:importa-lampschool';

    protected $description = 'Esegue l\'importazione da LAMPSchool già confermata, anche se nessuno ha la pagina aperta';

    public function handle(Copia $copia): int
    {
        if ($i = ImportazioneLamp::firstWhere('stato', 'copia')) {
            $copia->esegui($i);
            $this->info(ImportazioneLamp::STATI[$i->refresh()->stato].'.');
        }

        return self::SUCCESS;
    }
}
