<?php

namespace Tests\Feature;

use App\Models\Impostazione;
use App\Models\Sso\Applicazione;
use App\Models\Sso\Concessione;
use App\Models\User;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Tests\TestCase;

class AccessoUnicoTest extends TestCase
{
    private const RITORNO = 'https://giornalino.example.org/ritorno?azione=accesso';

    private const VERIFICA = 'verificatore-abbastanza-lungo-per-la-prova-0123456789';

    private function app(array $dati = []): Applicazione
    {
        return Applicazione::create($dati + ['nome' => 'Giornalino', 'tipo' => 'sito', 'client_id' => 'prova', 'segreto' => hash('sha256', 'se:gr/eto'), 'ritorni' => [self::RITORNO], 'ruoli' => ['docente', 'studente'], 'attiva' => true]);
    }

    private function indirizzo(array $altri = []): string
    {
        return '/sso/autorizza?'.http_build_query($altri + ['response_type' => 'code', 'client_id' => 'prova', 'redirect_uri' => self::RITORNO, 'scope' => 'openid email profile', 'state' => 'st&1', 'nonce' => 'n1',
            'code_challenge' => JWT::urlsafeB64Encode(hash('sha256', self::VERIFICA, true)), 'code_challenge_method' => 'S256']);
    }

    private function parametri($risposta): array
    {
        $url = $risposta->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(self::RITORNO.'&', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $p);

        return $p;
    }

    private function token(string $codice, array $altri = [], string $segreto = 'se:gr/eto')
    {
        return $this->withHeaders(['Authorization' => 'Basic '.base64_encode('prova:'.rawurlencode($segreto))])->post('/sso/token', $altri + ['grant_type' => 'authorization_code', 'code' => $codice, 'redirect_uri' => self::RITORNO, 'code_verifier' => self::VERIFICA]);
    }

    public function test_accesso_completo_partendo_dalla_pagina_di_ingresso(): void
    {
        $this->app();
        $u = User::firstWhere('username', 'docente.italiano');
        $this->get($this->indirizzo())->assertRedirect('/login');
        $r = $this->post('/login', ['username' => $u->username, 'password' => 'Registro2026']);
        $this->assertStringContainsString('/sso/autorizza', $r->headers->get('Location'));
        $p = $this->parametri($this->get($r->headers->get('Location')));
        $this->assertSame('st&1', $p['state']);

        $t = $this->token($p['code'])->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();
        $chiavi = $this->getJson('/sso/chiavi')->assertOk()->json();
        $this->assertArrayNotHasKey('d', $chiavi['keys'][0]);
        JWT::$timestamp = now()->getTimestamp();
        $d = (array) JWT::decode($t['id_token'], JWK::parseKeySet($chiavi));
        JWT::$timestamp = null;
        $this->assertSame(['prova', 'n1', $u->username, 'docente', rtrim(config('app.url'), '/')], [$d['aud'], $d['nonce'], $d['preferred_username'], $d['ruolo'], $d['iss']]);
        $this->assertArrayNotHasKey('codice_fiscale', $d);
        $this->assertArrayNotHasKey('email', $d, 'Un indirizzo non confermato non va dichiarato al servizio.');
        $this->withHeaders(['Authorization' => 'Bearer '.$t['access_token']])->getJson('/sso/utente')->assertOk()->assertJson(['sub' => $d['sub']]);

        // Il codice vale una volta: riusato, cade anche il token già rilasciato.
        $this->token($p['code'])->assertStatus(400)->assertJson(['error' => 'invalid_grant']);
        $this->withHeaders(['Authorization' => 'Bearer '.$t['access_token']])->getJson('/sso/utente')->assertUnauthorized();
    }

    public function test_richieste_non_valide(): void
    {
        $this->app();
        $this->come('docente.italiano');
        // Mai rimandare a un indirizzo non registrato.
        $this->get($this->indirizzo(['redirect_uri' => 'https://altro.example.org/']))->assertStatus(400);
        $this->get($this->indirizzo(['client_id' => 'altro']))->assertStatus(400);
        $this->assertSame('invalid_scope', $this->parametri($this->get($this->indirizzo(['scope' => 'email'])))['error']);
        $this->assertSame('invalid_request', $this->parametri($this->get($this->indirizzo(['code_challenge_method' => 'plain'])))['error']);

        $codice = fn () => $this->parametri($this->get($this->indirizzo()))['code'];
        $this->token($codice(), [], 'sbagliato')->assertUnauthorized();
        $this->token($codice(), ['code_verifier' => 'altro'])->assertStatus(400);
        $this->token($codice(), ['redirect_uri' => 'https://altro.example.org/'])->assertStatus(400);
        $c = $codice();
        $this->travel(2)->minutes();
        $this->token($c)->assertStatus(400);
        $c = $codice();
        User::firstWhere('username', 'docente.italiano')->update(['attivo' => false]);
        $this->token($c)->assertStatus(400);
        $this->come('studente1');
        Applicazione::query()->update(['attiva' => false]);
        $this->get($this->indirizzo())->assertStatus(400);
    }

