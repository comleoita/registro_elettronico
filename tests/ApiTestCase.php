<?php

namespace Tests;

use App\Http\Api\Contratto;
use App\Models\Api\Dispositivo;
use App\Models\Impostazione;
use App\Models\Sso\Applicazione;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;

/** Prove delle API: accesso con codice e PKCE come farebbe l'app, risposte confrontate con il contratto. */
abstract class ApiTestCase extends TestCase
{
    protected const RITORNO = 'it.edu.scuolaprova.app:/ritorno';

    protected const VERIFICA = 'verificatore-abbastanza-lungo-per-la-prova-0123456789';

    protected Applicazione $app_;

    /** @var array<string, array> token per nome utente */
    private array $token = [];

    protected function setUp(): void
    {
        parent::setUp();
        Impostazione::scrivi('api_attive', '1');
        $this->app_ = Applicazione::create(['nome' => 'App di prova', 'tipo' => 'app', 'client_id' => 'app-prova', 'segreto' => '', 'ritorni' => [self::RITORNO, 'http://127.0.0.1/ritorno'],
            'ruoli' => ['dirigente', 'vicedirigente', 'segreteria', 'docente', 'studente', 'genitore'], 'attiva' => true]);
    }

    protected function indirizzo(array $altri = []): string
    {
        return '/sso/autorizza?'.http_build_query($altri + ['response_type' => 'code', 'client_id' => 'app-prova', 'redirect_uri' => self::RITORNO, 'scope' => 'registro', 'state' => 'st1',
            'code_challenge' => JWT::urlsafeB64Encode(hash('sha256', self::VERIFICA, true)), 'code_challenge_method' => 'S256']);
    }

    protected function parametri(TestResponse $r, string $ritorno = self::RITORNO): array
    {
        $url = $r->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith($ritorno.'?', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $p);

        return $p;
    }

    /** Pagina di accesso e consenso: restituisce ciò che arriva all'app. */
    protected function consenso(string $username, array $altri = [], string $scelta = 'si'): array
    {
        $this->come($username);
        $pagina = $this->get($this->indirizzo($altri))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/name="richiesta" value="([^"]+)"/', $pagina, $m));
        $r = $this->post('/sso/consenso', ['richiesta' => html_entity_decode($m[1]), 'scelta' => $scelta]);
        Auth::forgetGuards();

        return $this->parametri($r, $altri['redirect_uri'] ?? self::RITORNO);
    }

    protected function scambia(string $codice, array $altri = []): TestResponse
    {
        Auth::forgetGuards();

        return $this->post('/sso/token', $altri + ['grant_type' => 'authorization_code', 'client_id' => 'app-prova', 'code' => $codice, 'redirect_uri' => self::RITORNO, 'code_verifier' => self::VERIFICA, 'nome_dispositivo' => 'Telefono di prova']);
    }

    protected function rinnova(string $token): TestResponse
    {
        return $this->post('/sso/token', ['grant_type' => 'refresh_token', 'client_id' => 'app-prova', 'refresh_token' => $token]);
    }

    protected function entra(string $username): array
    {
        return $this->token[$username] ??= $this->scambia($this->consenso($username)['code'])->assertOk()->json();
    }

    /** Dopo un salto nel tempo i token sono scaduti: si entra di nuovo. */
    protected function dimentica(): void
    {
        $this->token = [];
    }

    protected function dispositivo(string $username): Dispositivo
    {
        return Dispositivo::where('user_id', User::firstWhere('username', $username)->id)->latest('id')->first();
    }

    protected function con(?string $token, string $metodo, string $percorso, array $dati = [], array $file = []): TestResponse
    {
        // Senza sessione: conta solo il token.
        Auth::forgetGuards();
        $server = $this->transformHeadersToServerVars(array_filter(['Authorization' => $token ? 'Bearer '.$token : null, 'Accept' => 'application/json']));
        $url = str_starts_with($percorso, 'http') ? $percorso : '/api/v1/'.$percorso;
        $r = $metodo === 'GET' || $file
            ? $this->call($metodo, $url, $dati, [], $file, $server)
            : $this->call($metodo, $url, [], [], [], $server + ['CONTENT_TYPE' => 'application/json'], json_encode((object) $dati));
        Auth::forgetGuards();

        return $r;
    }

    /** Chiamata come farebbe l'app; se riesce, la risposta deve avere esattamente i campi dichiarati nel contratto. */
    protected function api(string $username, string $metodo, string $percorso, array $dati = [], array $file = []): TestResponse
    {
        $r = $this->con($this->entra($username)['access_token'], $metodo, $percorso, $dati, $file);
        if ($r->isOk() && str_contains((string) $r->headers->get('Content-Type'), 'json')) {
            $this->conforme($r, $metodo, $percorso);
        }

        return $r;
    }

    private function conforme(TestResponse $r, string $metodo, string $percorso): void
    {
        $percorso = preg_replace('~^.*/api/v1/~', '', strtok($percorso, '?'));
        $rotta = collect(Contratto::rotte())->first(fn ($x) => $x['metodo'] === $metodo && preg_match('~^'.preg_replace('/\\\\\{(\w+)\\\\\}/', '[^/]+', preg_quote($x['percorso'], '~')).'$~', $percorso)
            && ($x['testi'] || ! preg_match('~/[a-z-]+$~', $percorso) || str_ends_with($x['percorso'], basename($percorso))));
        $this->assertNotNull($rotta, "$metodo $percorso non è nel contratto");
        $risposta = json_decode($r->getContent(), true);
        $this->assertSame($rotta['pagine'] ? ['dati', 'meta'] : ['dati'], array_keys($risposta), "$metodo $percorso");
        $this->assertSame([], Contratto::differenze($risposta['dati'], $rotta['pagine'] ? "[{$rotta['risposta']}]" : $rotta['risposta']), "$metodo $percorso");
        if ($rotta['pagine']) {
            $this->assertSame(['pagina', 'per_pagina', 'totale', 'pagine'], array_keys($risposta['meta']));
        }
    }

    protected function errore(TestResponse $r, int $stato, string $codice): TestResponse
    {
        $this->assertSame([$stato, $codice], [$r->status(), $r->json('errore.codice')], substr($r->getContent(), 0, 500));
        $this->assertSame([], array_diff(array_keys($r->json('errore')), ['codice', 'messaggio', 'campi', 'indirizzo']));

        return $r;
    }
}
