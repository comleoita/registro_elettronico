<?php

namespace App\Services\Importa;

use DOMDocument;
use DOMElement;

/** robots.txt e mappe del sito: testi scritti da altri, da leggere con prudenza. */
class Mappa
{
    /** Dimensione massima di una mappa, anche dopo averla decompressa. */
    public const MASSIMO = 10_485_760;

    private const REGOLE = 80;

    /**
     * Le regole di robots.txt che valgono per tutti (User-agent: *) e le mappe dichiarate.
     *
     * @return array{regole: list<array{bool, string}>, mappe: list<string>}
     */
    public static function robots(string $testo): array
    {
        $regole = $mappe = [];
        $perTutti = false;
        $intestazione = false;
        foreach (preg_split('/\R/', substr($testo, 0, 200_000)) ?: [] as $riga) {
            $riga = trim((string) preg_replace('/#.*$/', '', $riga));
            if (! preg_match('/^([a-z-]+)\s*:\s*(.*)$/i', $riga, $m)) {
                continue;
            }
            [$chiave, $valore] = [strtolower($m[1]), trim($m[2])];
            if ($chiave === 'user-agent') {
                // Più righe User-agent di seguito formano un solo gruppo.
                $perTutti = ($intestazione && $perTutti) || $valore === '*';
                $intestazione = true;

                continue;
            }
            if ($chiave === 'sitemap') {
                $mappe[] = $valore;

                continue;
            }
            $intestazione = false;
            if ($perTutti && ($chiave === 'disallow' || $chiave === 'allow') && $valore !== '' && strlen($valore) < 200 && mb_check_encoding($valore, 'UTF-8') && count($regole) < self::REGOLE) {
                $regole[] = [$chiave === 'allow', $valore];
            }
        }

        return ['regole' => $regole, 'mappe' => array_slice(array_values(array_unique($mappe)), 0, 5)];
    }

    /** Vince la regola più lunga; a parità vince il permesso. @param list<array{bool, string}> $regole */
    public static function permesso(array $regole, string $url): bool
    {
        $p = parse_url($url) ?: [];
        $percorso = ($p['path'] ?? '/').(isset($p['query']) ? '?'.$p['query'] : '');
        $lunga = -1;
        $esito = true;
        foreach ($regole as [$permette, $regola]) {
            $fine = str_ends_with($regola, '$');
            $modello = str_replace('\*', '.*', preg_quote($fine ? substr($regola, 0, -1) : $regola, '#'));
            $l = strlen($regola);
            if (preg_match('#^'.$modello.($fine ? '$' : '').'#', $percorso) && ($l > $lunga || ($l === $lunga && $permette))) {
                [$lunga, $esito] = [$l, $permette];
            }
        }

        return $esito;
    }

    /**
     * Legge una mappa del sito, semplice o compressa. Null se non è una mappa valida.
     *
     * @return ?array{indice: bool, voci: list<array{url: string, data: ?string}>}
     */
    public static function leggi(string $xml): ?array
    {
        if (str_starts_with($xml, "\x1f\x8b")) {
            $xml = (string) @gzdecode($xml, self::MASSIMO);
        }
        $xml = ltrim((string) preg_replace('/^\xEF\xBB\xBF/', '', $xml));
        // Niente DOCTYPE né entità, e niente codifiche che potrebbero nasconderli.
        if ($xml === '' || strlen($xml) > self::MASSIMO || str_contains($xml, "\0") || stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            return null;
        }
        $doc = new DOMDocument;
        $prima = libxml_use_internal_errors(true);
        $ok = $doc->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($prima);
        $radice = $ok ? $doc->documentElement?->localName : null;
        if ($radice !== 'urlset' && $radice !== 'sitemapindex') {
            return null;
        }
        $voci = [];
        foreach ($doc->documentElement->childNodes as $nodo) {
            if (! $nodo instanceof DOMElement) {
                continue;
            }
            $url = $data = null;
            foreach ($nodo->childNodes as $c) {
                if ($c instanceof DOMElement && $c->localName === 'loc') {
                    $url = trim($c->textContent);
                } elseif ($c instanceof DOMElement && $c->localName === 'lastmod') {
                    $data = PaginaHtml::dataItaliana($c->textContent);
                }
            }
            if ($url && preg_match('#^https?://#i', $url) && strlen($url) < 600) {
                $voci[] = ['url' => $url, 'data' => $data];
            }
        }

        return ['indice' => $radice === 'sitemapindex', 'voci' => $voci];
    }
}
