<?php

namespace App\Services\Giornalino;

/** Caratteri del giornalino in PDF: gli stessi file servono per misurare, stampare e disegnare la copertina. */
class Caratteri
{
    public const FAMIGLIE = ['lora' => 'Lora, con le grazie', 'titillium' => 'Titillium, senza grazie', 'mono' => 'Roboto Mono, da macchina per scrivere'];

    /** Millimetri in un punto tipografico. */
    public const MM = 0.352778;

    /** @var array<string, array<int, int>> */
    private static array $larghezze = [];

    public static function file(string $font): string
    {
        return str_replace('\\', '/', resource_path("caratteri/$font"));
    }

    public static function font(string $famiglia, string $stile = ''): string
    {
        return $famiglia.($stile === '' ? '' : "-$stile");
    }

    /** @return array<int, int> larghezza di ogni segno, in millesimi del corpo */
    private static function tabella(string $font): array
    {
        if (! isset(self::$larghezze[$font])) {
            preg_match_all('/^U (\d+) ; WX (\d+)/m', (string) file_get_contents(self::file($font).'.ufm'), $r);
            self::$larghezze[$font] = array_combine(array_map('intval', $r[1]), array_map('intval', $r[2]));
        }

        return self::$larghezze[$font];
    }

    /** In millimetri. */
    public static function larghezza(string $testo, string $font, float $corpo): float
    {
        $t = self::tabella($font);
        $somma = 0;
        foreach (mb_str_split($testo) as $c) {
            $somma += $t[mb_ord($c)] ?? 0;
        }

        return $somma / 1000 * $corpo * self::MM;
    }

    /** Toglie i segni che i caratteri non hanno, come le faccine: nel PDF lascerebbero un buco. */
    public static function pulito(string $testo): string
    {
        $testo = strtr($testo, ["\u{A0}" => ' ', "\u{202F}" => ' ', "\u{2011}" => '-', "\u{2212}" => '-', "\u{2032}" => "'", "\u{AD}" => '', "\t" => ' ', "\n" => ' ', "\r" => '']);
        if (class_exists(\Normalizer::class)) {
            $testo = \Normalizer::normalize($testo) ?: $testo;
        }
        $t = self::tabella('titillium');

        return implode('', array_filter(mb_str_split($testo), fn ($c) => isset($t[mb_ord($c)])));
    }
}
