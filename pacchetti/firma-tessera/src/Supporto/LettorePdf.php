<?php

namespace FirmaTessera\Supporto;

use RuntimeException;

/**
 * Legge quel poco di un PDF che serve per aggiungere una firma in fondo, senza riscriverlo.
 * I valori restano testo, identico a quello del file: i dizionari diventano elenchi "nome => testo del valore".
 */
class LettorePdf
{
    private const SPAZI = "\0\t\n\f\r ";

    private const LIMITE = 64 * 1024 * 1024; // dati compressi, una volta aperti

    private const OGGETTI = 500000;

    /** @var array<int, array{0: string, 1: int, 2: int}> oggetto => [n, posizione, generazione] | [s, contenitore, indice] | [f, 0, 0] */
    private array $indice = [];

    /** @var array<string, string> */
    public readonly array $coda;

    /** Posizione dell'ultimo indice. */
    public readonly int $ultimo;

    /** L'ultimo indice è compresso (PDF 1.5 e successivi): anche l'aggiunta deve averlo così. */
    public readonly bool $compresso;

    /** @var array<int, array<int, string>> */
    private array $contenitori = [];

    public function __construct(public readonly string $pdf)
    {
        if (! preg_match_all('/startxref\s+(\d+)\s+%%EOF/', $pdf, $m)) {
            throw new RuntimeException('PDF senza indice.');
        }
        $this->ultimo = $da = (int) end($m[1]);
        $coda = $compresso = null;
        $visti = [];
        while ($da !== null) {
            if (isset($visti[$da]) || count($visti) > 500) {
                throw new RuntimeException('Indice del PDF non riconosciuto.');
            }
            $visti[$da] = true;
            [$d, $c] = $this->sezione($da);
            $coda ??= $d;
            $compresso ??= $c;
            if (isset($d['Encrypt'])) {
                throw new RuntimeException('PDF protetto.');
            }
            $da = isset($d['Prev']) ? (int) $d['Prev'] : null;
        }
        $this->coda = $coda;
        $this->compresso = $compresso;
    }

    /** Primo numero di oggetto libero. */
    public function libero(): int
    {
        return max((int) ($this->coda['Size'] ?? 1), max([0, ...array_keys($this->indice)]) + 1);
    }

    public function generazione(int $n): int
    {
        return $this->indice[$n][0] === 'n' ? $this->indice[$n][2] : 0;
    }

    // --- Indice

    /** @return array{0: array<string, string>, 1: bool} */
    private function sezione(int $da): array
    {
        $p = $this->salta($this->pdf, $da);
        if (substr($this->pdf, $p, 4) !== 'xref') {
            return [$this->indiceCompresso($p), true];
        }
        $p += 4;
        $liberi = [];
        while (preg_match('/\G\s*(\d+)\s+(\d+)\s*(?=\d{10} |trailer|\d+\s+\d+\s)/', $this->pdf, $m, 0, $p)) {
            $p += strlen($m[0]);
            for ($n = (int) $m[1], $fine = $n + (int) $m[2]; $n < $fine; $n++) {
                if (! preg_match('/\G\s*(\d{10}) (\d{5}) ([nf])/', $this->pdf, $r, 0, $p)) {
                    throw new RuntimeException('Indice del PDF non riconosciuto.');
                }
                $p += strlen($r[0]);
                $r[3] === 'n' ? $this->indice[$n] ??= ['n', (int) $r[1], (int) $r[2]] : $liberi[] = $n;
            }
        }
        if (! preg_match('/\G\s*trailer\s*/', $this->pdf, $m, 0, $p)) {
            throw new RuntimeException('Indice del PDF non riconosciuto.');
        }
        $d = self::dizionario($this->valore($this->pdf, $p + strlen($m[0])));
        // File scritti per i programmi vecchi e nuovi insieme: ciò che qui risulta libero può essere nell'altro indice.
        if (isset($d['XRefStm'])) {
            $this->indiceCompresso($this->salta($this->pdf, (int) $d['XRefStm']));
        }
        foreach ($liberi as $n) {
            $this->indice[$n] ??= ['f', 0, 0];
        }

        return [$d, false];
    }

    /** @return array<string, string> */
    private function indiceCompresso(int $p): array
    {
        [$d, $dati] = $this->flusso($p);
        if (($d['Type'] ?? '') !== '/XRef' || ! isset($d['W'], $d['Size'])) {
            throw new RuntimeException('Indice del PDF non riconosciuto.');
        }
        $w = array_map(intval(...), self::elenco($d['W']));
        $gruppi = isset($d['Index']) ? array_map(intval(...), self::elenco($d['Index'])) : [0, (int) $d['Size']];
        $riga = array_sum($w);
        if (count($w) !== 3 || min($w) < 0 || max($w) > 7 || $riga < 1 || count($gruppi) % 2) {
            throw new RuntimeException('Indice del PDF non riconosciuto.');
        }
        $q = 0;
        foreach (array_chunk($gruppi, 2) as [$n, $quanti]) {
            for (; $quanti-- > 0 && $q + $riga <= strlen($dati); $n++, $q += $riga) {
                if (count($this->indice) >= self::OGGETTI) {
                    throw new RuntimeException('Il PDF ha troppi oggetti.');
                }
                $c = [];
                for ($i = 0, $x = $q; $i < 3; $x += $w[$i++]) {
                    $c[] = $w[$i] ? (int) hexdec(bin2hex(substr($dati, $x, $w[$i]))) : null;
                }
                $this->indice[$n] ??= match ($c[0] ?? 1) {
                    1 => ['n', $c[1] ?? 0, $c[2] ?? 0], 2 => ['s', $c[1] ?? 0, $c[2] ?? 0], default => ['f', 0, 0]
                };
            }
        }

        return $d;
    }

