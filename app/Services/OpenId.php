<?php

namespace App\Services;

use App\Models\IdentitaEsterna;
use App\Models\User;
use App\Support\Collegamento;
use App\Support\Segreti;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Accesso con OpenID Connect (authorization code con state, nonce e PKCE).
 *
 * google: account Google Workspace della scuola, associato per email.
 * spid: Gateway delle Identità del Ministero, che offre SPID, CIE ed eIDAS alle scuole aggregate; associato per codice fiscale.
 *
 * Non crea mai utenti: chi non è già nel registro viene rifiutato. Con SPID e CIE conta solo il codice fiscale:
 * se la stessa persona ha più utenze (per esempio docente e genitore), sceglie con quale entrare.
 */
class OpenId
{
    public const EMITTENTI = ['google' => 'https://accounts.google.com', 'spid' => 'https://eid.istruzione.it/eid-gateway-oidc'];

    private const AMBITI = ['google' => 'openid email profile', 'spid' => 'iam openid gateway'];

    private const MINUTI = 10;

    public const NON_TROVATO = 'Non è stato possibile associare questa identità a un\'utenza del registro: rivolgiti alla segreteria.';

    public function attivo(string $fornitore): bool
    {
        return impostazione("{$fornitore}_attivo") === '1' && impostazione("{$fornitore}_client") && Segreti::leggi("{$fornitore}_segreto") && ($fornitore !== 'google' || self::domini());
    }

    public function emittente(string $fornitore): string
    {
        return $fornitore === 'spid' ? rtrim(impostazione('spid_emittente') ?: self::EMITTENTI['spid'], '/') : self::EMITTENTI[$fornitore];
    }

    /** @return string[] */
    public static function domini(): array
    {
        return array_values(array_filter(array_map(fn ($d) => strtolower(trim($d)), explode(',', (string) impostazione('google_domini', '')))));
    }

    public static function ritorno(string $fornitore): string
    {
        return Collegamento::verso('accesso.ritorno', $fornitore);
    }

    /** Configurazione pubblicata dal servizio. */
    public function configurazione(string $fornitore, bool $nuova = false): array
    {
        $emittente = $this->emittente($fornitore);
        $chiave = 'oidc.'.sha1($emittente);
        if ($nuova) {
            Cache::forget($chiave);
        }

        return Cache::remember($chiave, now()->addDay(), function () use ($emittente) {
            $c = $this->leggi("$emittente/.well-known/openid-configuration");
            if (rtrim((string) ($c['issuer'] ?? ''), '/') !== $emittente) {
                throw new RuntimeException('Il servizio dichiara un indirizzo diverso da quello configurato.');
            }
            foreach (['authorization_endpoint', 'token_endpoint', 'jwks_uri'] as $e) {
                if (! str_starts_with((string) ($c[$e] ?? ''), 'https://')) {
                    throw new RuntimeException("Il servizio non pubblica un indirizzo sicuro per $e.");
                }
            }

            return $c;
        });
    }

    private function chiavi(array $configurazione, bool $nuove = false): array
    {
        $chiave = 'oidc.chiavi.'.sha1($configurazione['jwks_uri']);
        if ($nuove) {
            Cache::forget($chiave);
        }
        $elenco = Cache::remember($chiave, now()->addHour(), fn () => $this->leggi($configurazione['jwks_uri']));
        $rsa = array_values(array_filter($elenco['keys'] ?? [], fn ($k) => ($k['kty'] ?? '') === 'RSA' && ($k['use'] ?? 'sig') === 'sig' && isset($k['kid']) && ($k['alg'] ?? 'RS256') === 'RS256'));
        if (! $rsa) {
            throw new RuntimeException('Il servizio non pubblica chiavi di firma utilizzabili.');
        }

        return JWK::parseKeySet(['keys' => $rsa], 'RS256');
    }

    private function leggi(string $url): array
    {
        return $this->risposta(fn () => Http::timeout(10)->connectTimeout(5)->withoutRedirecting()->acceptJson()->get($url));
    }

