<?php

namespace App\Console\Commands;

use App\Services\Installazione;
use App\Support\ModuliRegistro;
use Illuminate\Console\Command;

class Installa extends Command
{
    protected $signature = 'registro:installa {--scuola=} {--cognome=} {--nome=} {--sito : Attiva anche il sito pubblico della scuola} {--moduli= : Moduli da usare, separati da virgole; senza, tutti}';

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
        $chiedi = $this->input->isInteractive() && ! $this->option('scuola');
        $nomi = array_map(fn ($m) => $m[0], ModuliRegistro::TUTTI);
        $moduli = array_keys($nomi);
        if ($this->option('moduli') !== null) {
            $moduli = array_filter(array_map('trim', explode(',', $this->option('moduli'))));
            if ($errati = array_diff($moduli, array_keys($nomi))) {
                $this->error('Moduli sconosciuti: '.implode(', ', $errati).'. Si può scegliere fra: '.implode(', ', array_keys($nomi)).'.');

                return self::FAILURE;
            }
        } elseif ($chiedi && ! $this->confirm('Vuoi usare tutti i moduli? Si attivano e si disattivano anche dopo', true)) {
            $moduli = array_keys(array_filter($nomi, fn ($n) => $this->confirm("Usare \"$n\"?", true)));
        }
        $moduli = ModuliRegistro::completa($moduli);
        $sito = $this->option('sito') || ($chiedi && in_array('sito', $moduli, true) && $this->confirm('Vuoi attivare anche il sito pubblico della scuola? Si può fare anche dopo, dalle Impostazioni', false));
        $utente = $installazione->esegui($scuola, $cognome, $nome, $sito, $moduli);
        $this->line('Moduli attivi: '.(implode(', ', array_intersect_key($nomi, array_flip($moduli))) ?: 'nessuno').'.');
        $this->info($sito ? 'Registro e sito pronti.' : 'Registro pronto.');
        $this->line("Nome utente: {$utente['username']}");
        $this->line("Password temporanea: {$utente['password']}");

        return self::SUCCESS;
    }
}
