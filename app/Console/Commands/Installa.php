<?php

namespace App\Console\Commands;

use App\Services\Installazione;
use App\Support\CodiceFiscale;
use App\Support\ModuliRegistro;
use Illuminate\Console\Command;

class Installa extends Command
{
    protected $signature = 'registro:installa {--scuola=} {--cognome=} {--nome=} {--codice-fiscale= : Codice fiscale del dirigente} {--sito : Attiva anche il sito pubblico della scuola} {--tipo= : Tipo di scuola: primaria, primo_grado, comprensivo, secondo_grado oppure omnicomprensivo} {--moduli= : Moduli da usare, separati da virgole; senza, quelli adatti alla scuola}';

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
        $fiscale = (string) ($this->option('codice-fiscale') ?: $this->ask('Codice fiscale del dirigente scolastico'));
        if (! $scuola || ! $cognome || ! $nome) {
            $this->error('Tutti i dati sono obbligatori.');

            return self::FAILURE;
        }
        if (! CodiceFiscale::valido($fiscale)) {
            $this->error('Il codice fiscale del dirigente non è valido.');

            return self::FAILURE;
        }
        $chiedi = $this->input->isInteractive() && ! $this->option('scuola');
        $tipi = array_map(fn ($t) => $t[0], config('registro.tipi_scuola'));
        $tipo = $this->option('tipo') ?: ($chiedi ? $this->choice('Tipo di scuola', $tipi, 'secondo_grado') : null);
        if ($tipo !== null && ! isset($tipi[$tipo])) {
            $this->error("Tipo di scuola sconosciuto: $tipo. Si può scegliere fra: ".implode(', ', array_keys($tipi)).'.');

            return self::FAILURE;
        }
        $superflui = $tipo ? ModuliRegistro::superflui(config("registro.tipi_scuola.$tipo")[1]) : [];
        $nomi = array_map(fn ($m) => $m[0], array_diff_key(ModuliRegistro::TUTTI, array_flip($superflui)));
        $moduli = $tipo ? ModuliRegistro::predefiniti(config("registro.tipi_scuola.$tipo")[1]) : ModuliRegistro::predefiniti();
        $avviso = fn ($m) => in_array($m, ModuliRegistro::IN_SVILUPPO, true) ? ' (ancora in sviluppo)' : '';
        if ($this->option('moduli') !== null) {
            $moduli = array_filter(array_map('trim', explode(',', $this->option('moduli'))));
            if ($errati = array_diff($moduli, array_keys($nomi))) {
                $this->error('Moduli sconosciuti o non adatti al tipo di scuola: '.implode(', ', $errati).'. Si può scegliere fra: '.implode(', ', array_keys($nomi)).'.');

                return self::FAILURE;
            }
        } elseif ($chiedi && ! $this->confirm('Vuoi usare i moduli consigliati? Restano disattivi: '.implode(', ', array_diff_key($nomi, array_flip($moduli))).'. Si cambia anche dopo', true)) {
            $moduli = array_keys(array_filter($nomi, fn ($n, $m) => $this->confirm("Usare \"$n\"?".$avviso($m), in_array($m, $moduli, true)), ARRAY_FILTER_USE_BOTH));
        }
        $moduli = ModuliRegistro::completa($moduli);
        if (in_array('protocollo', $moduli, true)) {
            $this->warn($nomi['protocollo'].'. '.implode(' ', ModuliRegistro::AVVISO_PROTOCOLLO));
            if ($chiedi && ! $this->confirm('Attivare comunque il protocollo?', false)) {
                $moduli = array_values(array_filter($moduli, fn ($m) => $m !== 'protocollo' && (ModuliRegistro::RICHIEDE[$m] ?? null) !== 'protocollo'));
            }
        }
        $sito = $this->option('sito') || ($chiedi && in_array('sito', $moduli, true) && $this->confirm('Vuoi attivare anche il sito pubblico della scuola? Si può fare anche dopo, dalle Impostazioni', false));
        $utente = $installazione->esegui($scuola, $cognome, $nome, $fiscale, $sito, $moduli, $tipo);
        $this->line('Moduli attivi: '.(implode(', ', array_intersect_key($nomi, array_flip($moduli))) ?: 'nessuno').'.');
        $this->info($sito ? 'Registro e sito pronti.' : 'Registro pronto.');
        $this->line("Nome utente: {$utente['username']}");
        $this->line("Password temporanea: {$utente['password']}");

        return self::SUCCESS;
    }
}
