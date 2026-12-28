<?php

namespace App\Services\Lamp;

use RuntimeException;

/**
 * Legge un file SQL esportato da MySQL (mysqldump, phpMyAdmin o copia di LAMPSchool), anche compresso con gzip.
 * Le istruzioni non si eseguono: si prendono solo le righe delle tabelle richieste, senza caricare tutto in memoria.
 */
class LettoreSql
{
    private const BLOCCO = 262144;

    private const FUGHE = ['n' => "\n", 'r' => "\r", 't' => "\t", '0' => "\0", 'Z' => "\x1A", 'b' => "\x08"];

    /** @var resource */
    private $file;

    private string $buf = '';

    private int $pos = 0;

    private bool $finito = false;

    /** @var array<string, list<string>> colonne delle tabelle nell'ordine del file */
    private array $colonne = [];

    public function __construct(string $percorso)
    {
        $this->file = @gzopen($percorso, 'rb') ?: throw new RuntimeException('Il file non si apre.');
    }

    /**
     * @param  callable(string): bool  $serve  dice se una tabella interessa
     * @param  callable(string, array<string, ?string>): void  $riga
     */
    public function leggi(callable $serve, callable $riga): void
    {
        while (($t = $this->token()) !== null) {
            $parola = $t[0] === 'p' ? strtoupper($t[1]) : '';
            if ($parola === 'CREATE') {
                $this->crea();
            } elseif ($parola === 'INSERT' || $parola === 'REPLACE') {
                $this->inserisci($serve, $riga);
            } elseif ($t !== ['s', ';']) {
                $this->salta();
            }
        }
        gzclose($this->file);
    }

    private function crea(): void
    {
        $t = $this->token();
        if ($t === null || strtoupper($t[1]) !== 'TABLE') {
            $this->salta($t);

            return;
        }
        [$tabella, $t] = $this->nome();
        if ($t !== ['s', '(']) {
            $this->salta($t);

            return;
        }
        $colonne = [];
        $livello = 1;
        $inizio = true;
        while ($livello > 0 && ($t = $this->token(false)) !== null) {
            if ($inizio && in_array($t[0], ['p', 'n'], true) && ($t[0] === 'n' || ! in_array(strtoupper($t[1]), ['PRIMARY', 'KEY', 'UNIQUE', 'INDEX', 'CONSTRAINT', 'FULLTEXT', 'SPATIAL', 'FOREIGN', 'CHECK'], true))) {
                $colonne[] = strtolower($t[1]);
            }
            $inizio = $livello === 1 && $t === ['s', ','];
            $livello += $t === ['s', '('] ? 1 : ($t === ['s', ')'] ? -1 : 0);
        }
        $this->colonne[$tabella] = $colonne;
        $this->salta();
    }

    private function inserisci(callable $serve, callable $riga): void
    {
        [$tabella, $t] = $this->nome();
        if (! $serve($tabella)) {
            $this->salta($t);

            return;
        }
        $colonne = [];
        if ($t === ['s', '(']) {
            while (($t = $this->token()) !== null && $t !== ['s', ')']) {
                if ($t[0] !== 's') {
                    $colonne[] = strtolower($t[1]);
                }
            }
            $t = $this->token();
        }
        $colonne = $colonne ?: ($this->colonne[$tabella] ?? []);
        if ($t === null || ! in_array(strtoupper($t[1]), ['VALUES', 'VALUE'], true) || ! $colonne) {
            $this->salta($t);

            return;
        }
        while (($t = $this->token()) !== null && $t !== ['s', ';']) {
            if ($t === ['s', ',']) {
                continue;
            }
            if ($t !== ['s', '(']) {
                // ON DUPLICATE KEY e simili: le righe sono finite.
                $this->salta($t);

                return;
            }
            $valori = [];
            $v = null;
            $livello = 1;
            while (($t = $this->token()) !== null) {
                if ($t === ['s', ')'] && --$livello === 0) {
                    $valori[] = $v;
                    break;
                }
                if ($t === ['s', '(']) {
                    $livello++;
                } elseif ($t === ['s', ','] && $livello === 1) {
                    $valori[] = $v;
                    $v = null;
                } elseif ($t[0] === 't') {
                    $v = $t[1];
                } elseif ($t[0] === 'p' && strtoupper($t[1]) !== 'NULL' && $t[1][0] !== '_') {
                    $v = $t[1];
                }
            }
            if (count($valori) === count($colonne)) {
                $riga($tabella, array_combine($colonne, $valori));
            }
        }
    }