    public function test_chi_non_puo_entrare(): void
    {
        $a = $this->app();
        $this->assertSame('login_required', $this->parametri($this->get($this->indirizzo(['prompt' => 'none'])))['error']);
        $this->come('genitore1');
        $this->get($this->indirizzo())->assertForbidden()->assertSee('non è previsto');
        $this->assertSame(0, Concessione::count());

        // Per Google serve l'account associato e conta solo quello, mai l'email scelta dall'utente.
        $a->update(['tipo' => 'google']);
        $u = User::firstWhere('username', 'docente.italiano');
        $u->forceFill(['email' => 'dirigente@scuola.example', 'email_verificata_il' => now()])->saveQuietly();
        $this->come('docente.italiano');
        $this->get($this->indirizzo())->assertForbidden()->assertSee('non è ancora associato');
        $u->forceFill(['account_scuola' => 'clara.manzi@scuola.example'])->save();
        $this->come('docente.italiano');
        $t = $this->token($this->parametri($this->get($this->indirizzo()))['code'])->assertOk()->json();
        $this->withHeaders(['Authorization' => 'Bearer '.$t['access_token']])->getJson('/sso/utente')->assertJson(['email' => 'clara.manzi@scuola.example', 'email_verified' => true]);
    }

    public function test_password_temporanea_e_nuovo_accesso_richiesto(): void
    {
        $this->app();
        $u = User::firstWhere('username', 'docente.italiano');
        $u->update(['cambio_password' => true]);
        $this->come('docente.italiano');
        $this->get($this->indirizzo())->assertRedirect('/password');
        $r = $this->put('/password', ['attuale' => 'Registro2026', 'password' => 'NuovaPassword1', 'password_confirmation' => 'NuovaPassword1']);
        $this->assertStringContainsString('/sso/autorizza', $r->headers->get('Location'));
        $u->forceFill(['ultimo_accesso' => now()->subHour()])->saveQuietly();
        $this->come('docente.italiano');
        $this->get($this->indirizzo(['prompt' => 'login']))->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_gestione_solo_del_dirigente(): void
    {
        foreach (['segreteria', 'docente.italiano', 'genitore1'] as $chi) {
            $this->come($chi);
            $this->get('/impostazioni/servizi-collegati')->assertForbidden();
            $this->put('/utenti/1/account', ['account_scuola' => 'x@scuola.example'])->assertForbidden();
        }
        $this->come('dirigente');
        $dati = ['nome' => 'Google', 'tipo' => 'google', 'ruoli' => ['docente'], 'attiva' => '1'];
        $this->post('/impostazioni/servizi-collegati', $dati)->assertSessionHasErrors('ritorni');
        $this->post('/impostazioni/servizi-collegati', $dati + ['ritorni' => 'http://esempio.org/x'])->assertSessionHasErrors('ritorni');
        Impostazione::scrivi('google_attivo', '1');
        $this->post('/impostazioni/servizi-collegati', $dati + ['ritorni' => 'https://esempio.org/x'])->assertSessionHasErrors('attiva');
        Impostazione::scrivi('google_attivo', '0');
        $this->post('/impostazioni/servizi-collegati', $dati + ['ritorni' => "https://esempio.org/x\r\nhttps://esempio.org/y"])->assertSessionHasNoErrors();
        [, $segreto] = session('servizio');
        $a = Applicazione::firstOrFail();
        $this->assertSame([hash('sha256', $segreto), 2], [$a->segreto, count($a->ritorni)]);
        $this->get('/impostazioni/servizi-collegati')->assertOk()->assertSee($a->client_id);
        $this->get('/utenti')->assertOk()->assertSee('Account Google');

        $mio = User::firstWhere('username', 'docente.italiano');
        $mio->forceFill(['account_scuola' => 'altro.nome@scuola.example'])->save();
        $this->post('/impostazioni/servizi-collegati/account', ['dominio' => 'Scuola.example', 'ruoli_account' => ['docente']])->assertSessionHasNoErrors();
        $this->assertSame('altro.nome@scuola.example', $mio->fresh()->account_scuola);
        $this->assertNotNull(User::where('account_scuola', 'like', '%@scuola.example')->whereKeyNot($mio->id)->first());
        $this->assertNull(User::firstWhere('username', 'studente1')->account_scuola);
        $this->put('/utenti/1/account', ['account_scuola' => 'altro.nome@scuola.example'])->assertSessionHasErrors('account_scuola');
    }

    public function test_configurazione_pubblica(): void
    {
        $c = $this->getJson('/.well-known/openid-configuration')->assertOk()->json();
        $this->assertSame(rtrim(config('app.url'), '/'), $c['issuer']);
        $this->assertStringEndsWith('/sso/token', $c['token_endpoint']);
        $this->come('dirigente');
        $this->get('/sso/esci')->assertOk()->assertSee('Esci dal registro');
        $this->assertAuthenticated();
    }
}
