<?php

namespace App\Services\Aule;

/** Misure sui poligoni del disegno, in metri. */
class Geometria
{
    /** @param list<array{0: float, 1: float}> $punti */
    public static function area(array $punti): float
    {
        return round(abs(self::doppia($punti)) / 2, 2);
    }

    /** "48,5" */
    public static function numero(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
    }

    private static function doppia(array $punti): float
    {
        $s = 0;
        foreach ($punti as $i => [$x, $y]) {
            [$x2, $y2] = $punti[($i + 1) % count($punti)];
            $s += $x * $y2 - $x2 * $y;
        }

        return $s;
    }

    /** @return array{0: float, 1: float} */
    public static function centro(array $punti): array
    {
        $d = self::doppia($punti);
        if (abs($d) < 1e-6) {
            return [array_sum(array_column($punti, 0)) / count($punti), array_sum(array_column($punti, 1)) / count($punti)];
        }
        $cx = $cy = 0;
        foreach ($punti as $i => [$x, $y]) {
            [$x2, $y2] = $punti[($i + 1) % count($punti)];
            $k = $x * $y2 - $x2 * $y;
            $cx += ($x + $x2) * $k;
            $cy += ($y + $y2) * $k;
        }

        return [$cx / (3 * $d), $cy / (3 * $d)];
    }

    public static function dentro(array $p, array $punti): bool
    {
        $si = false;
        for ($i = 0, $j = count($punti) - 1; $i < count($punti); $j = $i++) {
            [$xi, $yi] = $punti[$i];
            [$xj, $yj] = $punti[$j];
            if (($yi > $p[1]) !== ($yj > $p[1]) && $p[0] < ($xj - $xi) * ($p[1] - $yi) / ($yj - $yi) + $xi) {
                $si = ! $si;
            }
        }

        return $si;
    }

    /** Punto in cui scrivere il nome: il centro, oppure un punto interno se la forma è a L o a U. */
    public static function etichetta(array $punti): array
    {
        $c = self::centro($punti);
        if (self::dentro($c, $punti)) {
            return $c;
        }
        // Lungo la retta orizzontale del centro si sceglie il tratto interno più lungo.
        $tagli = [];
        foreach ($punti as $i => [$x, $y]) {
            [$x2, $y2] = $punti[($i + 1) % count($punti)];
            if (($y > $c[1]) !== ($y2 > $c[1])) {
                $tagli[] = $x + ($c[1] - $y) * ($x2 - $x) / ($y2 - $y);
            }
        }
        sort($tagli);
        $meglio = [0, $c[0]];
        for ($i = 0; $i + 1 < count($tagli); $i += 2) {
            $meglio = max($meglio, [$tagli[$i + 1] - $tagli[$i], ($tagli[$i] + $tagli[$i + 1]) / 2]);
        }

        return [$meglio[1], $c[1]];
    }

    /** Rettangolo che contiene i punti: x, y, larghezza, altezza. @param list<list<array>> $forme */
    public static function riquadro(array $forme, float $margine = 0): array
    {
        $x = array_merge(...array_map(fn ($f) => array_column($f, 0), $forme) ?: [[0, 20]]);
        $y = array_merge(...array_map(fn ($f) => array_column($f, 1), $forme) ?: [[0, 12]]);

        return [min($x) - $margine, min($y) - $margine, max($x) - min($x) + 2 * $margine, max($y) - min($y) + 2 * $margine];
    }

    public static function distanza(array $a, array $b): float
    {
        return hypot($a[0] - $b[0], $a[1] - $b[1]);
    }

    /** Lato della forma più vicino a un punto: estremi e distanza. @return array{0: array, 1: array, 2: float} */
    public static function lato(array $p, array $punti): array
    {
        $meglio = null;
        foreach ($punti as $i => $a) {
            $b = $punti[($i + 1) % count($punti)];
            $l = self::distanza($a, $b) ** 2;
            $t = $l > 0 ? max(0, min(1, (($p[0] - $a[0]) * ($b[0] - $a[0]) + ($p[1] - $a[1]) * ($b[1] - $a[1])) / $l)) : 0;
            $d = self::distanza($p, [$a[0] + $t * ($b[0] - $a[0]), $a[1] + $t * ($b[1] - $a[1])]);
            if ($meglio === null || $d < $meglio[2]) {
                $meglio = [$a, $b, $d];
            }
        }

        return $meglio;
    }
}
