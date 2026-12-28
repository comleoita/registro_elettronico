<?php

namespace App\Services;

use App\Support\FlussoLimitato;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\RequestOptions;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

/**
 * Legge pagine e file di altri siti.
 *
 * Il server non deve diventare un modo per raggiungere la rete interna della scuola: si accettano solo indirizzi
 * pubblici, si controlla ogni rinvio e la connessione usa proprio l'indirizzo controllato.
 */
class ScaricaWeb
{
    public const GRANDE = 1;

    public const MUTO = 2;

    public const INDIRIZZO = 3;

    public const INTERNO = 4;

    public const RINVIATO = 5;

    private const RINVII = 4;

    /** Reti non pubbliche che PHP non riconosce da solo, comprese quelle che contengono un indirizzo IPv4. */
    private const VIETATE = ['100.64.0.0/10', '192.0.0.0/24', '198.18.0.0/15', '224.0.0.0/4', '64:ff9b::/96', '64:ff9b:1::/48', '2002::/16', '2001::/32', '::/96', '::ffff:0:0/96', 'fec0::/10', 'ff00::/8'];

    /** @param array<string, string> $intestazioni */
    public function prendi(string $url, int $massimo = 10_485_760, array $intestazioni = [], int $secondi = 15): RispostaWeb
    {
        for ($i = 0; $i <= self::RINVII; $i++) {
            [$host, $porta, $ip] = $this->controlla($url);
            $ricevuto = 0;
            $corpo = new FlussoLimitato($massimo);
            try {
                $r = Http::withoutRedirecting()->connectTimeout(5)->timeout($secondi)
                    ->withHeaders($intestazioni + ['User-Agent' => 'Mozilla/5.0 (compatible; RegistroElettronico)'])
                    ->withOptions([
                        RequestOptions::PROXY => '',
                        RequestOptions::SINK => $corpo,
                        'curl' => [CURLOPT_RESOLVE => ["$host:$porta:".(str_contains($ip, ':') ? "[$ip]" : $ip)]],
                        'protocols' => ['http', 'https'],
                        RequestOptions::PROGRESS => function ($totale, $finora) use (&$ricevuto, $massimo) {
                            $ricevuto = max($totale, $finora);
                            if ($ricevuto > $massimo) {
                                throw new RuntimeException('troppo grande');
                            }
                        },
                    ])->get($url);
            } catch (Throwable) {
                throw $ricevuto > $massimo || $corpo->pieno ? new RuntimeException('Il file è troppo grande.', self::GRANDE) : new RuntimeException('Il sito non risponde.', self::MUTO);
            }
            if ($r->redirect() && $r->header('Location') !== '') {
                $url = (string) UriResolver::resolve(new Uri($url), new Uri($r->header('Location')));

                continue;
            }
            if (strlen($r->body()) > $massimo) {
                throw new RuntimeException('Il file è troppo grande.', self::GRANDE);
            }

            return new RispostaWeb($url, $r->status(), $r->body(), array_change_key_case(array_map(fn ($v) => implode(', ', (array) $v), $r->headers())));
        }
        throw new RuntimeException('L\'indirizzo rinvia troppe volte.', self::RINVIATO);
    }

    /** @return array{string, int, string} */
    private function controlla(string $url): array
    {
        $p = parse_url($url) ?: [];
        $schema = strtolower($p['scheme'] ?? '');
        $host = trim($p['host'] ?? '', '[]');
        $porta = $p['port'] ?? ($schema === 'https' ? 443 : 80);
        if (! in_array($schema, ['http', 'https'], true) || $host === '' || isset($p['user']) || ! in_array($porta, [80, 443], true) || preg_match('/[\s\\\\\x00-\x1f]/', $url)) {
            throw new RuntimeException('L\'indirizzo non è valido.', self::INDIRIZZO);
        }
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->risolvi($host);
        // Basta un solo indirizzo interno per rifiutare tutto.
        if (! $ip || array_filter($ip, fn ($x) => ! self::pubblico($x))) {
            throw new RuntimeException('L\'indirizzo non è raggiungibile.', self::INTERNO);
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
}
