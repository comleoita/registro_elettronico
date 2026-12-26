<?php

namespace App\Console\Commands;

use App\Services\ArchivioRiservato;
use Illuminate\Console\Command;

class CifraDocumenti extends Command
{
    protected $signature = 'registro:cifra-documenti';

    protected $description = 'Cifra i file riservati degli studenti rimasti in chiaro; si può ripetere senza rischi';

    public function handle(ArchivioRiservato $archivio): int
    {
        [$fatti, $falliti] = $archivio->cifraTutti();
        $this->info("$fatti file cifrati.");
        if ($falliti) {
            $this->warn('Non cifrati perché mancanti o illeggibili, allegati n. '.implode(', ', $falliti).'. Gli originali non sono stati toccati.');
        }

        return $falliti ? self::FAILURE : self::SUCCESS;
    }
}
