<?php

namespace App\Services\Giornalino;

use Illuminate\Support\Str;

/** Schemi dei giochi, creati qui senza servizi esterni. */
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

    private const VERSI = ['facili' => [[1, 0], [0, 1]], 'normali' => [[1, 0], [0, 1], [1, 1], [1, -1]], 'tutte' => [[1, 0], [0, 1], [1, 1], [1, -1], [-1, 0], [0, -1], [-1, -1], [-1, 1]]];

    /** Il lato 0 si adatta alle parole. @return array{schema: ?array, fuori: list<string>} */
    public static function parole(array $righe, int $lato = 0, string $direzioni = 'normali'): array
    {
        $parole = array_values(array_unique(array_filter(array_map(fn ($r) => self::lettere($r['p']), $righe), fn ($p) => strlen($p) >= 3 && strlen($p) <= 16)));
        if (! $parole) {
            return ['schema' => null, 'fuori' => []];
        }
        usort($parole, fn ($a, $b) => strlen($b) <=> strlen($a));
        $versi = self::VERSI[$direzioni] ?? self::VERSI['normali'];
        $lato = $lato ? max(6, min(20, $lato)) : min(20, max(10, strlen($parole[0]) + 1, (int) ceil(sqrt(array_sum(array_map('strlen', $parole)) * 2.2))));
        $g = array_fill(0, $lato, array_fill(0, $lato, null));
        $posti = $fuori = [];
        foreach ($parole as $p) {
            $n = strlen($p);
            $messa = false;
            for ($i = 0; $i < 400 && ! $messa; $i++) {
                [$dx, $dy] = $versi[random_int(0, count($versi) - 1)];
                $x = random_int(0, $lato - 1);
                $y = random_int(0, $lato - 1);
                $fx = $x + $dx * ($n - 1);
                $fy = $y + $dy * ($n - 1);
                if ($fx >= $lato || $fy >= $lato || $fx < 0 || $fy < 0) {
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

    /**
     * Schema con una sola soluzione, 9x9 oppure 6x6. Con $segni usa quelle lettere al posto dei numeri.
     *
     * @return array{schema: ?array, fuori: list<string>}
     */
    public static function sudoku(string $livello = 'facile', int $lato = 9, string $segni = ''): array
    {
        $lato = $lato === 6 ? 6 : 9;
        $alto = intdiv($lato, 3); // righe di un riquadro, sempre largo 3
        if ($segni !== '' && ! self::segni($segni, $lato)) {
            return ['schema' => null, 'fuori' => []];
        }
        $gruppi = function (int $quanti, int $grandi): array {
            $r = [];
            $b = range(0, $quanti - 1);
            shuffle($b);
            foreach ($b as $k) {
                $t = range(0, $grandi - 1);
                shuffle($t);
                array_push($r, ...array_map(fn ($i) => $k * $grandi + $i, $t));
            }

            return $r;
        };
        $cifre = range(1, $lato);
        shuffle($cifre);
        [$righe, $colonne] = [$gruppi(3, $alto), $gruppi($alto, 3)];
        $s = [];
        foreach ($righe as $r) {
            foreach ($colonne as $c) {
                $s[] = $cifre[($r * 3 + intdiv($r, $alto) + $c) % $lato];
            }
        }
        $g = $s;
        $da = range(0, $lato * $lato - 1);
        shuffle($da);
        $togli = ($lato === 9 ? ['facile' => 40, 'medio' => 47, 'difficile' => 53] : ['facile' => 16, 'medio' => 20, 'difficile' => 24])[$livello] ?? 16;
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

        return ['schema' => ['g' => strtr(implode('', $g), '0', '.'), 's' => implode('', $s)] + ($segni !== '' ? ['c' => mb_strtoupper($segni)] : []), 'fuori' => []];
    }

    private static function segni(string $segni, int $lato): bool
    {
        $c = mb_str_split(mb_strtoupper($segni));

        return count($c) === $lato && count(array_unique($c)) === $lato && preg_match('/^[\p{L}\p{N}+*#=?!&@]+$/u', $segni) === 1;
    }

    /** Conta le soluzioni, fermandosi a $massimo. */
    public static function soluzioni(array &$g, int $massimo): int
    {
        $lato = count($g) === 36 ? 6 : 9;
        $alto = intdiv($lato, 3);
        $scelta = $libere = null;
        foreach ($g as $i => $v) {
            if ($v) {
                continue;
            }
            $usate = [];
            [$r, $c] = [intdiv($i, $lato), $i % $lato];
            for ($k = 0; $k < $lato; $k++) {
                $usate[$g[$r * $lato + $k]] = $usate[$g[$k * $lato + $c]] = $usate[$g[(intdiv($r, $alto) * $alto + intdiv($k, 3)) * $lato + intdiv($c, 3) * 3 + $k % 3]] = true;
            }
            $possibili = array_filter(range(1, $lato), fn ($n) => ! isset($usate[$n]));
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

    // --- Tutte con una

    /**
     * Sceglie le sette lettere che lasciano fuori meno parole; quella al centro è in tutte.
     *
     * @return array{schema: ?array, fuori: list<string>}
     */
    public static function alveare(array $righe, string $centro = '', int $minime = 4): array
    {
        $tutte = array_values(array_unique(array_filter(array_map(fn ($r) => self::lettere($r['p']), $righe), fn ($p) => strlen($p) >= 2 && strlen($p) <= 24)));
        $lettere = fn (string $p) => count_chars($p, 3);
        $buone = array_filter($tutte, fn ($p) => strlen($p) >= $minime && strlen($lettere($p)) <= 7);
        $migliore = null;
        foreach (($c = self::lettere($centro)) !== '' ? [$c[0]] : range('A', 'Z') as $c) {
            $con = array_values(array_filter($buone, fn ($p) => str_contains($p, $c)));
            foreach ($con as $prima) {
                // Si parte dalle lettere di una parola e si aggiungono quelle che ne fanno entrare altre.
                $set = $lettere($prima);
                do {
                    $passo = null;
                    foreach ($con as $p) {
                        $unite = $lettere($set.$p);
                        if ($unite !== $set && strlen($unite) <= 7) {
                            $n = count(array_filter($con, fn ($x) => strspn($x, $unite) === strlen($x))) * 10 - strlen($unite);
                            if ($passo === null || $n > $passo[0]) {
                                $passo = [$n, $unite];
                            }
                        }
                    }
                    $set = $passo[1] ?? $set;
                } while ($passo);
                $messe = array_values(array_filter($con, fn ($x) => strspn($x, $set) === strlen($x)));
                if ($migliore === null || count($messe) > count($migliore[2])) {
                    $migliore = [$c, $set, $messe];
                }
            }
        }
        if (! $migliore) {
            return ['schema' => null, 'fuori' => $tutte];
        }
        [$c, $set, $messe] = $migliore;
        $altre = str_split(str_replace($c, '', $set) ?: 'A');
        foreach (str_split('AEIORSTNLCDMP') as $l) {
            if (count($altre) < 6 && $l !== $c && ! in_array($l, $altre, true)) {
                $altre[] = $l;
            }
        }
        shuffle($altre);
        sort($messe);

        return ['schema' => ['c' => $c, 'l' => implode('', array_slice($altre, 0, 6)), 'parole' => $messe], 'fuori' => array_values(array_diff($tutte, $messe))];
    }

    // --- Cruciverba dei numeri

    /**
     * Nove numeri diversi in un quadrato di operazioni, con una sola soluzione.
     *
     * @return array{schema: ?array, fuori: list<string>}
     */
    public static function crucinumero(string $livello = 'facile', string $operazioni = '+-'): array
    {
        $segni = str_split($operazioni);
        for ($giro = 0; $giro < 400; $giro++) {
            $n = range(1, 9);
            shuffle($n);
            $s = ['n' => $n, 'o' => [], 'v' => [], 'r' => [], 'c' => []];
            foreach ([0, 1, 2] as $k) {
                foreach (['o' => ['r', [$k * 3, $k * 3 + 1, $k * 3 + 2]], 'v' => ['c', [$k, $k + 3, $k + 6]]] as $dove => [$totale, $posti]) {
                    $prove = [];
                    foreach ($segni as $a) {
                        foreach ($segni as $b) {
                            if (($t = self::conto($n[$posti[0]], $a, $n[$posti[1]], $b, $n[$posti[2]])) !== null) {
                                $prove[] = [$a.$b, $t];
                            }
                        }
                    }
                    if (! $prove) {
                        continue 3;
                    }
                    [$s[$dove][$k], $s[$totale][$k]] = $prove[random_int(0, count($prove) - 1)];
                }
            }
            // Alcuni numeri sono già scritti: quanti ne chiede il livello, più quelli che servono perché la soluzione sia una.
            $posti = range(0, 8);
            shuffle($posti);
            $dati = array_slice($posti, 0, ['facile' => 4, 'medio' => 2, 'difficile' => 0][$livello] ?? 4);
            while (self::quadrati($s, $dati) > 1) {
                $dati[] = $posti[count($dati)];
            }
            sort($dati);

            return ['schema' => $s + ['g' => $dati], 'fuori' => []];
        }

        return ['schema' => null, 'fuori' => []];
    }

    /** Il risultato, nell'ordine in cui si legge; null se esce dai numeri interi positivi. */
    private static function conto(int $x, string $a, int $y, string $b, int $z): ?int
    {
        foreach ([[$a, $y], [$b, $z]] as [$segno, $n]) {
            $x = match ($segno) {
                '+' => $x + $n, '-' => $x - $n, 'x' => $x * $n, default => $x % $n ? -1 : intdiv($x, $n)
            };
            if ($x < 1) {
                return null;
            }
        }

        return $x;
    }

    /** Quante soluzioni ha il quadrato, fermandosi a due. */
    public static function quadrati(array $s, array $dati): int
    {
        $fissi = array_intersect_key($s['n'], array_flip($dati));
        $righe = [];
        foreach ([0, 1, 2] as $r) {
            for ($x = 1; $x <= 9; $x++) {
                for ($y = 1; $y <= 9; $y++) {
                    for ($z = 1; $z <= 9; $z++) {
                        if ($x !== $y && $y !== $z && $x !== $z && ($fissi[$r * 3] ?? $x) === $x && ($fissi[$r * 3 + 1] ?? $y) === $y && ($fissi[$r * 3 + 2] ?? $z) === $z && self::conto($x, $s['o'][$r][0], $y, $s['o'][$r][1], $z) === $s['r'][$r]) {
                            $righe[$r][] = [$x, $y, $z];
                        }
                    }
                }
            }
        }
        $n = 0;
        foreach ($righe[0] ?? [] as $a) {
            foreach ($righe[1] ?? [] as $b) {
                if (array_intersect($a, $b)) {
                    continue;
                }
                foreach ($righe[2] ?? [] as $c) {
                    if (array_intersect($c, $a) || array_intersect($c, $b)) {
                        continue;
                    }
                    foreach ([0, 1, 2] as $k) {
                        if (self::conto($a[$k], $s['v'][$k][0], $b[$k], $s['v'][$k][1], $c[$k]) !== $s['c'][$k]) {
                            continue 2;
                        }
                    }
                    if (++$n > 1) {
                        return $n;
                    }
                }
            }
        }

        return $n;
    }

    // --- Controllo di uno schema che torna dal browser

    public static function schema(string $tipo, array $s): ?array
    {
        $intero = fn ($v, int $max) => is_numeric($v) ? max(0, min($max, (int) $v)) : 0;
        $parola = fn ($v) => is_string($v) ? substr(self::lettere($v), 0, 24) : '';
        $elenco = fn ($v) => is_array($v) ? array_slice(array_values($v), 0, 40) : [];
        if ($tipo === 'sudoku') {
            if (! is_string($s['g'] ?? null) || ! is_string($s['s'] ?? null) || ! preg_match('/^([1-9.]{81}|[1-6.]{36})$/D', $s['g']) || ! preg_match('/^([1-9]{81}|[1-6]{36})$/D', $s['s']) || strlen($s['g']) !== strlen($s['s'])) {
                return null;
            }

            return ['g' => $s['g'], 's' => $s['s']] + (is_string($s['c'] ?? null) && self::segni($s['c'], (int) sqrt(strlen($s['g']))) ? ['c' => $s['c']] : []);
        }
        if ($tipo === 'alveare') {
            $c = substr($parola($s['c'] ?? ''), 0, 1);
            $l = substr($parola($s['l'] ?? ''), 0, 6);
            $parole = array_values(array_filter(array_map($parola, is_array($s['parole'] ?? null) ? array_slice(array_values($s['parole']), 0, 200) : []), fn ($p) => $p !== '' && $c !== '' && str_contains($p, $c) && strspn($p, $c.$l) === strlen($p)));

            return strlen($l) === 6 && $parole ? ['c' => $c, 'l' => $l, 'parole' => $parole] : null;
        }
        if ($tipo === 'crucinumero') {
            $tre = fn ($v, callable $ok) => is_array($v) && count($v) === 3 && array_filter($v, $ok) === $v ? array_values($v) : null;
            $n = is_array($s['n'] ?? null) ? array_map(fn ($v) => $intero($v, 9), array_values($s['n'])) : [];
            $o = $tre($s['o'] ?? null, fn ($x) => is_string($x) && preg_match('/^[-+x:]{2}$/D', $x));
            $v = $tre($s['v'] ?? null, fn ($x) => is_string($x) && preg_match('/^[-+x:]{2}$/D', $x));
            if (! $o || ! $v || count($n) !== 9 || count(array_unique($n)) !== 9 || min($n) < 1) {
                return null;
            }
            // I risultati si ricalcolano: così lo schema torna sempre.
            $r = array_map(fn ($k) => self::conto($n[$k * 3], $o[$k][0], $n[$k * 3 + 1], $o[$k][1], $n[$k * 3 + 2]), [0, 1, 2]);
            $c = array_map(fn ($k) => self::conto($n[$k], $v[$k][0], $n[$k + 3], $v[$k][1], $n[$k + 6]), [0, 1, 2]);

            return in_array(null, [...$r, ...$c], true) ? null : ['n' => $n, 'o' => $o, 'v' => $v, 'r' => $r, 'c' => $c, 'g' => array_values(array_unique(array_map(fn ($x) => $intero($x, 8), $elenco($s['g'] ?? null))))];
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
