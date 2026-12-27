<?php

namespace App\Services;

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\RequestOptions;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

/**
 * Scarica l'immagine di un altro sito, quando chi scrive la incolla insieme al testo.
 *
 * Il server non deve diventare un modo per raggiungere la rete interna della scuola: si accettano solo indirizzi
 * pubblici, si controlla ogni rinvio e la connessione usa proprio l'indirizzo controllato.
 */
class ScaricaImmagine
{
    private const MASSIMO = 10_485_760;

    private const RINVII = 3;

    /** Reti non pubbliche che PHP non riconosce da solo, comprese quelle che contengono un indirizzo IPv4. */
    private const VIETATE = ['100.64.0.0/10', '192.0.0.0/24', '198.18.0.0/15', '224.0.0.0/4', '64:ff9b::/96', '64:ff9b:1::/48', '2002::/16', '2001::/32', '::/96', '::ffff:0:0/96', 'fec0::/10', 'ff00::/8'];

    /** @return string contenuto ricevuto, ancora da controllare */
    public function scarica(string $url): string
    {
        for ($i = 0; $i <= self::RINVII; $i++) {
            [$host, $porta, $ip] = $this->controlla($url);
            $ricevuto = 0;
            try {
                $r = Http::withoutRedirecting()->connectTimeout(4)->timeout(12)
                    ->withHeaders(['Accept' => 'image/webp,image/png,image/jpeg,image/gif', 'User-Agent' => 'Mozilla/5.0 (compatible; anteprima)'])
                    ->withOptions([
                        RequestOptions::PROXY => '',
                        'curl' => [CURLOPT_RESOLVE => ["$host:$porta:".(str_contains($ip, ':') ? "[$ip]" : $ip)]],
                        'protocols' => ['http', 'https'],
                        RequestOptions::PROGRESS => function ($totale, $finora) use (&$ricevuto) {
                            $ricevuto = max($totale, $finora);
                            if ($ricevuto > self::MASSIMO) {
                                throw new RuntimeException('troppo grande');
                            }
                        },
                    ])->get($url);
            } catch (Throwable) {
                throw new RuntimeException($ricevuto > self::MASSIMO ? 'L\'immagine supera i 10 MB.' : 'Il sito da cui proviene l\'immagine non risponde.');
            }
            if ($r->redirect()) {
                $url = $this->rinvio($url, (string) $r->header('Location'));

                continue;
            }
            if (! $r->successful()) {
                throw new RuntimeException('Il sito da cui proviene l\'immagine non permette di copiarla.');
            }
            if (strlen($r->body()) > self::MASSIMO) {
                throw new RuntimeException('L\'immagine supera i 10 MB.');
            }

            return $r->body();
        }
        throw new RuntimeException('L\'indirizzo dell\'immagine rinvia troppe volte.');
    }

    /** @return array{string, int, string} */
    private function controlla(string $url): array
    {
        $p = parse_url($url) ?: [];
        $schema = strtolower($p['scheme'] ?? '');
        $host = trim($p['host'] ?? '', '[]');
        $porta = $p['port'] ?? ($schema === 'https' ? 443 : 80);
        if (! in_array($schema, ['http', 'https'], true) || $host === '' || isset($p['user']) || ! in_array($porta, [80, 443], true) || preg_match('/[\s\\\\\x00-\x1f]/', $url)) {
            throw new RuntimeException('L\'indirizzo dell\'immagine non è valido.');
        }
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->risolvi($host);
        // Basta un solo indirizzo interno per rifiutare tutto.
        if (! $ip || array_filter($ip, fn ($x) => ! self::pubblico($x))) {
            throw new RuntimeException('L\'indirizzo dell\'immagine non è raggiungibile.');
        }

        return [$host, $porta, $ip[0]];
    }

    /** @return list<string> */
    protected function risolvi(string $host): array
    {
        $v4 = @gethostbynamel($host) ?: [];
        $v6 = array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6');

        return [...$v4, ...$v6];
    }

    public static function pubblico(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false && ! IpUtils::checkIp($ip, self::VIETATE);
    }

    private function rinvio(string $da, string $a): string
    {
        if ($a === '') {
            throw new RuntimeException('Il sito da cui proviene l\'immagine non permette di copiarla.');
        }

        return (string) UriResolver::resolve(new Uri($da), new Uri($a));
    }
}