    private function risposta(callable $richiesta): array
    {
        try {
            $r = $richiesta();
        } catch (ConnectionException) {
            throw new RuntimeException('Il servizio di accesso non è raggiungibile.');
        }
        if (! $r->successful() || ! is_array($r->json())) {
            // Solo il codice di errore: la risposta potrebbe contenere dati personali.
            throw new RuntimeException('Risposta non valida dal servizio di accesso ('.$r->status().' '.Str::limit(preg_replace('/[^a-z_]/', '', (string) (is_string($r->json('error')) ? $r->json('error') : '')), 40).').');
        }

        return $r->json();
    }

    /** Prepara la richiesta e la lega a questa sessione. */
    public function indirizzo(string $fornitore, Request $request): string
    {
        $c = $this->configurazione($fornitore);
        $verificatore = Str::random(64);
        $dati = ['state' => Str::random(40), 'nonce' => Str::random(40), 'verificatore' => $verificatore, 'dal' => now()->getTimestamp()];
        $request->session()->put("accesso.oidc.$fornitore", $dati);
        $domini = self::domini();

        return $c['authorization_endpoint'].(str_contains($c['authorization_endpoint'], '?') ? '&' : '?').http_build_query([
            'response_type' => 'code', 'client_id' => impostazione("{$fornitore}_client"), 'redirect_uri' => self::ritorno($fornitore), 'scope' => self::AMBITI[$fornitore],
            'state' => $dati['state'], 'nonce' => $dati['nonce'], 'code_challenge' => JWT::urlsafeB64Encode(hash('sha256', $verificatore, true)), 'code_challenge_method' => 'S256',
        ] + ($fornitore === 'google' ? ['prompt' => 'select_account', 'hd' => count($domini) === 1 ? $domini[0] : '*'] : []), '', '&', PHP_QUERY_RFC3986);
    }

    /** Controlla la risposta e restituisce i dati firmati dal servizio. */
    public function identita(string $fornitore, Request $request): array
    {
        $attesa = $request->session()->pull("accesso.oidc.$fornitore"); // Vale per un solo tentativo.
        $state = $request->query('state');
        if (! $attesa || $attesa['dal'] < now()->subMinutes(self::MINUTI)->getTimestamp() || ! is_string($state) || ! hash_equals($attesa['state'], $state)) {
            throw new RuntimeException('Richiesta di accesso scaduta o non riconosciuta.');
        }
        $codice = $request->query('code');
        if (! is_string($codice) || $codice === '') {
            throw new RuntimeException('Accesso annullato o rifiutato dal servizio.');
        }
        $c = $this->configurazione($fornitore);
        $client = (string) impostazione("{$fornitore}_client");
        $segreto = (string) Segreti::leggi("{$fornitore}_segreto");
        $dati = ['grant_type' => 'authorization_code', 'code' => $codice, 'redirect_uri' => self::ritorno($fornitore), 'code_verifier' => $attesa['verificatore']];
        $http = Http::timeout(15)->connectTimeout(5)->withoutRedirecting()->acceptJson()->asForm();
        // In assenza di indicazioni lo standard prevede client_secret_basic.
        if (in_array('client_secret_basic', $c['token_endpoint_auth_methods_supported'] ?? ['client_secret_basic'], true)) {
            $http = $http->withBasicAuth(rawurlencode($client), rawurlencode($segreto));
        } else {
            $dati += ['client_id' => $client, 'client_secret' => $segreto];
        }
        $token = $this->risposta(fn () => $http->post($c['token_endpoint'], $dati))['id_token'] ?? null;
        if (! is_string($token)) {
            throw new RuntimeException('Il servizio non ha restituito l\'identità.');
        }

        return $this->verifica($token, $c, $client, $attesa['nonce']);
    }

