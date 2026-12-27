<?php

namespace App\Services;

use App\Models\Impostazione;
use App\Support\Collegamento;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * SPID e CIE senza passare dal Ministero, con la libreria pubblica italia/spid-cie-php installata sul server della scuola.
 *
 * La libreria sta in una cartella propria e risponde da un sottodominio dedicato (per esempio accesso.scuola.edu.it):
 * si aggiorna senza toccare il registro e un suo difetto non dà accesso alle pagine del registro.
 * Le due parti si parlano solo con una risposta firmata dal certificato della scuola.
 */
class IdentitaPropria
{
    public const DEPOSITO = 'italia/spid-cie-php';

    public const CLIENT = 'registro';

    private const MINUTI = 15;

    public static function cartella(string $file = ''): string
    {
        return rtrim((string) config('registro.identita.cartella'), '/\\').($file === '' ? '' : '/'.$file);
    }

    public static function indirizzo(): string
    {
        return rtrim((string) impostazione('spid_propria_indirizzo'), '/');
    }

    public function installata(): bool
    {
        return is_file(self::cartella('spid-php-proxy.json')) && is_file(self::cartella('cert/spid-sp.crt'));
    }

    public function attiva(): bool
    {
        return impostazione('spid_modo') === 'propria' && impostazione('spid_attivo') === '1' && self::indirizzo() !== '' && $this->installata();
    }

    public static function ritorno(string $chi): string
    {
        return Collegamento::verso('accesso.identita', $chi);
    }

    /** Avvia l'accesso: con SPID si sceglie il gestore nella pagina della libreria, con CIE si va subito al Ministero dell'Interno. */
    public function avvia(string $chi, Request $request): string
    {
        $stato = Str::random(40);
        $request->session()->put("accesso.identita.$chi", ['stato' => $stato, 'dal' => now()->getTimestamp()]);
        $q = ['client_id' => self::CLIENT, 'redirect_uri' => self::ritorno($chi), 'state' => $stato];

        return self::indirizzo().($chi === 'cie' ? '/proxy.php?'.http_build_query(['action' => 'login', 'idp' => 'CIE'] + $q) : '/proxy-home.php?'.http_build_query($q));
    }

    /** La risposta arriva con un modulo inviato da un altro indirizzo, senza la sessione: si tiene da parte per un minuto. */
    public function ricevi(string $chi, Request $request): string
    {
        $codice = Str::random(60);
        [$data, $stato] = [$request->input('data'), $request->input('state')];
        if (is_string($data) && is_string($stato) && strlen($data) < 20000 && strlen($stato) < 100) {
            Cache::put('identita.'.hash('sha256', $codice), ['chi' => $chi, 'data' => $data, 'state' => $stato], now()->addMinute());
        }

        return Collegamento::verso('accesso.ritorno', $chi).'?'.http_build_query(['codice' => $codice]);
    }

    /** @return string codice fiscale firmato dalla libreria */
    public function codiceFiscale(string $chi, Request $request): string
    {
        $attesa = $request->session()->pull("accesso.identita.$chi"); // Vale per un solo tentativo.
        $codice = $request->query('codice');
        $r = is_string($codice) ? Cache::pull('identita.'.hash('sha256', $codice)) : null;
        if (! $attesa || ! $r || $r['chi'] !== $chi || $attesa['dal'] < now()->subMinutes(self::MINUTI)->getTimestamp() || ! hash_equals($attesa['stato'], $r['state'])) {
            throw new RuntimeException('Richiesta di accesso scaduta o non riconosciuta.');
        }
        $certificato = @file_get_contents(self::cartella($chi === 'cie' ? 'cert/cie-sp.crt' : 'cert/spid-sp.crt'));
        if (! $certificato) {
            throw new RuntimeException('Certificato della scuola mancante.');
        }
        JWT::$timestamp = now()->getTimestamp();
        JWT::$leeway = 30;
        try {
            $d = json_decode(json_encode(JWT::decode($r['data'], new Key($certificato, 'RS256'))), true);
        } catch (Throwable $e) {
            throw new RuntimeException('Identità non valida: '.class_basename($e).'.');
        } finally {
            JWT::$timestamp = null;
        }
        $cf = $d['data']['fiscalNumber'] ?? null;
        if (($d['aud'] ?? null) !== self::ritorno($chi) || ($d['iss'] ?? null) !== parse_url(self::indirizzo(), PHP_URL_HOST) || ! isset($d['exp']) || ! is_string($cf) || $cf === '') {
            throw new RuntimeException('Identità non valida: destinatario, emittente o codice fiscale.');
        }

        return $cf;
    }

    // --- Installazione e aggiornamenti, solo dalla riga di comando

    public function versione(): ?string
    {
        return is_file($f = self::cartella('versione.txt')) ? trim((string) file_get_contents($f)) : null;
    }

