<?php

namespace App\Support;

class CodiceFiscale
{
    private const DISPARI = [1, 0, 5, 7, 9, 13, 15, 17, 19, 21, 2, 4, 18, 20, 11, 3, 6, 8, 12, 14, 16, 10, 22, 25, 24, 23];

    /** Verifica formato (omocodie comprese) e carattere di controllo. */
    public static function valido(?string $cf): bool
    {
        $cf = strtoupper(trim((string) $cf));
        $n = '[0-9LMNPQRSTUV]';
        if (! preg_match("/^[A-Z]{6}$n{2}[ABCDEHLMPRST]$n{2}[A-Z]$n{3}[A-Z]$/", $cf)) {
            return false;
        }

        return self::controllo(substr($cf, 0, 15)) === $cf[15];
    }

    public static function controllo(string $primi15): string
    {
        $somma = 0;
        foreach (str_split($primi15) as $i => $c) {
            $v = ctype_digit($c) ? (int) $c : ord($c) - 65;
            $somma += $i % 2 === 0 ? self::DISPARI[$v] : $v;
        }

        return chr(65 + $somma % 26);
    }
}
