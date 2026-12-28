<?php

namespace App\Support;

/**
 * Comuni italiani, anche soppressi, con il codice catastale usato nel codice fiscale.
 * Dati: Archivio storico dei comuni dell'ANPR, Ministero dell'Interno, licenza CC BY 4.0 (vedi README).
 */
class Comuni
{
    /** @var array<string, list<array{string, string, string, string}>>|null */
    private static ?array $elenco = null;

    /** @return array{nome: string, provincia: string}|null il comune con il nome che aveva in quella data */
    public static function trova(string $codice, string $data): ?array
    {
        $righe = self::elenco()[$codice] ?? [];
        foreach ($righe as $r) {
            if ($data >= $r[2] && $data <= $r[3]) {
                return ['nome' => self::nome($r[0]), 'provincia' => $r[1]];
            }
        }
        $r = end($righe);

        return $r ? ['nome' => self::nome($r[0]), 'provincia' => $r[1]] : null;
    }

    private static function elenco(): array
    {
        if (self::$elenco === null) {
            self::$elenco = [];
            $f = fopen(database_path('dati/comuni.csv'), 'r');
            fgets($f);
            while ($riga = fgets($f)) {
                [$codice, $nome, $provincia, $dal, $al] = explode(';', rtrim($riga));
                self::$elenco[$codice][] = [$nome, $provincia, $dal, $al];
            }
            fclose($f);
        }

        return self::$elenco;
    }

    /** "REGGIO NELL'EMILIA" diventa "Reggio nell'Emilia". */
    private static function nome(string $n): string
    {
        $n = mb_convert_case(mb_strtolower($n), MB_CASE_TITLE);
        $n = preg_replace_callback("/(?<=['\\-\\/])\\p{Ll}/u", fn ($m) => mb_strtoupper($m[0]), $n);

        return preg_replace_callback("/(?<= )(Di|Del|Della|Delle|Dei|Degli|Dello|Da|Dal|In|Al|Alla|Allo|Ai|Sul|Sulla|Sullo|Con|E|Ed|A|Per|Nel|Nella|(?:Dell|Nell|All|Sull|D)(?='))\\b/u", fn ($m) => mb_strtolower($m[0]), $n);
    }
}