    /** Nome della tabella dopo TABLE o INTO, senza il database. @return array{0: string, 1: ?array} */
    private function nome(): array
    {
        do {
            $t = $this->token();
        } while ($t !== null && $t[0] === 'p' && in_array(strtoupper($t[1]), ['IF', 'NOT', 'EXISTS', 'INTO', 'IGNORE', 'LOW_PRIORITY', 'DELAYED', 'HIGH_PRIORITY'], true));
        $nome = $t[1] ?? '';
        $t = $this->token();
        if ($t !== null && $t[0] === 'p' && $t[1][0] === '.') {
            $nome = $t[1] === '.' ? ($this->token()[1] ?? '') : substr($t[1], 1);
            $t = $this->token();
        }
        $nome = str_contains($nome, '.') ? substr(strrchr($nome, '.'), 1) : $nome;

        return [strtolower($nome), $t];
    }

    private function salta(?array $ultimo = null): void
    {
        while ($ultimo !== ['s', ';'] && ($ultimo = $this->token(false)) !== null);
    }

    /** @return array{0: string, 1: string}|null p parola, n nome fra apici inversi, t testo, s segno */
    private function token(bool $tieni = true): ?array
    {
        while (true) {
            if (! $this->pronti(3) && $this->pos >= strlen($this->buf)) {
                return null;
            }
            $spazi = strspn($this->buf, " \t\r\n\u{FEFF}", $this->pos);
            if ($spazi) {
                $this->pos += $spazi;

                continue;
            }
            $c = $this->buf[$this->pos];
            $due = substr($this->buf, $this->pos, 2);
            if ($c === '#' || ($due === '--' && ctype_space(substr($this->buf, $this->pos + 2, 1) ?: ' '))) {
                $this->fino("\n");

                continue;
            }
            if ($due === '/*') {
                $this->pos += 2;
                do {
                    $this->fino('*');
                } while ($this->pronti(1) && $this->buf[$this->pos] !== '/');
                $this->pos++;

                continue;
            }
            break;
        }
        if (str_contains('(),;', $c)) {
            $this->pos++;

            return ['s', $c];
        }
        if ($c === "'" || $c === '"' || $c === '`') {
            $this->pos++;

            return [$c === '`' ? 'n' : 't', $this->testo($c, $tieni || $c === '`')];
        }
        $parola = '';
        do {
            $n = strcspn($this->buf, " \t\r\n(),;'\"`", $this->pos);
            $parola .= substr($this->buf, $this->pos, $n);
            $this->pos += $n;
        } while ($this->pos >= strlen($this->buf) && $this->pronti(1));

        return ['p', $parola];
    }

    private function testo(string $apice, bool $tieni): string
    {
        $testo = '';
        while ($this->pronti(1)) {
            $n = strcspn($this->buf, $apice.'\\', $this->pos);
            if ($tieni) {
                $testo .= substr($this->buf, $this->pos, $n);
            }
            $this->pos += $n;
            if ($this->pos >= strlen($this->buf)) {
                continue;
            }
            $this->pronti(2);
            $c = $this->buf[$this->pos];
            $dopo = $this->buf[$this->pos + 1] ?? '';
            if ($c === '\\' && $apice !== '`') {
                $testo .= $tieni ? (self::FUGHE[$dopo] ?? $dopo) : '';
                $this->pos += 2;
            } elseif ($c === $apice && $dopo !== $apice) {
                $this->pos++;

                return $testo;
            } else {
                $testo .= $tieni ? $c : '';
                $this->pos += $c === $apice ? 2 : 1;
            }
        }

        return $testo;
    }

    /** Si porta subito dopo il segno indicato. */
    private function fino(string $segno): void
    {
        while ($this->pronti(1)) {
            $p = strpos($this->buf, $segno, $this->pos);
            if ($p !== false) {
                $this->pos = $p + 1;

                return;
            }
            $this->pos = strlen($this->buf);
        }
    }

    /** Vero se restano almeno $n caratteri, dopo averne letti altri se servono. */
    private function pronti(int $n): bool
    {
        while (strlen($this->buf) - $this->pos < $n && ! $this->finito) {
            $altri = gzread($this->file, self::BLOCCO);
            if ($altri === false || $altri === '') {
                $this->finito = true;
            } else {
                $this->buf = substr($this->buf, $this->pos).$altri;
                $this->pos = 0;
            }
        }

        return strlen($this->buf) - $this->pos >= $n;
    }
}
