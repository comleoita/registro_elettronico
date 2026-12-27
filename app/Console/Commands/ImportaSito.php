<?php

namespace App\Console\Commands;

use App\Models\Sito\Importazione;
use App\Services\Importatore;
use Illuminate\Console\Command;

class ImportaSito extends Command
{
    protected $signature = 'registro:importa-sito {--secondi=45 : Per quanto lavorare}';

    protected $description = 'Prosegue la copia del vecchio sito della scuola, anche se nessuno ha la pagina aperta';

    public function handle(Importatore $importatore): int
    {
        $i = modulo('sito') ? Importazione::whereIn('stato', ['analisi', 'copia', 'collegamenti'])->oldest('id')->first() : null;
        if ($i) {
            $importatore->avanza($i, max(1, (int) $this->option('secondi')));
            $this->info(Importazione::STATI[$i->refresh()->stato].'.');
        }

        return self::SUCCESS;
    }
}