    // --- Oggetti

    /** Testo di un oggetto; per i flussi solo il dizionario. */
    public function oggetto(int $n): string
    {
        [$tipo, $dove] = $this->indice[$n] ?? ['f', 0];
        if ($tipo === 's') {
            return $this->contenitore($dove)[$n] ?? throw new RuntimeException('Oggetto del PDF mancante.');
        }
        if ($tipo !== 'n' || ! preg_match('/\G\s*'.$n.'\s+\d+\s+obj/', $this->pdf, $m, 0, $dove)) {
            throw new RuntimeException('Oggetto del PDF mancante.');
        }

        return $this->valore($this->pdf, $dove + strlen($m[0]));
    }

    /** Segue i riferimenti fino al valore vero. */
    public function risolvi(string $valore): string
    {
        for ($i = 0; $i < 20; $i++) {
            if (($n = self::riferimento($valore)) === null) {
                return $valore;
            }
            $valore = $this->oggetto($n);
        }
        throw new RuntimeException('Riferimenti del PDF senza fine.');
    }

    /** @return array<int, string> oggetti chiusi dentro un flusso compresso */
    private function contenitore(int $n): array
    {
        if (isset($this->contenitori[$n])) {
            return $this->contenitori[$n];
        }
        if (($this->indice[$n][0] ?? '') !== 'n') {
            throw new RuntimeException('Oggetto del PDF mancante.');
        }
        [$d, $dati] = $this->flusso($this->indice[$n][1]);
        if (($d['Type'] ?? '') !== '/ObjStm') {
            throw new RuntimeException('Oggetto del PDF non riconosciuto.');
        }
        $primo = (int) $this->risolvi($d['First'] ?? '0');
        preg_match_all('/(\d+)\s+(\d+)/', substr($dati, 0, $primo), $m, PREG_SET_ORDER);
        $r = [];
        foreach ($m as [, $id, $dove]) {
            $r[(int) $id] = $this->valore($dati, $primo + (int) $dove);
        }

        return $this->contenitori[$n] = $r;
    }

    /** @return array{0: array<string, string>, 1: string} dizionario e dati aperti */
    private function flusso(int $p): array
    {
        if (! preg_match('/\G\s*\d+\s+\d+\s+obj\s*/', $this->pdf, $m, 0, $p)) {
            throw new RuntimeException('Oggetto del PDF non riconosciuto.');
        }
        $p += strlen($m[0]);
        $testo = $this->valore($this->pdf, $p);
        $d = self::dizionario($testo);
        if (! preg_match('/\G\s*stream\r?\n/', $this->pdf, $m, 0, $p + strlen($testo)) || ! isset($d['Length'])) {
            throw new RuntimeException('Oggetto del PDF non riconosciuto.');
        }
        $dati = substr($this->pdf, $p + strlen($testo) + strlen($m[0]), (int) $this->risolvi($d['Length']));
        $filtro = $this->primo($d['Filter'] ?? 'null');
        if ($filtro === 'null') {
            return [$d, $dati];
        }
        $dati = $filtro === '/FlateDecode' ? @gzuncompress($dati, self::LIMITE) : false;
        if ($dati === false) {
            throw new RuntimeException('Compressione del PDF non prevista.');
        }
        $modi = $this->primo($d['DecodeParms'] ?? 'null');

        return [$d, $modi === 'null' ? $dati : $this->ricostruisci($dati, self::dizionario($modi))];
    }

    /** Un filtro può essere scritto da solo o in un elenco di uno. */
    private function primo(string $valore): string
    {
        $v = $this->risolvi($valore);
        if (! str_starts_with($v, '[')) {
            return $v;
        }
        $e = self::elenco($v);
        if (count($e) > 1) {
            throw new RuntimeException('Compressione del PDF non prevista.');
        }

        return $e ? $this->risolvi($e[0]) : 'null';
    }

