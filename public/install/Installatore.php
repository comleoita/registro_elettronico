<?php

/**
 * Funzioni della procedura guidata. Non usa Laravel: deve funzionare anche se mancano le librerie.
 * Chi installa dimostra di avere accesso al server leggendo un codice scritto in una cartella non pubblica.
 */
class Installatore
{
    public const PHP = '8.4.1';

    private const ESTENSIONI = ['ctype', 'curl', 'dom', 'fileinfo', 'filter', 'gd', 'hash', 'iconv', 'mbstring', 'openssl', 'pdo', 'session', 'simplexml', 'tokenizer', 'xml', 'xmlreader', 'xmlwriter', 'zip', 'zlib'];

    public function __construct(private string $radice, private string $cartella) {}

    private function fileCodice(): string
    {
        return $this->radice.'/storage/app/codice-installazione.txt';
    }

    /** Configurato e senza una procedura in corso: da qui non si può più fare nulla. */
    public function finita(): bool
    {
        return $this->chiave() !== '' && ! is_file($this->fileCodice());
    }

    private function chiave(): string
    {
        $env = is_file($this->radice.'/.env') ? (string) file_get_contents($this->radice.'/.env') : '';

        return preg_match('/^\s*APP_KEY\s*=\s*"?([^"\s#]+)/m', $env, $m) ? $m[1] : (string) getenv('APP_KEY');
    }

    /** Vero se il codice esiste o si è potuto scrivere. */
    public function preparaCodice(): bool
    {
        if (is_file($this->fileCodice())) {
            return true;
        }
        $c = implode('-', str_split(strtoupper(bin2hex(random_bytes(10))), 5));

        return is_dir(dirname($this->fileCodice())) && @file_put_contents($this->fileCodice(), $c."\n", LOCK_EX) !== false;
    }

    public function codiceGiusto(string $scritto): bool
    {
        $vero = is_file($this->fileCodice()) ? trim((string) file_get_contents($this->fileCodice())) : '';

        return strlen($vero) >= 20 && hash_equals($vero, strtoupper(trim($scritto)));
    }

    /** Prova di aver letto il codice, da tenere nel cookie al posto del codice. */
    public function lasciapassare(): string
    {
        return hash_hmac('sha256', 'installazione', trim((string) @file_get_contents($this->fileCodice())));
    }

    /** @return list<array{nome: string, ok: bool, aiuto: string, obbligatorio: bool}> */
    public function requisiti(): array
    {
        $r = [['nome' => 'PHP '.self::PHP.' o successivo', 'ok' => version_compare(PHP_VERSION, self::PHP, '>='), 'aiuto' => 'Sul server c\'è la versione '.PHP_VERSION.'.', 'obbligatorio' => true]];
        $mancano = array_values(array_filter(self::ESTENSIONI, fn ($e) => ! extension_loaded($e)));
        $r[] = ['nome' => 'Estensioni di PHP', 'ok' => ! $mancano, 'aiuto' => 'Da attivare: '.implode(', ', $mancano).'.', 'obbligatorio' => true];
        $r[] = ['nome' => 'Un database: SQLite oppure MySQL/MariaDB', 'ok' => extension_loaded('pdo_sqlite') || extension_loaded('pdo_mysql'), 'aiuto' => 'Attivare pdo_sqlite o pdo_mysql.', 'obbligatorio' => true];
        $r[] = ['nome' => 'Librerie del programma', 'ok' => is_file($this->radice.'/vendor/autoload.php'), 'aiuto' => 'Nella cartella del programma eseguire: composer install --no-dev', 'obbligatorio' => true];
        foreach (['storage', 'storage/app', 'storage/framework', 'storage/logs', 'bootstrap/cache', 'database'] as $c) {
            if (! is_dir("{$this->radice}/$c") || ! is_writable("{$this->radice}/$c")) {
                $r[] = ['nome' => "Cartella $c", 'ok' => false, 'aiuto' => 'Il server web deve poterci scrivere.', 'obbligatorio' => true];
            }
        }
        $env = $this->radice.'/.env';
        $r[] = ['nome' => 'File di configurazione .env', 'ok' => is_file($env) ? is_writable($env) : is_writable($this->radice), 'aiuto' => 'Il server web deve poterlo scrivere durante l\'installazione.', 'obbligatorio' => true];
        $r[] = ['nome' => 'Cancellazione automatica di questa procedura', 'ok' => is_writable($this->cartella) && is_writable(dirname($this->cartella)), 'aiuto' => 'Il server web non può cancellare public/install: alla fine andrà tolta a mano.', 'obbligatorio' => false];

        return $r;
    }

