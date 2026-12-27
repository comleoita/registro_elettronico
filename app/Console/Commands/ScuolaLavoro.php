<?php

namespace App\Console\Commands;

use App\Models\Attivita;
use App\Services\ConvenzioniFsl;
use Illuminate\Console\Command;

class ScuolaLavoro extends Command
{
    protected $signature = 'registro:scuola-lavoro';

    protected $description = 'Avvisa delle convenzioni in scadenza e riallinea le ore di scuola-lavoro delle attività';

    public function handle(ConvenzioniFsl $convenzioni): int
    {
        if (! modulo('fsl')) {
            return self::SUCCESS;
        }
        // Le ore si allineano già a ogni modifica: qui si recuperano i cambi di classe e di iscrizione.
        $attivita = Attivita::whereNotNull('fsl_modo')->where('anno_scolastico_id', anno_corrente()?->id)->get();
        $attivita->each->allineaFsl();
        $this->info($attivita->count().' attività controllate, '.$convenzioni->avvisaScadenze().' convenzioni segnalate.');

        return self::SUCCESS;
    }
}
