<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ControllaUtente;
use App\Models\LogAttivita;
use App\Models\Sso\Applicazione;
use App\Models\Sso\Concessione;
use App\Models\User;
use App\Services\Accesso;
use App\Services\AccessoUnico;
use App\Services\Api\Dispositivi;
use Firebase\JWT\JWT;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** Dialogo con i servizi esterni che usano l'accesso del registro (OpenID Connect). */
class AccessoUnicoController extends Controller
{
    public function configurazione()
    {
        $e = AccessoUnico::emittente();
        $verso = fn ($rotta) => $e.route($rotta, [], false);

        $app = Dispositivi::attive();

        return response()->json([
            'issuer' => $e, 'authorization_endpoint' => $verso('sso.autorizza'), 'token_endpoint' => $verso('sso.token'), 'userinfo_endpoint' => $verso('sso.utente'), 'jwks_uri' => $verso('sso.chiavi'), 'end_session_endpoint' => $verso('sso.esci'),
            'response_types_supported' => ['code'], 'response_modes_supported' => ['query'], 'grant_types_supported' => ['authorization_code', ...($app ? ['refresh_token'] : [])], 'subject_types_supported' => ['pairwise'], 'id_token_signing_alg_values_supported' => ['RS256'],
            'scopes_supported' => [...AccessoUnico::AMBITI, ...($app ? [AccessoUnico::AMBITO_APP] : [])], 'token_endpoint_auth_methods_supported' => ['client_secret_basic', 'client_secret_post', ...($app ? ['none'] : [])], 'code_challenge_methods_supported' => ['S256'],
            'claims_supported' => ['sub', 'iss', 'aud', 'exp', 'iat', 'auth_time', 'nonce', 'email', 'email_verified', 'name', 'given_name', 'family_name', 'preferred_username', 'ruolo'],
        ] + ($app ? ['revocation_endpoint' => $verso('sso.revoca'), 'revocation_endpoint_auth_methods_supported' => ['none']] : []));
    }

    public function chiavi(AccessoUnico $sso)
    {
        return response()->json(['keys' => [$sso->chiavePubblica()]]);
    }

    public function autorizza(Request $request)
    {
        $q = fn (string $k) => is_string($request->query($k)) ? $request->query($k) : '';
        $app = Applicazione::where(['client_id' => $q('client_id'), 'attiva' => true])->first();
        // Finché servizio e indirizzo di ritorno non sono riconosciuti non si rimanda da nessuna parte.
        if (! $app || ! AccessoUnico::utilizzabile() || ($app->app() && ! Dispositivi::attive()) || ! $app->accetta($q('redirect_uri'))) {
            return $this->negato('Il servizio che chiede l\'accesso non è riconosciuto o non è attivo.', 400);
        }
        $rimanda = fn (array $d) => $this->rimanda($q('redirect_uri'), $q('state'), $d);
        $ambiti = array_values(array_intersect([...AccessoUnico::AMBITI, ...($app->app() ? [AccessoUnico::AMBITO_APP] : [])], explode(' ', $q('scope'))));
        $errore = match (true) {
            $q('response_type') !== 'code' => 'unsupported_response_type',
            ! in_array($app->app() ? AccessoUnico::AMBITO_APP : 'openid', $ambiti, true) => 'invalid_scope',
            $app->app() && $q('code_challenge') === '' => 'invalid_request', // Un'app installata non può tenere un segreto: serve PKCE.
            strlen($q('nonce')) > 500 => 'invalid_request',
            $q('code_challenge') !== '' && ($q('code_challenge_method') !== 'S256' || ! preg_match('/^[A-Za-z0-9_-]{43}$/', $q('code_challenge'))) => 'invalid_request',
            default => null,
        };
        if ($errore) {
            return $rimanda(['error' => $errore]);
        }
        $u = $request->user();
        $vecchio = $u && $this->daRipetere($request, $u);
        if (! $u || $vecchio) {
            if ($q('prompt') === 'none') {
                return $rimanda(['error' => 'login_required']);
            }
            if ($vecchio) {
                Auth::logout();
                $request->session()->invalidate();
            }

            return redirect()->guest(route('login'));
        }
        if ($motivo = $app->rifiuto($u)) {
            return $q('prompt') === 'none' ? $rimanda(['error' => 'access_denied']) : $this->negato($motivo, 403);
        }
        $dati = ['applicazione_id' => $app->id, 'user_id' => $u->id, 'ritorno' => $q('redirect_uri'), 'ambiti' => implode(' ', $ambiti), 'nonce' => $q('nonce') !== '' ? $q('nonce') : null, 'verifica' => $q('code_challenge') ?: null];
        if ($app->app()) {
            // Un'altra app installata potrebbe fingersi questa: la persona conferma sempre.
            return $q('prompt') === 'none' ? $rimanda(['error' => 'interaction_required']) : response()->view('sso.consenso', ['app' => $app, 'u' => $u, 'richiesta' => Crypt::encrypt(['dati' => $dati, 'stato' => $q('state'), 'dal' => now()->getTimestamp()])]);
        }

        return $rimanda(['code' => $this->concedi($app, $u, $dati)]);
    }

