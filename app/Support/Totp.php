<?php

namespace App\Support;

/** Codice temporaneo secondo la RFC 6238: HMAC-SHA1, 6 cifre, un codice ogni 30 secondi. */
class Totp
{
    public const PASSO = 30;

    private const ALFABETO = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** 160 bit, come raccomandato dalla RFC 4226. */
    public static function segreto(): string
    {
        return self::base32(random_bytes(20));
    }

    public static function base32(string $byte): string
    {
        $bit = '';
        foreach (str_split($byte) as $b) {
            $bit .= str_pad(decbin(ord($b)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($g) => self::ALFABETO[bindec(str_pad($g, 5, '0'))], str_split($bit, 5)));
    }

    private static function decodifica(string $base32): string
    {
        $bit = '';
        foreach (str_split($base32) as $c) {
            $bit .= str_pad(decbin((int) strpos(self::ALFABETO, $c)), 5, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($g) => chr(bindec($g)), array_filter(str_split($bit, 8), fn ($g) => strlen($g) === 8)));
    }

    public static function codice(string $segreto, int $passo): string
    {
        $h = hash_hmac('sha1', pack('J', $passo), self::decodifica($segreto), true);
        $n = unpack('N', $h, ord($h[19]) & 0xF)[1] & 0x7FFFFFFF;

        return str_pad((string) ($n % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    /** Intervallo a cui appartiene il codice, con tolleranza di 30 secondi prima e dopo; null se non è valido. */
    public static function passo(string $segreto, string $codice, int $adesso): ?int
    {
        $trovato = null;
        $attuale = intdiv($adesso, self::PASSO);
        foreach ([$attuale - 1, $attuale, $attuale + 1] as $p) {
            if (hash_equals(self::codice($segreto, $p), $codice)) {
                $trovato = $p;
            }
        }

        return $trovato;
    }

    public static function uri(string $segreto, string $utente, string $scuola): string
    {
        $scuola = str_replace(':', ' ', $scuola);

        return 'otpauth://totp/'.rawurlencode("$scuola:$utente").'?'.http_build_query(['secret' => $segreto, 'issuer' => $scuola, 'algorithm' => 'SHA1', 'digits' => 6, 'period' => self::PASSO], '', '&', PHP_QUERY_RFC3986);
    }
}
