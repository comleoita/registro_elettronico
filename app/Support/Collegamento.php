<?php

namespace App\Support;

/** Indirizzi del registro usati fuori dalla pagina aperta. */
class Collegamento
{
    /** Indirizzo completo da APP_URL: l'host della richiesta può essere falsificato e non deve finire in email o servizi esterni. */
    public static function verso(string $rotta, mixed $parametri = []): string
    {
        return self::assoluto(route($rotta, $parametri, false));
    }

    public static function assoluto(?string $percorso): string
    {
        return rtrim((string) config('app.url'), '/').(self::relativo($percorso) ?? '/');
    }

    /** Solo il percorso interno; un indirizzo di un altro sito diventa null. */
    public static function relativo(?string $url): ?string
    {
        $url = (string) $url;
        foreach ([url('/'), rtrim((string) config('app.url'), '/')] as $base) {
            if ($url === $base || str_starts_with($url, $base.'/')) {
                $url = substr($url, strlen($base)) ?: '/';
                break;
            }
        }

        return preg_match('#^/(?![/\\\\])[^\\\\\x00-\x20]*$#', $url) ? $url : null;
    }
}
