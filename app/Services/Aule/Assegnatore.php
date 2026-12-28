<?php

namespace App\Services\Aule;

/**
 * Assegna a ogni riga (classe) una colonna (aula) diversa con il costo più basso. Prima l'assegnazione migliore senza contare i
 * legami tra classi, poi, se ci sono legami, spostamenti e scambi con ricottura simulata.
 */
class Assegnatore
{
    /** Costo di una regola obbligatoria violata, e di una classe lasciata senza aula: piuttosto che violare si lascia fuori. */
    public const VIETATO = 1e6;

    public const FUORI = 1e5;

    /**
     * @param  list<list<float>>  $costi  [riga][colonna]
     * @param  array<int, list<array{0: int, 1: string, 2: float}>>  $legami  riga => [altra riga, matrice, peso], in entrambi i versi
     * @param  array<string, list<list<float>>>  $matrici  costo per ogni coppia di colonne
     * @param  array<int, ?int>  $fisse  righe da non spostare
     * @return array<int, ?int>
     */
    public function risolvi(array $costi, array $legami = [], array $matrici = [], array $fisse = [], int $giri = 120000, float $secondi = 8, int $seme = 1): array
    {
        $n = count($costi);
        if ($n === 0) {
            return [];
        }
        $m = count($costi[0]);
        foreach ($fisse as $i => $r) {
            foreach ($costi as $j => $_) {
                if ($r !== null && $j !== $i && ! isset($fisse[$j])) {
                    $costi[$j][$r] = self::VIETATO * 10;
                }
            }
        }
        $liberi = array_values(array_filter(array_keys($costi), fn ($i) => ! array_key_exists($i, $fisse)));
        $posto = $fisse;
        if ($liberi) {
            // Una colonna in più per ogni classe: è il posto "senza aula".
            $base = array_map(fn ($i) => array_merge($costi[$i], array_fill(0, count($liberi), self::FUORI)), $liberi);
            foreach ($this->ungherese($base) as $k => $c) {
                $posto[$liberi[$k]] = $c < $m ? $c : null;
            }
        }
        ksort($posto);

        return $legami && $liberi && $m ? $this->ricottura($posto, $costi, $legami, $matrici, $liberi, $m, $giri, $secondi, $seme) : $posto;
    }

    private function ricottura(array $posto, array $costi, array $legami, array $matrici, array $liberi, int $m, int $giri, float $secondi, int $seme): array
    {
        mt_srand($seme);
        $chi = array_fill(0, $m, null);
        foreach ($posto as $i => $r) {
            $r !== null ? $chi[$r] = $i : null;
        }
        $bloccata = array_diff_key($posto, array_flip($liberi));
        $di = function (int $i, ?int $r, int $escluso = -1) use (&$posto, $costi, $legami, $matrici): float {
            if ($r === null) {
                return self::FUORI;
            }
            $c = $costi[$i][$r];
            foreach ($legami[$i] ?? [] as [$j, $k, $p]) {
                if ($j !== $escluso && ($s = $posto[$j]) !== null) {
                    $c += $p * $matrici[$k][$r][$s];
                }
            }

            return $c;
        };
        $traDue = function (int $i, ?int $r, int $j, ?int $s) use ($legami, $matrici): float {
            $c = 0;
            if ($r !== null && $s !== null) {
                foreach ($legami[$i] ?? [] as [$x, $k, $p]) {
                    $c += $x === $j ? $p * $matrici[$k][$r][$s] : 0;
                }
            }

            return $c;
        };
        $scarto = 0.0;
        $meglio = [0.0, $posto];
        $fine = microtime(true) + $secondi;
        for ($g = 0; $g < $giri; $g++) {
            if ($g % 500 === 0 && microtime(true) > $fine) {
                break;
            }
            $caldo = 150 * (0.5 / 150) ** ($g / $giri);
            $i = $liberi[mt_rand(0, count($liberi) - 1)];
            $verso = mt_rand(0, $m - 1);
            $da = $posto[$i];
            $j = $chi[$verso];
            if ($verso === $da || ($j !== null && isset($bloccata[$j])) || $costi[$i][$verso] >= self::VIETATO && ($da === null || $costi[$i][$da] < self::VIETATO)) {
                continue;
            }
            if ($j === null) {
                $delta = $di($i, $verso) - $di($i, $da);
            } else {
                $delta = $di($i, $verso, $j) + $di($j, $da, $i) + $traDue($i, $verso, $j, $da) - $di($i, $da, $j) - $di($j, $verso, $i) - $traDue($i, $da, $j, $verso);
            }
            if ($delta <= 0 || mt_rand() / mt_getrandmax() < exp(-$delta / $caldo)) {
                $posto[$i] = $verso;
                $chi[$verso] = $i;
                if ($da !== null) {
                    $chi[$da] = $j;
                }
                if ($j !== null) {
                    $posto[$j] = $da;
                }
                $scarto += $delta;
                if ($scarto < $meglio[0] - 1e-6) {
                    $meglio = [$scarto, $posto];
                }
            }
        }
        $posto = $meglio[1];
        // I divieti tra classi (per esempio "mai vicine") valgono più di un posto: chi li viola resta fuori.
        do {
            $peggio = null;
            foreach ($liberi as $i) {
                if ($posto[$i] !== null && ($c = $di($i, $posto[$i])) >= self::VIETATO && ($peggio === null || $c > $peggio[0])) {
                    $peggio = [$c, $i];
                }
            }
            if ($peggio) {
                $posto[$peggio[1]] = null;
            }
        } while ($peggio);

        return $posto;
    }

    /** Assegnazione di costo minimo (metodo ungherese con potenziali). @param list<list<float>> $c con almeno tante colonne quante righe */
    private function ungherese(array $c): array
    {
        $n = count($c);
        $m = count($c[0]);
        $u = array_fill(0, $n + 1, 0.0);
        $v = array_fill(0, $m + 1, 0.0);
        $p = $via = array_fill(0, $m + 1, 0);
        for ($i = 1; $i <= $n; $i++) {
            $p[0] = $i;
            $j0 = 0;
            $min = array_fill(0, $m + 1, INF);
            $usata = array_fill(0, $m + 1, false);
            do {
                $usata[$j0] = true;
                $i0 = $p[$j0];
                $delta = INF;
                $j1 = 0;
                for ($j = 1; $j <= $m; $j++) {
                    if ($usata[$j]) {
                        continue;
                    }
                    $x = $c[$i0 - 1][$j - 1] - $u[$i0] - $v[$j];
                    if ($x < $min[$j]) {
                        $min[$j] = $x;
                        $via[$j] = $j0;
                    }
                    if ($min[$j] < $delta) {
                        $delta = $min[$j];
                        $j1 = $j;
                    }
                }
                for ($j = 0; $j <= $m; $j++) {
                    if ($usata[$j]) {
                        $u[$p[$j]] += $delta;
                        $v[$j] -= $delta;
                    } else {
                        $min[$j] -= $delta;
                    }
                }
                $j0 = $j1;
            } while ($p[$j0] !== 0);
            do {
                $j1 = $via[$j0];
                $p[$j0] = $p[$j1];
                $j0 = $j1;
            } while ($j0);
        }
        $r = [];
        for ($j = 1; $j <= $m; $j++) {
            if ($p[$j]) {
                $r[$p[$j] - 1] = $j - 1;
            }
        }
        ksort($r);

        return $r;
    }
}
