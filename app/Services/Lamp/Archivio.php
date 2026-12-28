<?php

namespace App\Services\Lamp;

use Closure;
use Generator;
use Illuminate\Validation\ValidationException;
use PDO;
use PDOException;

/** Copia provvisoria delle tabelle di LAMPSchool che servono, presa da un file SQL o dal database MySQL. */
class Archivio
{
    /** Tabelle e colonne lette. Le password e i documenti restano fuori. */
    public const TABELLE = [
        'parametri' => ['parametro', 'valore'],
        'comuni' => ['idcomune', 'denominazione'],
        'classi' => ['idclasse', 'anno', 'sezione', 'specializzazione', 'oresett', 'idcoordinatore'],
        'materie' => ['idmateria', 'denominazione', 'sigla', 'media', 'progrpag'],
        'docenti' => ['iddocente', 'cognome', 'nome', 'datanascita', 'telefono', 'telcel', 'email', 'idutente', 'sostegno'],
        'utenti' => ['idutente', 'tipo'],
        'alunni' => ['idalunno', 'cognome', 'nome', 'datanascita', 'sesso', 'codfiscale', 'certificato', 'idcomnasc', 'indirizzo', 'idcomres', 'telefono', 'telcel', 'email', 'idclasse', 'autentrata', 'autuscita', 'idtutore'],
        'tutori' => ['idtutore', 'cognome', 'nome', 'datanascita', 'telefono', 'telcel', 'email', 'tipo', 'idalunno'],
        'cambiamenticlasse' => ['idcambiamentoclasse', 'idalunno', 'idclasse', 'datafine'],
        'cattnosupp' => ['iddocente', 'idmateria', 'idclasse', 'idalunno'],
        'lezioni' => ['idlezione', 'idclasse', 'datalezione', 'iddocente', 'idmateria', 'numeroore', 'orainizio', 'argomenti', 'attivita'],
        'firme' => ['idlezione', 'iddocente'],
        'valutazioniintermedie' => ['idvalint', 'idalunno', 'idmateria', 'iddocente', 'idclasse', 'tipo', 'data', 'voto', 'giudizio'],
        'assenze' => ['idalunno', 'data', 'giustifica', 'datagiustifica'],
        'ritardi' => ['idalunno', 'data', 'oraentrata', 'numeroore', 'giustifica', 'datagiustifica'],
        'usciteanticipate' => ['idalunno', 'data', 'orauscita', 'numeroore', 'giustifica', 'datagiustifica'],
        'notealunno' => ['idnotaalunno', 'idclasse', 'data', 'iddocente', 'testo', 'provvedimenti'],
        'noteindalu' => ['idnotaalunno', 'idalunno'],
        'noteclasse' => ['idnotaclasse', 'data', 'idclasse', 'iddocente', 'testo', 'provvedimenti'],
        'scrutini' => ['idscrutinio', 'idclasse', 'periodo', 'datascrutinio', 'stato', 'orainizioscrutinio', 'orafinescrutinio', 'luogoscrutinio'],
        'valutazionifinali' => ['idalunno', 'idmateria', 'votoscritto', 'votoorale', 'votopratico', 'votounico', 'assenze', 'periodo'],
        'giudizi' => ['idclasse', 'periodo', 'idalunno', 'giudizio'],
        'esiti' => ['idalunno', 'idclasse', 'esito', 'integrativo', 'credito'],
        'tipiesiti' => ['idtipoesito', 'descrizione', 'passaggio'],
    ];

    /** Senza queste il file non è di LAMPSchool. */
    private const INDISPENSABILI = ['parametri', 'classi', 'alunni', 'docenti', 'materie'];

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
                        $sue = self::TABELLE[$this->scomponi(strtolower($t))[1]];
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

    /** Separa il prefisso scelto nell'installazione di LAMPSchool dal nome della tabella. @return array{0: string, 1: string} */
    private function scomponi(string $tabella): array
    {
        return preg_match('/^([\w-]*?)tbl_(\w+)$/', $tabella, $m) ? [$m[1], $m[2]] : ['', ''];
    }

    private function riempi(Closure $fonte, ?string $prefisso): void
    {
        $this->db->beginTransaction();
        $fonte(function (string $t) {
            [$p, $nome] = $this->scomponi($t);
            if (isset(self::TABELLE[$nome])) {
                $this->prefissi[$p][$nome] = true;

                return true;
            }

            return false;
        }, function (string $t, array $riga) {
            $nome = $this->scomponi($t)[1];
            $q = $this->pronte[$t] ??= $this->prepara($t, self::TABELLE[$nome]);
            $q->execute(array_map(fn ($c) => $this->pulisci($riga[$c] ?? null), self::TABELLE[$nome]));
        });
        $buoni = array_keys(array_filter($this->prefissi, fn ($t) => ! array_diff_key(array_flip(self::INDISPENSABILI), $t)));
        if ($prefisso !== null && $prefisso !== '') {
            $buoni = array_values(array_intersect($buoni, [strtolower(preg_replace('/tbl_$/i', '', $prefisso))]));
        }
        if (count($buoni) !== 1) {
            throw ValidationException::withMessages(['prefisso' => $buoni
                ? 'Ci sono più scuole o più anni: scrivi il prefisso di quello da importare. Trovati: '.implode(', ', array_map(fn ($p) => $p === '' ? '(nessuno)' : $p, $buoni)).'.'
                : 'Qui non trovo i dati di LAMPSchool: mancano le tabelle di classi, alunni, docenti, materie o parametri.']);
        }
        foreach (self::TABELLE as $nome => $colonne) {
            $t = $buoni[0]."tbl_$nome";
            isset($this->pronte[$t]) ? $this->db->exec("ALTER TABLE \"$t\" RENAME TO \"$nome\"") : $this->crea($nome, $colonne);
        }
        $this->db->commit();
        $this->pronte = [];
    }

    private function crea(string $tabella, array $colonne): void
    {
        $this->db->exec("CREATE TABLE \"$tabella\" (".implode(', ', array_map(fn ($c) => "$c TEXT", $colonne)).')');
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
    public function righe(string $tabella, string $ordine = 'rowid'): Generator
    {
        foreach ($this->db->query("SELECT * FROM \"$tabella\" ORDER BY $ordine") as $r) {
            yield $r;
        }
    }

    /** @return array<string, mixed> parametri di LAMPSchool */
    public function parametri(): array
    {
        return array_column(iterator_to_array($this->righe('parametri'), false), 'valore', 'parametro');
    }

    public function conta(string $tabella): int
    {
        return (int) $this->db->query("SELECT count(*) FROM \"$tabella\"")->fetchColumn();
    }

    public function estremo(string $tabella, string $colonna, string $funzione = 'max'): ?string
    {
        return $this->db->query("SELECT $funzione($colonna) FROM \"$tabella\" WHERE $colonna LIKE '20__-__-__'")->fetchColumn() ?: null;
    }
}
