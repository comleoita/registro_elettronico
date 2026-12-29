<?php

namespace App\Services\Importazione;

use App\Services\Lamp\LettoreSql;
use Closure;
use Generator;
use Illuminate\Validation\ValidationException;
use PDO;
use PDOException;

/**
 * Copia provvisoria delle tabelle di un altro registro che servono, presa da un file SQL o dal database MySQL.
 * Le altre tabelle e le colonne non elencate (password, documenti) non si leggono affatto.
 */
abstract class Archivio
{
    /** Tabelle e colonne lette, senza il prefisso. */
    public const TABELLE = [];

    /** Senza queste il file non è del registro scelto. */
    protected const INDISPENSABILI = [];

    /** Parte del nome che precede ogni tabella, dopo l'eventuale prefisso scelto nell'installazione. */
    protected const MARCA = '';

    protected const NON_TROVATI = '';

    private PDO $db;

    /** @var array<string, \PDOStatement> */
    private array $pronte = [];

    /** @var array<string, array<string, true>> tabelle trovate per ogni prefisso */
    private array $prefissi = [];

    public function __construct(string $percorso)
    {
        if (! is_dir(dirname($percorso))) {
            mkdir(dirname($percorso), 0700, true);
        }
        $this->db = new PDO("sqlite:$percorso", options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    }

    public function daFile(string $file, ?string $prefisso): void
    {
        $this->riempi(fn (Closure $serve, Closure $riga) => (new LettoreSql($file))->leggi($serve, $riga), $prefisso);
    }

    /** @param array{host: string, porta: int, database: string, utente: string, password: ?string} $d */
    public function daDatabase(array $d, ?string $prefisso): void
    {
        try {
            $mysql = new PDO("mysql:host={$d['host']};port={$d['porta']};dbname={$d['database']};charset=utf8mb4", $d['utente'], $d['password'] ?? '', [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 10, PDO::ATTR_STRINGIFY_FETCHES => true,
            ]);
            $mysql->exec('SET SESSION TRANSACTION READ ONLY');
            $this->riempi(function (Closure $serve, Closure $riga) use ($mysql) {
                foreach ($mysql->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
                    if ($serve(strtolower($t))) {
                        $sue = static::TABELLE[$this->scomponi(strtolower($t))[1]];
                        $ci = array_map('strtolower', $mysql->query("SHOW COLUMNS FROM `$t`")->fetchAll(PDO::FETCH_COLUMN));
                        foreach ($mysql->query('SELECT '.implode(', ', array_map(fn ($c) => "`$c`", array_intersect($sue, $ci)))." FROM `$t`") as $r) {
                            $riga(strtolower($t), $r);
                        }
                    }
                }
            }, $prefisso);
        } catch (PDOException $e) {
            report($e);
            throw ValidationException::withMessages(['host' => match ((int) ($e->errorInfo[1] ?? $e->getCode())) {
                1045, 1044 => 'Il server rifiuta queste credenziali.', 1049 => 'Questo database non esiste sul server.', 2002, 2003, 2005 => 'Il server non risponde: controlla indirizzo e porta, e che accetti collegamenti da qui.',
                default => 'La lettura del database non è riuscita. Prova con il file SQL esportato.',
            }]);
        }
    }

    /** Separa il prefisso scelto nell'installazione dal nome della tabella. @return array{0: string, 1: string} */
    private function scomponi(string $tabella): array
    {
        return preg_match('/^([\w-]*?)'.static::MARCA.'(\w+)$/', $tabella, $m) ? [$m[1], $m[2]] : ['', ''];
    }

    private function riempi(Closure $fonte, ?string $prefisso): void
    {
        $this->db->beginTransaction();
        $fonte(function (string $t) {
            [$p, $nome] = $this->scomponi($t);
            if (isset(static::TABELLE[$nome])) {
                $this->prefissi[$p][$nome] = true;

                return true;
            }

            return false;
        }, function (string $t, array $riga) {
            $nome = $this->scomponi($t)[1];
            $q = $this->pronte[$t] ??= $this->prepara($t, static::TABELLE[$nome]);
            $q->execute(array_map(fn ($c) => $this->pulisci($riga[$c] ?? null), static::TABELLE[$nome]));
        });
        $buoni = array_keys(array_filter($this->prefissi, fn ($t) => ! array_diff_key(array_flip(static::INDISPENSABILI), $t)));
        if ($prefisso !== null && $prefisso !== '') {
            $buoni = array_values(array_intersect($buoni, [strtolower(preg_replace('/'.static::MARCA.'$/i', '', $prefisso))]));
        }
        if (count($buoni) !== 1) {
            throw ValidationException::withMessages(['prefisso' => $buoni
                ? 'Ci sono più scuole o più anni: scrivi il prefisso di quello da importare. Trovati: '.implode(', ', array_map(fn ($p) => $p === '' ? '(nessuno)' : $p, $buoni)).'.'
                : static::NON_TROVATI]);
        }
        foreach (static::TABELLE as $nome => $colonne) {
            $t = $buoni[0].static::MARCA.$nome;
            isset($this->pronte[$t]) ? $this->db->exec("ALTER TABLE \"$t\" RENAME TO \"$nome\"") : $this->crea($nome, $colonne);
        }
        $this->db->commit();
        $this->pronte = [];
    }

    private function crea(string $tabella, array $colonne): void
    {
        $this->db->exec("CREATE TABLE \"$tabella\" (".implode(', ', array_map(fn ($c) => "\"$c\" TEXT", $colonne)).')');
    }

    private function prepara(string $tabella, array $colonne): \PDOStatement
    {
        $this->crea($tabella, $colonne);

        return $this->db->prepare("INSERT INTO \"$tabella\" VALUES (".implode(', ', array_fill(0, count($colonne), '?')).')');
    }

    private function pulisci(?string $v): ?string
    {
        if ($v === null || str_starts_with($v, '0000-00-00')) {
            return null;
        }
        $v = trim(str_replace("\0", '', mb_check_encoding($v, 'UTF-8') ? $v : mb_convert_encoding($v, 'UTF-8', 'Windows-1252')));

        return $v === '' ? null : $v;
    }

    /** @return Generator<int, array<string, ?string>> */
    public function righe(string $tabella, string $ordine = 'rowid', string $dove = '1'): Generator
    {
        foreach ($this->db->query("SELECT * FROM \"$tabella\" WHERE $dove ORDER BY $ordine") as $r) {
            yield $r;
        }
    }

    /** Interrogazione sull'archivio provvisorio, per unire tabelle grandi senza tenerle in memoria. */
    public function cerca(string $sql): \PDOStatement
    {
        return $this->db->query($sql);
    }

    public function conta(string $tabella, string $dove = '1'): int
    {
        return (int) $this->db->query("SELECT count(*) FROM \"$tabella\" WHERE $dove")->fetchColumn();
    }

    public function estremo(string $tabella, string $colonna, string $funzione = 'max'): ?string
    {
        return $this->db->query("SELECT $funzione($colonna) FROM \"$tabella\" WHERE $colonna LIKE '20__-__-__'")->fetchColumn() ?: null;
    }
}