    /** Ultima versione pubblicata, chiesta al massimo una volta al giorno. */
    public function ultima(bool $ora = false): ?string
    {
        if ($ora) {
            Cache::forget('identita.ultima');
        }

        return Cache::remember('identita.ultima', now()->addDay(), function () {
            $r = rescue(fn () => Http::timeout(10)->acceptJson()->get('https://api.github.com/repos/'.self::DEPOSITO.'/releases/latest'), null, false);
            $v = $r?->successful() ? $r->json('tag_name') : null;

            return is_string($v) && preg_match('/^[\w.-]{1,40}$/', $v) ? $v : null;
        });
    }

    public function daAggiornare(): bool
    {
        return $this->installata() && ($u = $this->ultima()) && $this->versione() && version_compare(ltrim($u, 'v'), ltrim($this->versione(), 'v'), '>');
    }

    /** @return list<string> ciò che manca per installare */
    public function requisiti(): array
    {
        $manca = [];
        foreach (['curl', 'xml', 'mbstring', 'gmp', 'zip', 'openssl'] as $e) {
            if (! extension_loaded($e)) {
                $manca[] = "l'estensione PHP $e";
            }
        }
        foreach (['git', 'composer', 'openssl'] as $p) {
            $r = Process::timeout(20)->run($p === 'openssl' ? 'openssl version' : "$p --version");
            if (! $r->successful()) {
                $manca[] = "il programma $p";
            }
        }
        foreach (['istituto_nome' => 'il nome della scuola', 'protocollo_ipa' => 'il codice IPA', 'istituto_cf' => 'il codice fiscale', 'istituto_email' => 'l\'email', 'istituto_telefono' => 'il telefono', 'istituto_comune' => 'il comune'] as $k => $n) {
            if (! impostazione($k)) {
                $manca[] = "$n nei dati dell'istituto";
            }
        }
        if (! str_starts_with(self::indirizzo(), 'https://')) {
            $manca[] = 'l\'indirizzo https:// dedicato, da scrivere in Accessi e sicurezza';
        }

        return $manca;
    }

    /**
     * Scarica la versione indicata e la configura con i dati della scuola, senza domande.
     * Se qualcosa va storto torna quella di prima, con gli stessi certificati.
     */
    public function installa(string $versione, string $belfiore, string $provincia, callable $di): void
    {
        $qui = self::cartella();
        $prima = $qui.'-precedente';
        $config = is_file("$qui/spid-php-setup.json") ? json_decode((string) file_get_contents("$qui/spid-php-setup.json"), true) : [];
        if (is_dir($prima)) {
            $this->elimina($prima);
        }
        if (is_dir($qui) && ! @rename($qui, $prima)) {
            throw new RuntimeException("Non riesco a spostare $qui: controlla che nessun programma la stia usando.");
        }
        try {
            $di("Scarico la versione $versione.");
            $this->esegui(['git', '-c', 'advice.detachedHead=false', 'clone', '--quiet', '--depth', '1', '--branch', $versione, 'https://github.com/'.self::DEPOSITO.'.git', $qui], dirname($qui));
            foreach (['cert', 'log'] as $d) {
                @mkdir("$qui/$d", 0750);
            }
            foreach (glob("$prima/cert/*") ?: [] as $f) {
                copy($f, "$qui/cert/".basename($f)); // I gestori conoscono la scuola da questi certificati: non cambiano con l'aggiornamento.
            }
            file_put_contents("$qui/spid-php-setup.json", json_encode($this->configurazione($belfiore, $provincia, $config ?? []), JSON_THROW_ON_ERROR));
            @chmod("$qui/spid-php-setup.json", 0640);
            $di('Installo le librerie: possono servire alcuni minuti.');
            $this->esegui(['composer', 'install', '--no-interaction', '--no-dev', '--no-progress'], $qui, 1200);
            $this->sistema($qui);
            if (! $this->installata() || ! is_file("$qui/www/proxy.php")) {
                throw new RuntimeException('La libreria non ha completato la configurazione.');
            }
            file_put_contents("$qui/versione.txt", $versione);
        } catch (Throwable $e) {
            if (is_dir($prima)) {
                $this->elimina($qui);
                rename($prima, $qui);
                $di('È tornata in uso la versione di prima.');
            }
            throw $e;
        }
    }

    /** Rilegge l'elenco dei gestori SPID e i loro certificati. */
    public function metadati(): void
    {
        $this->esegui(['composer', 'update-metadata', '--no-interaction'], self::cartella(), 300);
        Impostazione::scrivi('spid_propria_metadati', now()->format('Y-m-d H:i:s'));
    }

    private function esegui(array $comando, string $dove, int $secondi = 300): void
    {
        $r = Process::path($dove)->timeout($secondi)->env(['COMPOSER_ALLOW_SUPERUSER' => '1'])->run($comando);
        if (! $r->successful()) {
            throw new RuntimeException($comando[0].' non è riuscito: '.Str::limit(trim($r->errorOutput() ?: $r->output()), 1500));
        }
    }

