<?php

namespace App\Console\Commands;

use App\Services\Copertine;
use App\Services\LibriDiTesto as Servizio;
use Illuminate\Console\Command;
use RuntimeException;

class LibriDiTesto extends Command
{
    protected $signature = 'registro:libri {--regione= : Codice della regione, per esempio DS0720ALTVENETO: aggiorna il repertorio dai dati del Ministero}';

    protected $description = 'Cerca le copertine mancanti dei libri di testo o aggiorna il repertorio della regione';

    public function handle(Servizio $libri, Copertine $copertine): int
    {
        if (! modulo('libri')) {
            return self::SUCCESS;
        }
        if ($r = $this->option('regione')) {
            if (! isset(config('libri.regioni')[$r])) {
                $this->error('Regione non riconosciuta. Codici: '.implode(', ', array_keys(config('libri.regioni'))));

                return self::FAILURE;
            }
            try {
                $file = $libri->scarica($r);
                $this->info($libri->importa($file, [], $libri->annoCorrente())['repertorio'].' libri nel repertorio.');
                @unlink($file);
            } catch (RuntimeException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }

            return self::SUCCESS;
        }
        if ($libri->serviziEsterni()) {
            $e = $copertine->cercaMancanti(200);
            $this->info("Copertine cercate: {$e['cercate']}, trovate: {$e['trovate']}.");
        }

        return self::SUCCESS;
    }
}
