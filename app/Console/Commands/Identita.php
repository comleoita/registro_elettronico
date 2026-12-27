<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Cns;
use App\Services\IdentitaPropria;
use App\Services\Notifiche;
use Illuminate\Console\Command;
use Throwable;

class Identita extends Command
{
    protected $signature = 'registro:identita {azione=stato : stato, installa, aggiorna, metadati, cns oppure controlla} {--comune= : codice catastale del comune, per esempio H501} {--provincia= : sigla della provincia} {--versione= : versione da installare, altrimenti l\'ultima}';

    protected $description = 'SPID e CIE installati a scuola: installa, aggiorna la libreria e i gestori. Con "cns" prepara l\'elenco dei certificatori';

    public function handle(IdentitaPropria $identita, Cns $cns): int
    {
        try {
            return match ($this->argument('azione')) {
                'stato' => $this->stato($identita),
                'installa' => $this->installa($identita, false),
                'aggiorna' => $this->installa($identita, true),
                'metadati' => $this->metadati($identita),
                'cns' => $this->cns($cns),
                'controlla' => $this->controlla($identita, $cns),
                default => $this->sbagliata(),
            };
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function sbagliata(): int
    {
        $this->error('Azioni possibili: stato, installa, aggiorna, metadati, cns, controlla.');

        return self::INVALID;
    }

    private function stato(IdentitaPropria $i): int
    {
        $this->line('Cartella: '.$i::cartella());
        $this->line('Versione installata: '.($i->versione() ?? 'nessuna').'. Ultima pubblicata: '.($i->ultima(true) ?? 'non disponibile').'.');
        foreach ($i->requisiti() as $m) {
            $this->warn("Manca $m.");
        }

        return self::SUCCESS;
    }

    private function installa(IdentitaPropria $i, bool $aggiorna): int
    {
        if ($aggiorna !== $i->installata()) {
            $this->error($aggiorna ? 'Non è ancora installata: usa "installa".' : 'È già installata: usa "aggiorna".');

            return self::FAILURE;
        }
        if ($manca = $i->requisiti()) {
            foreach ($manca as $m) {
                $this->error("Manca $m.");
            }

            return self::FAILURE;
        }
        $versione = $this->option('versione') ?: $i->ultima(true);
        if (! $versione || ! preg_match('/^[\w.-]{1,40}$/', $versione)) {
            $this->error('Non riesco a sapere qual è l\'ultima versione: riprova o indicala con --versione.');

            return self::FAILURE;
        }
        if ($aggiorna && $versione === $i->versione()) {
            $this->info("È già la versione $versione.");

            return self::SUCCESS;
        }
        $prima = $aggiorna ? json_decode((string) @file_get_contents($i::cartella('spid-php-setup.json')), true) : [];
        $comune = strtoupper((string) ($this->option('comune') ?: $prima['spMunicipality'] ?? ($this->input->isInteractive() ? $this->ask('Codice catastale del comune (per esempio H501)') : '')));
        $provincia = strtoupper((string) ($this->option('provincia') ?: $prima['spProvince'] ?? ($this->input->isInteractive() ? $this->ask('Sigla della provincia') : '')));
        if (! preg_match('/^[A-Z]\d{3}$/', $comune) || ! preg_match('/^[A-Z]{2}$/', $provincia)) {
            $this->error('Indica --comune (per esempio H501) e --provincia (per esempio RM).');

            return self::FAILURE;
        }
        $i->installa($versione, $comune, $provincia, $this->line(...));
        $this->info("Versione $versione pronta.");
        if (! $aggiorna) {
            $this->line('Ora il sottodominio '.$i::indirizzo().' deve aprire la cartella '.$i::cartella('www').'.');
            $this->line('Poi invia i metadati ad AgID e al Ministero dell\'Interno: SPID '.$i::indirizzo().'/spid/module.php/saml/sp/metadata.php/spid e CIE '.$i::indirizzo().'/spid/module.php/saml/sp/metadata.php/cie');
        }

        return self::SUCCESS;
    }

    private function metadati(IdentitaPropria $i): int
    {
        if (! $i->installata()) {
            $this->error('SPID e CIE non sono installati qui.');

            return self::FAILURE;
        }
        $i->metadati();
        $this->info('Elenco dei gestori aggiornato.');

        return self::SUCCESS;
    }

    private function cns(Cns $cns): int
    {
        $this->info($cns->aggiornaAutorita().' certificatori scritti in '.storage_path('app/private/'.$cns::AUTORITA).'.');

        return self::SUCCESS;
    }

    /** Ogni settimana: gestori e certificatori aggiornati; per una nuova versione avvisa, o la installa se la scuola lo ha scelto. */
    private function controlla(IdentitaPropria $i, Cns $cns): int
    {
        $esito = self::SUCCESS;
        if ($cns->attiva()) {
            rescue(fn () => $this->cns($cns), function () use (&$esito) {
                $esito = self::FAILURE;
            });
        }
        if (! $i->attiva()) {
            return $esito;
        }
        rescue(fn () => $this->metadati($i), function () use (&$esito) {
            $esito = self::FAILURE;
        });
        $i->ultima(true);
        if (! $i->daAggiornare()) {
            return $esito;
        }
        $testo = 'Dal server esegui: php artisan registro:identita aggiorna';
        $titolo = "SPID e CIE: è uscita la versione {$i->ultima()}";
        if (impostazione('spid_propria_auto') === '1') {
            try {
                $this->installa($i, true);
                [$titolo, $testo] = ["SPID e CIE aggiornati alla versione {$i->versione()}", 'Prova un accesso per sicurezza.'];
            } catch (Throwable $e) {
                report($e);
                [$titolo, $testo] = ['SPID e CIE: aggiornamento non riuscito', 'Resta in uso la versione di prima. Serve un controllo sul server.'];
                $esito = self::FAILURE;
            }
        }
        app(Notifiche::class)->invia(User::where('attivo', true)->where('ruolo', 'dirigente')->get(), 'accesso', $titolo, $testo, route('impostazioni.accessi'));

        return $esito;
    }
}
