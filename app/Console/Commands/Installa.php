<?php

namespace App\Console\Commands;

use App\Services\Installazione;
use Illuminate\Console\Command;

class Installa extends Command
{
    protected $signature = 'registro:installa {--scuola=} {--cognome=} {--nome=} {--sito : Attiva anche il sito pubblico della scuola}';

    protected $description = 'Prepara il registro: dati di base e utenza del dirigente scolastico';

    public function handle(Installazione $installazione): int
    {
        if ($installazione->fatta()) {
            $this->error('Il registro è già installato: esiste un dirigente scolastico.');

            return self::FAILURE;
        }
        $scuola = $this->option('scuola') ?: $this->ask('Denominazione dell\'istituto');
        $cognome = $this->option('cognome') ?: $this->ask('Cognome del dirigente scolastico');
        $nome = $this->option('nome') ?: $this->ask('Nome del dirigente scolastico');
        if (! $scuola || ! $cognome || ! $nome) {
            $this->error('Tutti i dati sono obbligatori.');

            return self::FAILURE;
        }
        $sito = $this->option('sito') || ($this->input->isInteractive() && ! $this->option('scuola') && $this->confirm('Vuoi attivare anche il sito pubblico della scuola? Si può fare anche dopo, dalle Impostazioni', false));
        $utente = $installazione->esegui($scuola, $cognome, $nome, $sito);
        $this->info($sito ? 'Registro e sito pronti.' : 'Registro pronto.');
        $this->line("Nome utente: {$utente['username']}");
        $this->line("Password temporanea: {$utente['password']}");

        return self::SUCCESS;
    }
}
