<?php

namespace App\Services\Giornalino;

use Illuminate\Support\Str;

/** Giochi del giornalino: cruciverba, parole nascoste e sudoku, creati qui senza servizi esterni. */
class Giochi
{
    /** Solo lettere maiuscole senza accenti, come nelle caselle. */
    public static function lettere(string $parola): string
    {
        return (string) preg_replace('/[^A-Z]/', '', strtoupper(Str::ascii($parola)));
    }

    // --- Cruciverba

    /**
     * Incrocia le parole provando molti ordini diversi e tiene lo schema con più parole, poi il più raccolto.
     *
     * @param  list<array{p: string, d: string}>  $righe
     * @return array{schema: ?array, fuori: list<string>}
     */
    public static function cruciverba(array $righe): array
    {
        $parole = [];
        foreach ($righe as $r) {
            $p = self::lettere($r['p']);
            if (strlen($p) >= 2 && strlen($p) <= 20) {
                $parole[$p] ??= $r['d'];
            }
        }
        if (count($parole) < 2) {
            return ['schema' => null, 'fuori' => []];
        }
        $migliore = null;
        $fine = microtime(true) + 1.5;
        for ($giro = 0; $giro < 80 && microtime(true) < $fine; $giro++) {
            $ordine = array_keys($parole);
            usort($ordine, fn ($a, $b) => strlen($b) + ($giro ? random_int(0, 5) : 0) <=> strlen($a) + ($giro ? random_int(0, 5) : 0));
            $s = self::incrocia($ordine);
            $punti = count($s['messe']) * 1000 + $s['incroci'] * 12 - $s['l'] * $s['h'] - abs($s['l'] - $s['h']) * 4;
            if ($migliore === null || $punti > $migliore[0]) {
                $migliore = [$punti, $s];
            }
        }
        $s = $migliore[1];
        if (count($s['messe']) < 2) {
            return ['schema' => null, 'fuori' => array_keys($parole)];
        }
        // Le definizioni si numerano leggendo le caselle da sinistra a destra, riga per riga.
        usort($s['messe'], fn ($a, $b) => [$a['y'], $a['x'], $a['v']] <=> [$b['y'], $b['x'], $b['v']]);
        $numeri = [];
        foreach ($s['messe'] as &$m) {
            $m['n'] = $numeri["{$m['x']},{$m['y']}"] ??= count($numeri) + 1;
            $m['d'] = $parole[$m['p']];
        }

        return ['schema' => ['l' => $s['l'], 'h' => $s['h'], 'parole' => $s['messe']], 'fuori' => array_values(array_diff(array_keys($parole), array_column($s['messe'], 'p')))];
    }

    private static function incrocia(array $parole): array
    {
        $griglia = [];
        $dove = []; // lettera => caselle
        $messe = [];
        $incroci = 0;
        $metti = function (string $p, int $x, int $y, int $v) use (&$griglia, &$dove, &$messe): void {
            foreach (str_split($p) as $i => $c) {
                $k = ($x + ($v ? 0 : $i)).','.($y + ($v ? $i : 0));
                if (! isset($griglia[$k])) {
                    $griglia[$k] = $c;
                    $dove[$c][] = $k;
                }
            }
            $messe[] = ['p' => $p, 'x' => $x, 'y' => $y, 'v' => $v];
        };
        $metti(array_shift($parole), 0, 0, 0);
        // Le parole che non trovano posto si riprovano quando lo schema è cresciuto.
        for ($passata = 0; $passata < 3 && $parole; $passata++) {
            $restano = [];
            foreach ($parole as $p) {
                $scelta = null;
                [$minX, $maxX, $minY, $maxY] = self::lati($griglia);
                foreach (str_split($p) as $i => $c) {
                    foreach ($dove[$c] ?? [] as $k) {
                        [$gx, $gy] = array_map('intval', explode(',', $k));
                        foreach ([0, 1] as $v) {
                            $x = $gx - ($v ? 0 : $i);
                            $y = $gy - ($v ? $i : 0);
                            $n = self::entra($griglia, $p, $x, $y, $v);
                            if ($n < 1) {
                                continue;
                            }
                            $l = max($maxX, $x + ($v ? 0 : strlen($p) - 1)) - min($minX, $x) + 1;
                            $h = max($maxY, $y + ($v ? strlen($p) - 1 : 0)) - min($minY, $y) + 1;
                            if ($l > 22 || $h > 22) {
                                continue;
                            }
                            $punti = $n * 20 - $l * $h / 4 - abs($l - $h);
                            if ($scelta === null || $punti > $scelta[0]) {
                                $scelta = [$punti, $x, $y, $v, $n];
                            }
                        }
                    }
                }
                if ($scelta) {
                    $metti($p, $scelta[1], $scelta[2], $scelta[3]);
                    $incroci += $scelta[4];
                } else {
                    $restano[] = $p;
                }
            }
            $parole = $restano;
        }
        [$minX, $maxX, $minY, $maxY] = self::lati($griglia);
        foreach ($messe as &$m) {
            $m['x'] -= $minX;
            $m['y'] -= $minY;
        }

        return ['messe' => $messe, 'incroci' => $incroci, 'l' => $maxX - $minX + 1, 'h' => $maxY - $minY + 1];
    }