    private function rimanda(string $ritorno, string $stato, array $dati)
    {
        return redirect()->away($ritorno.(str_contains($ritorno, '?') ? '&' : '?').http_build_query($dati + ($stato !== '' ? ['state' => $stato] : []) + ['iss' => AccessoUnico::emittente()], '', '&', PHP_QUERY_RFC3986));
    }

    /** La richiesta è già stata controllata: torna cifrata dalla pagina e vale per la stessa persona, per pochi minuti. */
    public function conferma(Request $request)
    {
        $r = rescue(fn () => Crypt::decrypt((string) $request->input('richiesta')), report: false);
        $u = $request->user();
        $app = is_array($r) ? Applicazione::where('attiva', true)->find($r['dati']['applicazione_id'] ?? 0) : null;
        if (! $app?->app() || ! Dispositivi::attive() || $r['dati']['user_id'] !== $u->id || $r['dal'] < now()->subMinutes(10)->getTimestamp() || ! $app->accetta($r['dati']['ritorno']) || $app->rifiuto($u)) {
            return $this->negato('La richiesta non è più valida: torna all\'app e riprova.', 400);
        }

        return $this->rimanda($r['dati']['ritorno'], $r['stato'], $request->input('scelta') === 'si' ? ['code' => $this->concedi($app, $u, $r['dati'] + ['metodo' => $request->session()->get('accesso.metodo', 'password'), 'versione' => Accesso::versione($u)])] : ['error' => 'access_denied']);
    }

    private function concedi(Applicazione $app, User $u, array $dati): string
    {
        Concessione::where('scade_il', '<', now()->subHour())->delete();
        $codice = Str::random(64);
        Concessione::create($dati + [
            'codice' => hash('sha256', $codice), 'accesso_il' => $u->ultimo_accesso ?? now(), 'scade_il' => now()->addSeconds(AccessoUnico::SECONDI_CODICE),
        ]);
        LogAttivita::scrivi('login', $u, ['servizio esterno' => $app->nome]);

        return $codice;
    }

    /** Il servizio può chiedere di identificarsi di nuovo. */
    private function daRipetere(Request $request, $u): bool
    {
        $eta = (int) ($u->ultimo_accesso?->diffInSeconds(now(), true) ?? PHP_INT_MAX);
        $massima = $request->query('max_age');

        return ($request->query('prompt') === 'login' && $eta > 120) || (is_string($massima) && ctype_digit($massima) && $eta > max(120, (int) $massima));
    }

    private function negato(string $motivo, int $stato)
    {
        return response()->view('sso.negato', ['motivo' => $motivo], $stato);
    }

    public function token(Request $request, AccessoUnico $sso): JsonResponse
    {
        $p = fn (string $k) => is_string($request->post($k)) ? $request->post($k) : '';
        // Nell'intestazione Basic identificativo e segreto sono codificati come negli indirizzi.
        [$id, $segreto] = $request->getUser() !== null ? [rawurldecode($request->getUser()), rawurldecode((string) $request->getPassword())] : [$p('client_id'), $p('client_secret')];
        $chiave = 'sso|'.Str::limit($id, 60, '').'|'.$request->ip();
        $app = RateLimiter::tooManyAttempts($chiave, 20) ? null : Applicazione::where(['client_id' => $id, 'attiva' => true])->first();
        if ($app?->app()) {
            return $this->tokenApp($request, $app, $p, $sso);
        }
        if (! $app || ! hash_equals($app->segreto, hash('sha256', $segreto))) {
            RateLimiter::hit($chiave, 300);

            return $this->json(['error' => 'invalid_client'], 401)->header('WWW-Authenticate', 'Basic realm="registro"');
        }
        if ($p('grant_type') !== 'authorization_code') {
            return $this->json(['error' => 'unsupported_grant_type'], 400);
        }
        $token = Str::random(64);
        $c = DB::transaction(function () use ($app, $p, $token) {
            $c = Concessione::with('user')->where(['applicazione_id' => $app->id, 'codice' => hash('sha256', $p('code'))])->lockForUpdate()->first();
            if ($c?->usato) {
                $c->update(['token' => null]); // Codice riusato: forse intercettato, si revoca anche il token.

                return null;
            }
            $verifica = $c?->verifica;
            if (! $c || $c->scade_il->isPast() || $c->ritorno !== $p('redirect_uri') || ($verifica && ! hash_equals($verifica, JWT::urlsafeB64Encode(hash('sha256', $p('code_verifier'), true))))
                || ControllaUtente::bloccato($c->user) || $app->rifiuto($c->user)) {
                return null;
            }

            // Condizione ripetuta nell'aggiornamento: due richieste insieme non ottengono due token.
            return Concessione::whereKey($c->id)->where('usato', false)->update(['usato' => true, 'token' => hash('sha256', $token), 'scade_il' => now()->addSeconds(AccessoUnico::SECONDI_TOKEN)]) ? $c->fresh() : null;
        });
        if (! $c) {
            return $this->json(['error' => 'invalid_grant'], 400);
        }

        return $this->json(['access_token' => $token, 'token_type' => 'Bearer', 'expires_in' => AccessoUnico::SECONDI_TOKEN, 'scope' => $c->ambiti, 'id_token' => $sso->identita($c)]);
    }