    private function verifica(string $token, array $c, string $client, string $nonce): array
    {
        $kid = json_decode(JWT::urlsafeB64Decode(explode('.', $token)[0]), true)['kid'] ?? null;
        $chiavi = $this->chiavi($c);
        if (! is_string($kid) || ! isset($chiavi[$kid])) {
            $chiavi = $this->chiavi($c, true); // Il servizio può aver cambiato le chiavi.
        }
        JWT::$leeway = 60;
        JWT::$timestamp = now()->getTimestamp();
        try {
            $d = json_decode(json_encode(JWT::decode($token, $chiavi)), true); // Firma RS256, scadenza e validità.
        } catch (Throwable $e) {
            throw new RuntimeException('Identità non valida: '.class_basename($e).'.');
        } finally {
            JWT::$timestamp = null;
        }
        $destinatari = (array) ($d['aud'] ?? []);
        $emittenti = [$c['issuer'], ...($c['issuer'] === self::EMITTENTI['google'] ? ['accounts.google.com'] : [])];
        $errore = match (true) {
            ! in_array($d['iss'] ?? null, $emittenti, true) => 'emittente',
            ! in_array($client, $destinatari, true) || (count($destinatari) > 1 && ($d['azp'] ?? null) !== $client) || (isset($d['azp']) && $d['azp'] !== $client) => 'destinatario',
            ! isset($d['exp'], $d['iat']) => 'scadenza',
            ! is_string($d['nonce'] ?? null) || ! hash_equals($nonce, $d['nonce']) => 'nonce',
            ! is_string($d['sub'] ?? null) || $d['sub'] === '' => 'soggetto',
            default => null,
        };
        if ($errore) {
            throw new RuntimeException("Identità non valida: $errore.");
        }

        return $d;
    }

    /** @return Collection<int, User> utenze attive corrispondenti; più di una solo con SPID e CIE */
    public function utenti(string $fornitore, array $identita): Collection
    {
        return $fornitore === 'google' ? collect([$this->perGoogle($identita)])->filter() : $this->perCodiceFiscale((string) $identita['sub']);
    }

    private function perGoogle(array $d): ?User
    {
        // "hd" è firmato da Google; il parametro della richiesta è solo un suggerimento e non dà garanzie.
        if (! in_array(strtolower((string) ($d['hd'] ?? '')), self::domini(), true) || ! filter_var($d['email_verified'] ?? false, FILTER_VALIDATE_BOOL) || ! is_string($d['email'] ?? null)) {
            return null;
        }
        if ($nota = IdentitaEsterna::with('user')->where(['fornitore' => 'google', 'soggetto' => $d['sub']])->first()) {
            return $nota->user;
        }
        $u = $this->unico(User::where('attivo', true)->whereRaw('lower(email) = ?', [strtolower($d['email'])])->limit(2)->get());
        if (! $u || IdentitaEsterna::where(['fornitore' => 'google', 'user_id' => $u->id])->exists()) {
            return null; // L'utenza è già legata a un altro account Google.
        }
        IdentitaEsterna::create(['fornitore' => 'google', 'soggetto' => $d['sub'], 'user_id' => $u->id]);

        return $u;
    }

    /** Unico confronto: il codice fiscale dell'identità con quello dell'utenza o della sua scheda. */
    private function perCodiceFiscale(string $cf): Collection
    {
        $cf = preg_replace('/^TINIT-/', '', strtoupper(trim($cf)));
        if ($cf === '') {
            return collect();
        }
        $schede = fn ($q) => $q->whereRaw('upper(codice_fiscale) = ?', [$cf]);

        return User::where('attivo', true)->where(fn ($q) => $q->whereRaw('upper(codice_fiscale) = ?', [$cf])->orWhereHas('alunno', $schede)->orWhereHas('docente', $schede)->orWhereHas('genitore', $schede))->orderBy('id')->get();
    }

    private function unico(Collection $utenti): ?User
    {
        return $utenti->count() === 1 ? $utenti->first() : null;
    }
}
