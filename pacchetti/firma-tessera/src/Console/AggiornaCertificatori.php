<?php

namespace FirmaTessera\Console;

use FirmaTessera\Servizi\Certificatori;
use Illuminate\Console\Command;
use Throwable;

class AggiornaCertificatori extends Command
{
    protected $signature = 'firma-tessera:certificatori';

    protected $description = 'Scarica l\'elenco dei certificatori qualificati pubblicato da AgID';

    public function handle(Certificatori $certificatori): int
    {
        try {
            $d = $certificatori->aggiorna();
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }
        $this->components->info(count($d['certificati']).' certificati di certificatori qualificati, validi fino al '.date('d/m/Y', $d['scade']).'.');

        return self::SUCCESS;
    }
}