    public function pronto(): bool
    {
        return ! array_filter($this->requisiti(), fn ($r) => $r['obbligatorio'] && ! $r['ok']);
    }

    /** Prova la connessione; null se va bene, altrimenti il motivo. */
    public function provaDatabase(array $d): ?string
    {
        try {
            if ($d['tipo'] === 'sqlite') {
                if (! extension_loaded('pdo_sqlite')) {
                    return 'Manca l\'estensione pdo_sqlite.';
                }
                $pdo = new PDO('sqlite:'.$this->radice.'/database/database.sqlite', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                $tabelle = $pdo->query("select name from sqlite_master where type = 'table' and name not like 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
            } else {
                if (! extension_loaded('pdo_mysql')) {
                    return 'Manca l\'estensione pdo_mysql.';
                }
                if (! preg_match('/^[A-Za-z0-9._:-]+$/', $d['host']) || ! preg_match('/^[A-Za-z0-9_$-]+$/', $d['nome'])) {
                    return 'Il nome del server o del database contiene caratteri non validi.';
                }
                $pdo = new PDO("mysql:host={$d['host']};port=".(int) $d['porta'].";dbname={$d['nome']};charset=utf8mb4", $d['utente'], $d['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8]);
                $tabelle = $pdo->query('show tables')->fetchAll(PDO::FETCH_COLUMN);
            }
        } catch (PDOException $e) {
            return 'Connessione non riuscita: '.$e->getMessage();
        }
        if ($tabelle && ! in_array('migrations', $tabelle, true)) {
            return 'Il database contiene già tabelle di un altro programma: serve un database vuoto.';
        }
        if (in_array('users', $tabelle, true) && $pdo->query("select count(*) from users where ruolo = 'dirigente'")->fetchColumn() > 0) {
            return 'In questo database c\'è già un registro installato. Per usarlo, ripristina il file .env originale: senza la sua chiave i dati cifrati non si leggono.';
        }

        return null;
    }

    /** Scrive .env partendo da .env.example. Mantiene la chiave già generata, se la procedura riprende da metà. */
    public function scriviConfigurazione(array $d, string $indirizzo): void
    {
        $chiave = $this->chiave() ?: 'base64:'.base64_encode(random_bytes(32));
        $valori = ['APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'APP_KEY' => $chiave, 'APP_URL' => rtrim($indirizzo, '/'), 'LOG_LEVEL' => 'warning', 'DB_CONNECTION' => $d['tipo']];
        if (str_starts_with($indirizzo, 'https://')) {
            $valori['SESSION_SECURE_COOKIE'] = 'true';
        }
        if ($d['tipo'] !== 'sqlite') {
            $valori += ['DB_HOST' => $d['host'], 'DB_PORT' => (string) (int) $d['porta'], 'DB_DATABASE' => $d['nome'], 'DB_USERNAME' => $d['utente'], 'DB_PASSWORD' => $d['password']];
        }
        $testo = (string) file_get_contents($this->radice.'/.env.example');
        foreach ($valori as $k => $v) {
            if (preg_match('/[\r\n\0]/', $v)) {
                throw new RuntimeException('I dati non possono contenere a capo.');
            }
            $riga = $k.'="'.addcslashes($v, '\\"$').'"';
            $testo = preg_replace_callback("/^#?\s*$k=.*$/m", fn () => $riga, $testo, 1, $n);
            $testo .= $n ? '' : "$riga\n";
        }
        if (@file_put_contents($this->radice.'/.env', $testo, LOCK_EX) === false) {
            throw new RuntimeException('Il file .env non si può scrivere.');
        }
        @chmod($this->radice.'/.env', 0640);
        // Una configurazione in memoria avrebbe la precedenza su .env.
        foreach (['config.php', 'routes-v7.php', 'events.php'] as $f) {
            @unlink($this->radice.'/bootstrap/cache/'.$f);
        }
    }

    /** Toglie il codice e la cartella della procedura. Falso se restano file da cancellare a mano. */
    public function cancella(): bool
    {
        @unlink($this->fileCodice());
        // Solo i file di questa procedura, senza seguire collegamenti.
        foreach (['Installatore.php', 'index.php', 'installa.js'] as $f) {
            @unlink($this->cartella.'/'.$f);
        }

        return @rmdir($this->cartella) || ! is_dir($this->cartella);
    }
}
