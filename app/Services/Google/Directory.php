<?php

namespace App\Services\Google;

use App\Support\Segreti;
use App\Support\TrasportoGmail;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Directory API di Google Workspace, con un account di servizio che agisce per conto di un amministratore. */
class Directory
{
    public const AMBITI = [
        'https://www.googleapis.com/auth/admin.directory.user', 'https://www.googleapis.com/auth/admin.directory.orgunit',
        'https://www.googleapis.com/auth/admin.directory.group', 'https://www.googleapis.com/auth/admin.directory.group.member',
    ];

    private const BASE = 'https://admin.googleapis.com/admin/directory/v1/';

    private const TOKEN = 'https://oauth2.googleapis.com/token';

    public function configurata(): bool
    {
        return impostazione('google_admin') && impostazione('sso_dominio') && Segreti::leggi('google_servizio');
    }

    /** Salva solo ciò che serve del file scaricato da Google. */
    public static function salvaChiave(string $json): void
    {
        $d = json_decode($json, true);
        if (! is_array($d) || ($d['type'] ?? '') !== 'service_account' || ! is_string($d['client_email'] ?? null) || ! is_string($d['private_key'] ?? null) || ! openssl_pkey_get_private($d['private_key'])) {
            throw new RuntimeException('Il file non è la chiave JSON di un account di servizio.');
        }
        Segreti::scrivi('google_servizio', json_encode(['email' => $d['client_email'], 'chiave' => $d['private_key'], 'client_id' => (string) ($d['client_id'] ?? '')]));
        Cache::forever('google.versione', Str::random(8)); // I gettoni ottenuti con la chiave di prima non valgono più.
    }

    public static function clientId(): ?string
    {
        return json_decode((string) Segreti::leggi('google_servizio'), true)['client_id'] ?? null;
    }

    private static function memoria(string $utente, array $ambiti): string
    {
        return 'google.token.'.sha1(Cache::get('google.versione').'|'.$utente.'|'.implode(' ', $ambiti));
    }

    public function dimentica(?string $utente = null): void
    {
        Cache::forget(self::memoria($utente ?? impostazione('google_admin'), $utente ? [TrasportoGmail::AMBITO] : self::AMBITI));
    }

    /**
     * Gettone per agire a nome di un account del dominio.
     *
     * @param  list<string>  $ambiti
     */
    public function gettone(string $utente, array $ambiti = self::AMBITI): string
    {
        $chiave = self::memoria($utente, $ambiti);
        // In memoria cifrato e per meno tempo della sua durata.
        if ($t = Cache::get($chiave)) {
            return decrypt($t);
        }
        $s = json_decode((string) Segreti::leggi('google_servizio'), true) ?: throw new RuntimeException('Manca la chiave dell\'account di servizio.');
        $ora = time();
        $jwt = JWT::encode(['iss' => $s['email'], 'sub' => $utente, 'scope' => implode(' ', $ambiti), 'aud' => self::TOKEN, 'iat' => $ora, 'exp' => $ora + 3600], $s['chiave'], 'RS256');
        try {
            $r = Http::asForm()->timeout(20)->withoutRedirecting()->post(self::TOKEN, ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt]);
        } catch (ConnectionException) {
            throw new RuntimeException('Google non è raggiungibile.');
        }
        if (! $r->successful() || ! is_string($r->json('access_token'))) {
            throw new RuntimeException(match ($r->json('error')) {
                'unauthorized_client' => 'Google non riconosce la delega: nella console di amministrazione autorizza l\'ID client e gli ambiti indicati. Può servire qualche minuto.',
                'invalid_grant' => $utente === impostazione('google_admin') ? 'Google rifiuta la chiave o l\'amministratore indicato: controlla l\'indirizzo e l\'orologio del server.' : "Google non riconosce ancora $utente: se è appena stato creato riprova fra qualche minuto.",
                default => 'Google non ha accettato l\'accesso ('.$r->status().').',
            });
        }
        Cache::put($chiave, encrypt($r->json('access_token')), 3000);

        return $r->json('access_token');
    }

    /** @throws ErroreGoogle se Google rifiuta la singola operazione */
    public function chiama(string $metodo, string $percorso, array $dati = []): array
    {
        try {
            $r = Http::withToken($this->gettone(impostazione('google_admin')))->timeout(30)->withoutRedirecting()->acceptJson()
                ->retry([500, 2000, 5000], when: fn (Throwable $e) => method_exists($e, 'getCode') && in_array($e->getCode(), [429, 500, 502, 503], true), throw: false)
                ->send($metodo, self::BASE.$percorso, $metodo === 'GET' ? ['query' => $dati] : ($dati ? ['json' => $dati] : []));
        } catch (ConnectionException) {
            throw new RuntimeException('Google non è raggiungibile.');
        }
        if ($r->status() === 401) {
            $this->dimentica();
        }
        if (! $r->successful()) {
            throw new ErroreGoogle(Str::limit((string) ($r->json('error.message') ?: 'errore '.$r->status()), 250), $r->status());
        }

        return $r->json() ?? [];
    }

    /** Tutte le pagine di un elenco. */
    public function elenco(string $percorso, string $voce, array $filtri = []): array
    {
        $tutti = [];
        $pagina = null;
        do {
            $r = $this->chiama('GET', $percorso, $filtri + array_filter(['pageToken' => $pagina]));
            array_push($tutti, ...($r[$voce] ?? []));
            $pagina = $r['nextPageToken'] ?? null;
        } while ($pagina);

        return $tutti;
    }
}