    /** App installata: niente segreto, il codice vale solo con la verifica PKCE e il token di rinnovo cambia a ogni uso. */
    private function tokenApp(Request $request, Applicazione $app, callable $p, AccessoUnico $sso): JsonResponse
    {
        $dispositivi = app(Dispositivi::class);
        if (! Dispositivi::attive()) {
            return $this->json(['error' => 'temporarily_unavailable', 'error_description' => 'La scuola non ha attivato le API.'], 503);
        }
        // Molti telefoni escono dalla stessa rete della scuola: il limite è largo.
        $chiave = 'sso-app|'.$request->ip();
        if (RateLimiter::tooManyAttempts($chiave, 600)) {
            return $this->json(['error' => 'temporarily_unavailable'], 429)->header('Retry-After', RateLimiter::availableIn($chiave));
        }
        RateLimiter::hit($chiave, 60);
        if (! in_array($p('grant_type'), ['authorization_code', 'refresh_token'], true)) {
            return $this->json(['error' => 'unsupported_grant_type'], 400);
        }
        $c = null;
        if ($p('grant_type') === 'refresh_token') {
            $token = $dispositivi->rinnova($app, $p('refresh_token'), $request->ip());
        } else {
            [$c, $token] = $dispositivi->scambia($app, $p('code'), $p('redirect_uri'), $p('code_verifier'), trim($p('nome_dispositivo')), $request->ip()) ?? [null, null];
        }
        if (! $token) {
            return $this->json(['error' => 'invalid_grant'], 400);
        }

        return $this->json($token + ['token_type' => 'Bearer', 'expires_in' => Dispositivi::SECONDI_ACCESSO, 'scope' => AccessoUnico::AMBITO_APP]
            + ($c && in_array('openid', explode(' ', $c->ambiti), true) ? ['id_token' => $sso->identita($c)] : []));
    }

    /** Uscita dall'app (RFC 7009): la risposta è la stessa anche se il token non esiste. */
    public function revoca(Request $request, Dispositivi $dispositivi): JsonResponse
    {
        $app = Applicazione::where(['client_id' => (string) $request->string('client_id'), 'tipo' => 'app'])->first();
        if (! $app) {
            return $this->json(['error' => 'invalid_client'], 401);
        }
        $dispositivi->esci($app, (string) $request->string('token'));

        return $this->json([]);
    }

    public function utente(Request $request, AccessoUnico $sso): JsonResponse
    {
        $token = $request->bearerToken();
        $c = $token ? Concessione::with(['user', 'applicazione'])->where('token', hash('sha256', $token))->where('scade_il', '>', now())->first() : null;
        if (! $c || ! $c->applicazione->attiva || ControllaUtente::bloccato($c->user) || $c->applicazione->rifiuto($c->user)) {
            return $this->json(['error' => 'invalid_token'], 401)->header('WWW-Authenticate', 'Bearer error="invalid_token"');
        }

        return $this->json($sso->dati($c->applicazione, $c->user, $c->ambiti));
    }

    /** Uscita chiesta da un altro servizio: la persona conferma, così un sito non può disconnetterla di nascosto. */
    public function esci(Request $request)
    {
        return $request->user() ? view('sso.esci') : redirect()->route('login');
    }

    private function json(array $dati, int $stato = 200): JsonResponse
    {
        return response()->json($dati, $stato, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }
}