    /** @return array{int, int, int, int} */
    private static function lati(array $griglia): array
    {
        $x = $y = [];
        foreach (array_keys($griglia) as $k) {
            [$x[], $y[]] = array_map('intval', explode(',', $k));
        }

        return [min($x), max($x), min($y), max($y)];
    }

    /** Quante lettere incrocia, oppure 0 se tocca di fianco un'altra parola o una lettera non coincide. */
    private static function entra(array $g, string $p, int $x, int $y, int $v): int
    {
        $n = strlen($p);
        $c = fn (int $i, int $lato = 0) => $g[($x + ($v ? $lato : $i)).','.($y + ($v ? $i : $lato))] ?? null;
        if ($c(-1) !== null || $c($n) !== null) {
            return 0;
        }
        $incroci = 0;
        for ($i = 0; $i < $n; $i++) {
            $qui = $c($i);
            if ($qui === $p[$i]) {
                $incroci++;
            } elseif ($qui !== null || $c($i, -1) !== null || $c($i, 1) !== null) {
                return 0;
            }
        }

        return $incroci < $n ? $incroci : 0;
    }

    // --- Parole nascoste

    /** @return array{schema: ?array, fuori: list<string>} */
    public static function parole(array $righe): array
    {
        $parole = array_values(array_unique(array_filter(array_map(fn ($r) => self::lettere($r['p']), $righe), fn ($p) => strlen($p) >= 3 && strlen($p) <= 16)));
        if (! $parole) {
            return ['schema' => null, 'fuori' => []];
        }
        usort($parole, fn ($a, $b) => strlen($b) <=> strlen($a));
        $lato = min(20, max(10, strlen($parole[0]) + 1, (int) ceil(sqrt(array_sum(array_map('strlen', $parole)) * 2.2))));
        $g = array_fill(0, $lato, array_fill(0, $lato, null));
        $posti = $fuori = [];
        foreach ($parole as $p) {
            $n = strlen($p);
            $messa = false;
            for ($i = 0; $i < 400 && ! $messa; $i++) {
                [$dx, $dy] = [[1, 0], [0, 1], [1, 1], [1, -1]][random_int(0, 3)];
                $x = random_int(0, $lato - 1);
                $y = random_int(0, $lato - 1);
                $fx = $x + $dx * ($n - 1);
                $fy = $y + $dy * ($n - 1);
                if ($fx >= $lato || $fy >= $lato || $fy < 0) {
                    continue;
                }
                for ($k = 0; $k < $n && in_array($g[$y + $dy * $k][$x + $dx * $k], [null, $p[$k]], true); $k++);
                if ($k === $n) {
                    for ($k = 0; $k < $n; $k++) {
                        $g[$y + $dy * $k][$x + $dx * $k] = $p[$k];
                    }
                    $posti[] = [$x, $y, $fx, $fy];
                    $messa = true;
                }
            }
            if (! $messa) {
                $fuori[] = $p;
            }
        }
        $lettere = 'AAAABCDEEEEFGHIIIILMNNOOOOPQRRSSTTUUVZ';
        $righe = array_map(fn ($r) => implode('', array_map(fn ($c) => $c ?? $lettere[random_int(0, strlen($lettere) - 1)], $r)), $g);
        $messe = array_values(array_diff($parole, $fuori));
        sort($messe);

        return ['schema' => $messe ? ['g' => $righe, 'parole' => $messe, 'posti' => $posti] : null, 'fuori' => $fuori];
    }

    // --- Sudoku