    /** Tutte le risposte che l'installazione della libreria chiederebbe a voce. */
    private function configurazione(string $belfiore, string $provincia, array $prima): array
    {
        $testo = fn (string $k) => str_replace(["'", '\\', "\n", "\r"], ['’', '', ' ', ' '], (string) impostazione($k));
        $qui = str_replace('\\', '/', self::cartella());
        $telefono = preg_replace('/[^\d+]/', '', (string) impostazione('istituto_telefono'));
        $scuola = ['spOrganizationCode' => $testo('protocollo_ipa'), 'spOrganizationFiscalCode' => $testo('istituto_cf')];

        return [
            'installDir' => $qui, 'wwwDir' => "$qui/www", 'loggingHandler' => 'file', 'loggingDir' => 'log/', 'logFile' => 'simplesamlphp.log', 'serviceName' => 'spid', 'storeType' => 'phpsession',
            'acsCustomLocation' => '', 'sloCustomLocation' => '', 'entityID' => self::indirizzo(), 'spDomain' => parse_url(self::indirizzo(), PHP_URL_HOST),
            'spName' => $testo('istituto_nome'), 'spDescription' => 'Registro elettronico', 'spOrganizationName' => $testo('istituto_nome'), 'spCertOrganizationName' => $testo('istituto_nome'), 'spOrganizationDisplayName' => $testo('istituto_nome'),
            'spOrganizationURL' => Collegamento::assoluto('/'), 'spIsPublicAdministration' => true, 'spOrganizationCodeType' => 'IPACode', 'spOrganizationIdentifier' => 'PA:IT-'.$scuola['spOrganizationCode'], 'spOrganizationNace2Code' => '85.31',
            'spCountryName' => 'IT', 'spLocalityName' => $testo('istituto_comune'), 'spMunicipality' => $belfiore, 'spProvince' => $provincia, 'spOrganizationEmailAddress' => $testo('istituto_email'), 'spOrganizationTelephoneNumber' => str_starts_with($telefono, '+') ? $telefono : "+39$telefono",
            // Si chiede solo ciò che serve a riconoscere l'utente.
            'acsIndex' => 0, 'addSPID' => true, 'addEIDAS' => false, 'addCIE' => true, 'attr' => ["'fiscalNumber'"],
            'addDemoIDP' => false, 'addDemoValidatorIDP' => false, 'addLocalTestIDP' => '', 'addValidatorIDP' => true, 'addExamples' => false, 'addProxyExample' => true,
            'proxyConfig' => ['clients' => [self::CLIENT => self::client()], 'signProxyResponse' => true, 'encryptProxyResponse' => false],
            'adminPassword' => $prima['adminPassword'] ?? Str::random(32), 'secretsalt' => $prima['secretsalt'] ?? bin2hex(random_bytes(16)),
        ] + $scuola;
    }

    /** "Sign" è indispensabile: con il valore predefinito della libreria la risposta non sarebbe firmata. */
    private static function client(): array
    {
        return ['name' => 'Registro elettronico', 'logo' => '/assets/img/logo.png', 'client_id' => self::CLIENT, 'client_secret' => '', 'level' => 2, 'atcs_index' => 0, 'handler' => 'Sign', 'tokenExpTime' => 120, 'response_attributes_prefix' => '', 'redirect_uri' => [self::ritorno('spid'), self::ritorno('cie')]];
    }

    /** Passa alla produzione e toglie le pagine di esempio, che non servono e mostrerebbero dati personali. */
    private function sistema(string $qui): void
    {
        $f = "$qui/spid-php-proxy.json";
        $c = json_decode((string) @file_get_contents($f), true);
        if (! is_array($c)) {
            throw new RuntimeException('Manca la configurazione del collegamento con il registro.');
        }
        $c = ['production' => true, 'clients' => [self::CLIENT => self::client()], 'signProxyResponse' => true, 'encryptProxyResponse' => false] + $c;
        file_put_contents($f, json_encode($c, JSON_THROW_ON_ERROR));
        foreach (['proxy-sample.php', 'proxy-login.php', 'login.php'] as $x) {
            @unlink("$qui/www/$x");
        }
    }

    private function elimina(string $cartella): void
    {
        // Solo cartelle di questa libreria: il percorso viene dalla configurazione, non da chi usa il registro.
        if (is_dir($cartella) && (is_file("$cartella/setup/Setup.php") || count(scandir($cartella)) <= 2 || is_dir("$cartella/.git"))) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($cartella, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f) {
                @chmod($f->getPathname(), 0700);
                $f->isDir() && ! $f->isLink() ? @rmdir($f->getPathname()) : (@unlink($f->getPathname()) || @rmdir($f->getPathname()));
            }
            @rmdir($cartella);
        }
    }
}