    /** Toglie i "predittori" PNG, usati quasi sempre negli indici compressi. */
    private function ricostruisci(string $dati, array $modi): string
    {
        $tipo = (int) ($modi['Predictor'] ?? 1);
        if ($tipo === 1) {
            return $dati;
        }
        $lungo = (int) ($modi['Columns'] ?? 1);
        if ($tipo < 10 || (int) ($modi['Colors'] ?? 1) !== 1 || (int) ($modi['BitsPerComponent'] ?? 8) !== 8 || $lungo < 1) {
            throw new RuntimeException('Compressione del PDF non prevista.');
        }
        $sopra = array_fill(0, $lungo, 0);
        $r = '';
        foreach (str_split($dati, $lungo + 1) as $riga) {
            if (strlen($riga) < 2) {
                break;
            }
            $modo = ord($riga[0]);
            $ora = $sopra;
            for ($i = 0; $i < $lungo && $i + 1 < strlen($riga); $i++) {
                $a = $i ? $ora[$i - 1] : 0;
                $b = $sopra[$i];
                $c = $i ? $sopra[$i - 1] : 0;
                $prima = match ($modo) {
                    0 => 0, 1 => $a, 2 => $b, 3 => intdiv($a + $b, 2), 4 => self::paeth($a, $b, $c),
                    default => throw new RuntimeException('Compressione del PDF non prevista.')
                };
                $ora[$i] = (ord($riga[$i + 1]) + $prima) & 255;
            }
            $r .= pack('C*', ...$ora);
            $sopra = $ora;
        }

        return $r;
    }

    private static function paeth(int $a, int $b, int $c): int
    {
        [$pa, $pb, $pc] = [abs($b - $c), abs($a - $c), abs($a + $b - 2 * $c)];

        return $pa <= $pb && $pa <= $pc ? $a : ($pb <= $pc ? $b : $c);
    }

    // --- Valori

    public static function riferimento(string $valore): ?int
    {
        return preg_match('/^(\d+)\s+\d+\s+R$/', $valore, $m) ? (int) $m[1] : null;
    }

    /** @return array<string, string> */
    public static function dizionario(string $testo): array
    {
        if (! str_starts_with($testo, '<<')) {
            throw new RuntimeException('Dizionario del PDF non riconosciuto.');
        }
        $r = [];
        for ($p = self::salta($testo, 2); substr($testo, $p, 2) !== '>>'; $p = self::salta($testo, $p)) {
            $nome = self::valore($testo, $p);
            if ($nome[0] !== '/') {
                throw new RuntimeException('Dizionario del PDF non riconosciuto.');
            }
            $p = self::salta($testo, $p + strlen($nome));
            $r[substr($nome, 1)] = $v = self::valore($testo, $p);
            $p += strlen($v);
        }

        return $r;
    }

    /** @return list<string> */
    public static function elenco(string $testo): array
    {
        if (! str_starts_with($testo, '[')) {
            throw new RuntimeException('Elenco del PDF non riconosciuto.');
        }
        $r = [];
        for ($p = self::salta($testo, 1); ($testo[$p] ?? '') !== ']'; $p = self::salta($testo, $p)) {
            $r[] = $v = self::valore($testo, $p);
            $p += strlen($v);
        }

        return $r;
    }

    /** @param array<string, string> $d */
    public static function scrivi(array $d): string
    {
        return '<<'.implode("\n", array_map(fn ($k, $v) => "/$k $v", array_keys($d), $d)).'>>';
    }

    private static function salta(string $b, int $p): int
    {
        $p += strspn($b, self::SPAZI, $p);
        while (($b[$p] ?? '') === '%') {
            $p += strcspn($b, "\r\n", $p);
            $p += strspn($b, self::SPAZI, $p);
        }

        return $p;
    }

    /** Testo del valore che comincia in questa posizione. */
    private static function valore(string $b, int $p): string
    {
        $da = self::salta($b, $p);

        return substr($b, $da, self::fine($b, $da, 0) - $da);
    }

    private static function fine(string $b, int $p, int $livello): int
    {
        $c = $b[$p] ?? '';
        if ($c === '' || $livello > 100) {
            throw new RuntimeException('Il PDF finisce prima del previsto.');
        }
        if ($c === '(') {
            for ($aperte = 0; $p < strlen($b); $p++) {
                $p += strcspn($b, '()\\', $p);
                $x = $b[$p] ?? '';
                if ($x === '\\') {
                    $p++;
                } elseif ($x === '(') {
                    $aperte++;
                } elseif ($x === ')' && --$aperte === 0) {
                    return $p + 1;
                }
            }
            throw new RuntimeException('Il PDF finisce prima del previsto.');
        }
        $dizionario = substr($b, $p, 2) === '<<';
        if ($c === '<' && ! $dizionario) {
            return (strpos($b, '>', $p) ?: throw new RuntimeException('Il PDF finisce prima del previsto.')) + 1;
        }
        if ($c === '[' || $dizionario) {
            $chiude = $dizionario ? '>>' : ']';
            for ($p = self::salta($b, $p + strlen($chiude)); substr($b, $p, strlen($chiude)) !== $chiude; $p = self::salta($b, $p)) {
                $p = self::fine($b, $p, $livello + 1);
            }

            return $p + strlen($chiude);
        }
        if (preg_match('/\G\d+\s+\d+\s+R(?![^\s\/<>\[\]()%])/', $b, $m, 0, $p)) {
            return $p + strlen($m[0]);
        }
        $n = strcspn($b, self::SPAZI.'/<>[]()%', $p + ($c === '/' ? 1 : 0)) + ($c === '/' ? 1 : 0);
        if ($n === 0) {
            throw new RuntimeException('Valore del PDF non riconosciuto.');
        }

        return $p + $n;
    }
}
