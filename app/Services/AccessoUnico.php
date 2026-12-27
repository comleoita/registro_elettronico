<?php

namespace App\Services;

use App\Models\Sso\Applicazione;
use App\Models\Sso\Concessione;
use App\Models\User;
use App\Support\Segreti;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/** Identità firmate per i servizi esterni (OpenID Connect, authorization code, RS256). */
class AccessoUnico
{
    public const AMBITI = ['openid', 'email', 'profile'];

    /** Ambito delle app installate: usare le API a nome della persona. */
    public const AMBITO_APP = 'registro';

    public const SECONDI_CODICE = 60;

    public const SECONDI_TOKEN = 600;

    public static function emittente(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    /** Fuori dalle prove in locale serve un indirizzo pubblico sicuro. */
    public static function utilizzabile(): bool
    {
        return str_starts_with(self::emittente(), 'https://') || app()->environment('local', 'testing');
    }

    private function chiave(): string
    {
        return Segreti::leggi('sso_chiave') ?? Cache::lock('sso.chiave', 20)->block(15, function () {
            if ($c = Segreti::leggi('sso_chiave')) {
                return $c;
            }
            $k = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            if (! $k || ! openssl_pkey_export($k, $pem)) {
                throw new RuntimeException('Il server non riesce a creare la chiave di firma: controlla la configurazione di OpenSSL.');
            }
            Segreti::scrivi('sso_chiave', $pem);

            return $pem;
        });
    }

    /** Chiave pubblica nel formato letto dai servizi. */
    public function chiavePubblica(): array
    {
        $rsa = openssl_pkey_get_details(openssl_pkey_get_private($this->chiave()))['rsa'];

        return ['kty' => 'RSA', 'use' => 'sig', 'alg' => 'RS256', 'kid' => substr(hash('sha256', $rsa['n']), 0, 24), 'n' => JWT::urlsafeB64Encode($rsa['n']), 'e' => JWT::urlsafeB64Encode($rsa['e'])];
    }

    /** Solo i dati richiesti e permessi: nessuna classe, data di nascita o codice fiscale. */
    public function dati(Applicazione $a, User $u, string $ambiti): array
    {
        $ambiti = explode(' ', $ambiti);
        // Codice diverso per ogni servizio: due siti non possono incrociare le persone.
        $d = ['sub' => hash_hmac('sha256', "sso|{$a->id}|{$u->id}", config('app.key'))];
        $email = $u->account_scuola ?: ($a->tipo !== 'google' && $u->email_verificata_il ? $u->email : null);
        if (in_array('email', $ambiti, true) && $email) {
            $d += ['email' => $email, 'email_verified' => true];
        }
        if (in_array('profile', $ambiti, true)) {
            $d += ['name' => trim("$u->nome $u->cognome"), 'given_name' => $u->nome, 'family_name' => $u->cognome, 'preferred_username' => $u->username, 'ruolo' => $u->ruolo->value];
        }

        return $d;
    }

    public function identita(Concessione $c): string
    {
        $ora = now()->getTimestamp();

        return JWT::encode($this->dati($c->applicazione, $c->user, $c->ambiti) + ['iss' => self::emittente(), 'aud' => $c->applicazione->client_id, 'iat' => $ora, 'exp' => $ora + 300, 'auth_time' => $c->accesso_il->getTimestamp()]
            + ($c->nonce !== null ? ['nonce' => $c->nonce] : []), $this->chiave(), 'RS256', $this->chiavePubblica()['kid']);
    }
}