    /** Schema con una sola soluzione. @return array{schema: array, fuori: list<string>} */
    public static function sudoku(string $livello = 'facile'): array
    {
        $gruppi = function (): array {
            $r = [];
            $b = [0, 1, 2];
            shuffle($b);
            foreach ($b as $k) {
                $t = [0, 1, 2];
                shuffle($t);
                array_push($r, ...array_map(fn ($i) => $k * 3 + $i, $t));
            }

            return $r;
        };
        $cifre = range(1, 9);
        shuffle($cifre);
        [$righe, $colonne] = [$gruppi(), $gruppi()];
        $s = [];
        foreach ($righe as $r) {
            foreach ($colonne as $c) {
                $s[] = $cifre[($r * 3 + intdiv($r, 3) + $c) % 9];
            }
        }
        $g = $s;
        $da = range(0, 80);
        shuffle($da);
        $togli = ['facile' => 40, 'medio' => 47, 'difficile' => 53][$livello] ?? 40;
        $fine = microtime(true) + 1.5;
        foreach ($da as $i) {
            if ($togli === 0 || microtime(true) > $fine) {
                break;
            }
            $prima = $g[$i];
            $g[$i] = 0;
            $prova = $g;
            self::soluzioni($prova, 2) === 1 ? $togli-- : $g[$i] = $prima;
        }

        return ['schema' => ['g' => strtr(implode('', $g), '0', '.'), 's' => implode('', $s)], 'fuori' => []];
    }

    /** Conta le soluzioni, fermandosi a $massimo. */
    public static function soluzioni(array &$g, int $massimo): int
    {
        $scelta = $libere = null;
        foreach ($g as $i => $v) {
            if ($v) {
                continue;
            }
            $usate = [];
            [$r, $c] = [intdiv($i, 9), $i % 9];
            for ($k = 0; $k < 9; $k++) {
                $usate[$g[$r * 9 + $k]] = $usate[$g[$k * 9 + $c]] = $usate[$g[(intdiv($r, 3) * 3 + intdiv($k, 3)) * 9 + intdiv($c, 3) * 3 + $k % 3]] = true;
            }
            $possibili = array_filter(range(1, 9), fn ($n) => ! isset($usate[$n]));
            if ($libere === null || count($possibili) < count($libere)) {
                [$scelta, $libere] = [$i, $possibili];
                if (count($possibili) < 2) {
                    break;
                }
            }
        }
        if ($scelta === null) {
            return 1;
        }
        $n = 0;
        foreach ($libere as $v) {
            $g[$scelta] = $v;
            $n += self::soluzioni($g, $massimo - $n);
            if ($n >= $massimo) {
                break;
            }
        }
        $g[$scelta] = 0;

        return $n;
    }

    // --- Controllo di uno schema che torna dal browser

    public static function schema(string $tipo, array $s): ?array
    {
        $intero = fn ($v, int $max) => is_numeric($v) ? max(0, min($max, (int) $v)) : 0;
        $parola = fn ($v) => is_string($v) ? substr(self::lettere($v), 0, 24) : '';
        $elenco = fn ($v) => is_array($v) ? array_slice(array_values($v), 0, 40) : [];
        if ($tipo === 'sudoku') {
            return is_string($s['g'] ?? null) && is_string($s['s'] ?? null) && preg_match('/^[1-9.]{81}$/D', $s['g']) && preg_match('/^[1-9]{81}$/D', $s['s']) ? ['g' => $s['g'], 's' => $s['s']] : null;
        }
        if ($tipo === 'parole') {
            $g = array_values(array_filter(array_map($parola, $elenco($s['g'] ?? null))));
            $n = count($g);

            return $n && array_filter($g, fn ($r) => strlen($r) !== $n) === [] ? ['g' => $g, 'parole' => array_values(array_filter(array_map($parola, $elenco($s['parole'] ?? null)))), 'posti' => array_map(fn ($p) => array_pad(array_map(fn ($v) => $intero($v, $n - 1), array_slice((array) $p, 0, 4)), 4, 0), $elenco($s['posti'] ?? null))] : null;
        }
        $l = $intero($s['l'] ?? 0, 24);
        $h = $intero($s['h'] ?? 0, 24);
        $parole = [];
        foreach ($elenco($s['parole'] ?? null) as $p) {
            $r = is_array($p) ? ['p' => $parola($p['p'] ?? ''), 'x' => $intero($p['x'] ?? 0, 24), 'y' => $intero($p['y'] ?? 0, 24), 'v' => (int) (bool) ($p['v'] ?? 0), 'n' => $intero($p['n'] ?? 0, 99), 'd' => mb_substr(Caratteri::pulito(is_string($p['d'] ?? null) ? $p['d'] : ''), 0, 200)] : null;
            if ($r && $r['p'] !== '' && $l >= $r['x'] + ($r['v'] ? 1 : strlen($r['p'])) && $h >= $r['y'] + ($r['v'] ? strlen($r['p']) : 1)) {
                $parole[] = $r;
            }
        }

        return $parole ? ['l' => $l, 'h' => $h, 'parole' => $parole] : null;
    }
}
