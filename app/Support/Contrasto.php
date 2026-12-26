<?php

namespace App\Support;

/** Colori leggibili: rapporto di contrasto delle WCAG 2.1, almeno 4,5 a 1 per i testi. */
class Contrasto
{
    public const MINIMO = 4.5;

    public static function valido(mixed $colore): bool
    {
        return is_string($colore) && preg_match('/^#[0-9a-f]{6}$/i', $colore) === 1;
    }

    public static function rapporto(string $a, string $b): float
    {
        [$x, $y] = [self::luminanza($a), self::luminanza($b)];

        return (max($x, $y) + .05) / (min($x, $y) + .05);
    }

    /** Bianco o nero, secondo quale si legge meglio: uno dei due supera sempre il minimo. */
    public static function testoSu(string $sfondo): string
    {
        return self::rapporto('#ffffff', $sfondo) >= self::MINIMO ? '#ffffff' : '#000000';
    }

    /** Lo stesso colore, scurito quanto basta per leggerlo su fondo bianco. */
    public static function suBianco(string $colore): string
    {
        $rgb = self::rgb($colore);
        for ($c = strtolower($colore); self::rapporto($c, '#ffffff') < self::MINIMO; $c = vsprintf('#%02x%02x%02x', $rgb)) {
            $rgb = array_map(fn ($n) => (int) floor($n * .95), $rgb);
        }

        return $c;
    }

    /** @return list<int> */
    private static function rgb(string $c): array
    {
        return array_map('hexdec', str_split(ltrim($c, '#'), 2));
    }

    private static function luminanza(string $c): float
    {
        [$r, $g, $b] = array_map(fn ($n) => ($n /= 255) <= .04045 ? $n / 12.92 : (($n + .055) / 1.055) ** 2.4, self::rgb($c));

        return .2126 * $r + .7152 * $g + .0722 * $b;
    }
}
