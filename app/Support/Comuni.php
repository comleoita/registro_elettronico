<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Comuni italiani, anche soppressi, e Stati esteri con il codice catastale usato nel codice fiscale.
 * Dati: archivio dei comuni e tabella degli Stati esteri dell'ANPR, Ministero dell'Interno (vedi README).
 */
class Comuni
{
    /** @var array<string, list<array{string, string, string, string}>>|null */
    private static ?array $elenco = null;

    /** Provincia convenzionale di chi è nato all'estero. */
    public const ESTERO = 'EE';

    /** @var array<string, string>|null */
    private static ?array $stati = null;

    /** @return array{nome: string, provincia: string}|null il comune con il nome che aveva in quella data, o lo Stato estero */
    public static function trova(string $codice, string $data): ?array
    {
        if ($codice[0] === 'Z') {
            $stato = self::stati()[$codice] ?? null;

            return $stato ? ['nome' => self::nome($stato), 'provincia' => self::ESTERO] : null;
        }
        $righe = self::elenco()[$codice] ?? [];
        foreach ($righe as $r) {
            if ($data >= $r[2] && $data <= $r[3]) {
                return ['nome' => self::nome($r[0]), 'provincia' => $r[1]];
            }
        }
        $r = end($righe);

        return $r ? ['nome' => self::nome($r[0]), 'provincia' => $r[1]] : null;
    }

    /** @var array<string, array<string, string>>|null nome semplificato => provincia => codice, solo comuni che esistono oggi */
    private static ?array $perNome = null;

    /** Codice catastale di un comune di oggi dal nome; senza provincia, o con una sbagliata, vale solo se il nome è unico. */
    public static function codice(string $nome, ?string $provincia = null): ?string
    {
        if (self::$perNome === null) {
            self::$perNome = [];
            $oggi = date('Y-m-d');
            foreach (self::elenco() as $codice => $righe) {
                foreach ($righe as $r) {
                    if ($r[3] >= $oggi) {
                        self::$perNome[self::semplice($r[0])][$r[1]] = $codice;
                    }
                }
            }
        }
        $trovati = self::$perNome[self::semplice($nome)] ?? [];

        return $trovati[strtoupper((string) $provincia)] ?? (count($trovati) === 1 ? reset($trovati) : null);
    }

    private static function semplice(string $n): string
    {
        return preg_replace('/[^A-Z]/', '', strtoupper(Str::ascii(explode('/', $n)[0])));
    }

    /** Mancano gli Stati che non esistono più, come Jugoslavia e URSS: per loro il luogo si scrive a mano. */
    private static function stati(): array
    {
        if (self::$stati === null) {
            self::$stati = [];
            foreach (array_slice(file(database_path('dati/stati.csv'), FILE_IGNORE_NEW_LINES), 1) as $riga) {
                [$codice, $nome] = explode(';', $riga);
                self::$stati[$codice] = $nome;
            }
        }

        return self::$stati;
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
