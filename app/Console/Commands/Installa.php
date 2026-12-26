<?php

namespace App\Console\Commands;

use App\Enums\Ruolo;
use App\Models\Impostazione;
use App\Models\User;
use App\Services\Credenziali;
use App\Services\Sito;
use Database\Seeders\DatiBaseSeeder;
use Illuminate\Console\Command;

class Installa extends Command
{
    protected $signature = 'registro:installa {--scuola=} {--cognome=} {--nome=} {--sito : Attiva anche il sito pubblico della scuola}';

    protected $description = 'Prepara il registro: dati di base e utenza del dirigente scolastico';

    public function handle(Credenziali $credenziali): int
    {
        if (User::where('ruolo', Ruolo::Dirigente)->exists()) {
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
        (new DatiBaseSeeder)->run();
        Impostazione::scrivi('istituto_nome', $scuola);
        Impostazione::scrivi('istituto_dirigente', "$nome $cognome");
        $password = $credenziali->temporanea();
        $utente = User::create(['username' => $credenziali->username($cognome, $nome), 'cognome' => $cognome, 'nome' => $nome, 'ruolo' => Ruolo::Dirigente, 'password' => $password]);
        $sito = $this->option('sito') || ($this->input->isInteractive() && ! $this->option('scuola') && $this->confirm('Vuoi attivare anche il sito pubblico della scuola? Si può fare anche dopo, dalle Impostazioni', false));
        if ($sito) {
            app(Sito::class)->attiva(true);
        }
        $this->info($sito ? 'Registro e sito pronti.' : 'Registro pronto.');
        $this->line("Nome utente: {$utente->username}");
        $this->line("Password temporanea: $password");

        return self::SUCCESS;
    }
}
