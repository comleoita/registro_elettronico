<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/** Dominio della scuola: chi gestisce il suo DNS e quali record servono al registro. */
class Dominio
{
    /** Suffissi sotto cui si registrano i domini: non sono mai il dominio di una scuola. */
    private const SUFFISSI = ['edu.it', 'gov.it', 'co.uk', 'eu.org'];

    private const GESTORI = ['arubadns' => 'Aruba', 'technorail.com' => 'Aruba', 'register.it' => 'Register.it', 'awsdns' => 'Amazon Route 53', 'azure-dns' => 'Microsoft Azure', 'googledomains.com' => 'Google',
        'ovh.net' => 'OVH', 'domaincontrol.com' => 'GoDaddy', 'netsons' => 'Netsons', 'serverplan' => 'Serverplan', 'keliweb' => 'Keliweb', 'siteground' => 'SiteGround', 'ui-dns' => 'IONOS'];

    public static function valido(string $nome): bool
    {
        return strlen($nome) <= 190 && preg_match('/^(?!-)[a-z0-9-]{1,63}(?<!-)(\.(?!-)[a-z0-9-]{1,63}(?<!-))+$/', $nome) && ! filter_var($nome, FILTER_VALIDATE_IP) && ! preg_match('/\.\d+$/', $nome);
    }

    /**
     * Chi gestisce il dominio, chiesto al DNS: è più rapido del whois e vale per ogni estensione.
     * Risale di un livello alla volta, perché la scuola può scrivere anche "registro.scuola.edu.it".
     *
     * @return array{zona: ?string, server: list<string>, gestore: ?string, cloudflare: bool}
     */
    public function gestione(string $nome, bool $aggiorna = false): array
    {
        $chiave = 'dominio.gestione.'.$nome;
        if ($aggiorna) {
            Cache::forget($chiave);
        }

        return Cache::remember($chiave, now()->addHour(), function () use ($nome) {
            for ($zona = $nome; str_contains($zona, '.') && ! in_array($zona, self::SUFFISSI, true); $zona = Str::after($zona, '.')) {
                if ($server = $this->nameserver($zona)) {
                    $cf = collect($server)->every(fn ($s) => (bool) preg_match('/(^|\.)(ns\.cloudflare\.com|foundationdns\.(com|net|org))$/', $s));

                    return ['zona' => $zona, 'server' => $server, 'gestore' => $cf ? 'Cloudflare' : $this->gestore($server), 'cloudflare' => $cf];
                }
            }

            return ['zona' => null, 'server' => [], 'gestore' => null, 'cloudflare' => false];
        });
    }

    /** @param list<string> $server */
    private function gestore(array $server): ?string
    {
        foreach (self::GESTORI as $parte => $nome) {
            if (str_contains(implode(' ', $server), $parte)) {
                return $nome;
            }
        }

        return null;
    }

    /** Il dominio da proporre la prima volta. */
    public function proposto(): ?string
    {
        foreach ([Minisiti::hostPrincipale(), impostazione('sso_dominio'), Str::before((string) impostazione('google_domini'), ',')] as $d) {
            if (is_string($d) && self::valido($d) && ! str_ends_with($d, 'istruzione.it') && ! str_ends_with($d, '.test')) {
                return $d;
            }
        }

        return null;
    }

    /** Con il sito della scuola il nome principale è del sito: al registro si propone un nome suo. */
    public function registro(string $zona, bool $sito): string
    {
        $h = Minisiti::hostPrincipale();
        $suo = $h === $zona || str_ends_with($h, '.'.$zona);

        return $suo && ! ($sito && in_array($h, [$zona, "www.$zona"], true)) ? $h : "registro.$zona";
    }

    /** Sito e registro sono lo stesso programma: un solo indirizzo è quello vero (APP_URL), gli altri nomi ci portano. */
    public static function principale(): ?string
    {
        if (! $zona = impostazione('dominio_scuola')) {
            return null;
        }

        return match (true) {
            impostazione('dominio_sito') !== '1' => impostazione('dominio_registro'),
            Minisiti::hostPrincipale() === "www.$zona" => "www.$zona",
            default => $zona,
        };
    }

    /** Altri nomi del sito e del registro, che portano a quello principale. @return list<string> */
    public static function altri(): array
    {
        $zona = impostazione('dominio_scuola');

        return $zona && impostazione('dominio_sito') === '1' ? array_values(array_diff(array_unique([$zona, "www.$zona", impostazione('dominio_registro')]), [self::principale()])) : [];
    }

    /** Finché il registro è su un computer locale l'indirizzo trovato sarebbe quello della linea di casa: non si propone niente. */
    public function indirizzoServer(): ?string
    {
        if (! self::valido(Minisiti::hostPrincipale())) {
            return null;
        }
        $ip = (string) request()->server('SERVER_ADDR');
        if (self::pubblico($ip)) {
            return $ip;
        }
        try {
            $r = Http::timeout(5)->withoutRedirecting()->withOptions(['curl' => [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4]])->get('https://www.cloudflare.com/cdn-cgi/trace');

            return preg_match('/^ip=(\S+)$/m', $r->body(), $m) && self::pubblico($m[1]) ? $m[1] : null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function pubblico(string $ip): bool
    {
        return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE);
    }

    /**
     * Record consigliati, tutti di tipo A. L'asterisco comprende già l'indirizzo della CNS.
     *
     * @return list<array{nome: string, valore: string, perche: string}>
     */
    public function record(string $zona, string $registro, string $ip, bool $minisiti, bool $cns, bool $sito = false): array
    {
        return array_values(array_filter([
            $sito ? ['nome' => $zona, 'valore' => $ip, 'perche' => 'Sito della scuola'] : null,
            $sito ? ['nome' => "www.$zona", 'valore' => $ip, 'perche' => 'Sito della scuola, con www'] : null,
            $sito && in_array($registro, [$zona, "www.$zona"], true) ? null : ['nome' => $registro, 'valore' => $ip, 'perche' => $sito ? 'Porta alla pagina di accesso del registro' : 'Indirizzo del registro'],
            $minisiti ? ['nome' => "*.$zona", 'valore' => $ip, 'perche' => 'Minisiti e accesso con la CNS, senza altri record'] : null,
            $cns && ! $minisiti ? ['nome' => "cns.$zona", 'valore' => $ip, 'perche' => 'Accesso con la CNS'] : null,
        ]));
    }

    /**
     * Il DNS risponde già con l'indirizzo giusto? Per l'asterisco si prova un nome che nessuno ha creato.
     *
     * @param  list<array{nome: string, valore: string, perche: string}>  $record
     * @return array<string, bool>
     */
    public function pronti(array $record): array
    {
        return collect($record)->mapWithKeys(fn ($r) => [$r['nome'] => $this->indirizzi(str_replace('*', 'prova-'.Str::lower(Str::random(10)), $r['nome'])) === [$r['valore']]])->all();
    }

    /** @return list<string> */
    protected function nameserver(string $zona): array
    {
        $r = array_filter(@dns_get_record("$zona.", DNS_NS) ?: [], fn ($x) => ($x['type'] ?? '') === 'NS');

        return collect($r)->pluck('target')->map(fn ($s) => rtrim(strtolower($s), '.'))->unique()->sort()->values()->all();
    }

    /** @return list<string> */
    protected function indirizzi(string $nome): array
    {
        return array_values(array_unique(gethostbynamel("$nome.") ?: []));
    }
}
