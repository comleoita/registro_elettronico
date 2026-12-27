<?php

namespace Tests\Feature;

use App\Http\Api\Contratto;
use App\Models\Api\Token;
use App\Models\Impostazione;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\ApiTestCase;

class ApiAccessoTest extends ApiTestCase
{
    public function test_giro_completo_dalla_pagina_di_accesso(): void
    {
        $this->get($this->indirizzo())->assertRedirect('/login');
        $r = $this->post('/login', ['username' => 'genitore1', 'password' => 'Registro2026']);
        $this->assertStringContainsString('/sso/autorizza', $r->headers->get('Location'));
        $p = $this->consenso('genitore1');
        $this->assertSame(['st1', rtrim(config('app.url'), '/')], [$p['state'], $p['iss']]);
        $t = $this->scambia($p['code'])->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();
        $this->assertSame(['access_token', 'refresh_token', 'token_type', 'expires_in', 'scope'], array_keys($t));
        $this->assertSame([900, 'registro'], [$t['expires_in'], $t['scope']]);

        $r = $this->con($t['access_token'], 'GET', 'io')->assertOk()->assertJsonPath('dati.nome_utente', 'genitore1')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame([], $r->headers->getCookies(), 'Le API non usano cookie.');

        // Nel database ci sono solo le impronte.
        $this->assertSame(0, Token::whereIn('impronta', [$t['access_token'], $t['refresh_token']])->count());
        $this->assertSame(2, Token::whereIn('impronta', [hash('sha256', $t['access_token']), hash('sha256', $t['refresh_token'])])->count());
        // Il token dell'app non apre le altre porte.
        $this->withHeaders(['Authorization' => 'Bearer '.$t['access_token']])->getJson('/sso/utente')->assertUnauthorized();
        Auth::forgetGuards();
        $this->flushSession();
        $this->withHeaders(['Authorization' => 'Bearer '.$t['access_token']])->get('/profilo')->assertRedirect('/login');
    }

    public function test_si_puo_dire_di_no_e_il_consenso_si_chiede_sempre(): void
    {
        $this->assertSame('access_denied', $this->consenso('studente1', scelta: 'no')['error']);
        $this->come('studente1');
        $this->assertSame('interaction_required', $this->parametri($this->get($this->indirizzo(['prompt' => 'none'])))['error']);
        $this->post('/sso/consenso', ['richiesta' => 'inventata', 'scelta' => 'si'])->assertStatus(400);

        // La richiesta preparata per una persona non vale per un'altra, né dopo dieci minuti.
        $pagina = $this->get($this->indirizzo())->getContent();
        preg_match('/name="richiesta" value="([^"]+)"/', $pagina, $m);
        $this->come('genitore1');
        $this->post('/sso/consenso', ['richiesta' => $m[1], 'scelta' => 'si'])->assertStatus(400);
        $this->come('studente1');
        $this->travel(11)->minutes();
        $this->post('/sso/consenso', ['richiesta' => $m[1], 'scelta' => 'si'])->assertStatus(400);
    }

    public function test_pkce_obbligatorio_e_indirizzi_di_ritorno(): void
    {
        $this->come('studente1');
        foreach ([['code_challenge' => ''], ['code_challenge_method' => 'plain'], ['code_challenge' => 'corta']] as $x) {
            $this->assertSame('invalid_request', $this->parametri($this->get($this->indirizzo($x)))['error']);
        }
        $this->assertSame('invalid_scope', $this->parametri($this->get($this->indirizzo(['scope' => 'openid'])))['error']);
        foreach (['it.edu.scuolaprova.app:/altro', 'https://sito.example.org/ritorno', 'http://127.0.0.1.example.org/ritorno', 'http://127.0.0.1:99999999/altro'] as $ritorno) {
            $this->get($this->indirizzo(['redirect_uri' => $ritorno]))->assertStatus(400);
        }
        // Un programma di prova sul computer usa una porta qualsiasi.
        $locale = 'http://127.0.0.1:54321/ritorno';
        $this->scambia($this->consenso('studente1', ['redirect_uri' => $locale])['code'], ['redirect_uri' => $locale])->assertOk();

        foreach ([['code_verifier' => str_repeat('x', 50)], ['code_verifier' => ''], ['redirect_uri' => $locale], ['client_id' => 'altra']] as $x) {
            $codice = $this->consenso('studente1')['code'];
            $r = $this->scambia($codice, $x);
            $this->assertContains($r->status(), [400, 401]);
            $this->assertContains($r->json('error'), ['invalid_grant', 'invalid_client']);
        }
        $codice = $this->consenso('studente1')['code'];
        $this->travel(5)->minutes();
        $this->scambia($codice)->assertStatus(400);
    }

    public function test_codice_riusato_scollega_il_dispositivo(): void
    {
        $codice = $this->consenso('studente1')['code'];
        $t = $this->scambia($codice)->assertOk()->json();
        $this->scambia($codice)->assertStatus(400)->assertJson(['error' => 'invalid_grant']);
        $this->errore($this->con($t['access_token'], 'GET', 'io'), 401, 'token_non_valido');
        $this->rinnova($t['refresh_token'])->assertStatus(400);
    }

    public function test_rinnovo_a_rotazione_e_riuso(): void
    {
        $primo = $this->entra('studente1');
        $this->travel(16)->minutes();
        $this->errore($this->con($primo['access_token'], 'GET', 'io'), 401, 'token_scaduto')->assertHeader('WWW-Authenticate');
        $secondo = $this->rinnova($primo['refresh_token'])->assertOk()->json();
        $this->assertNotSame($primo['refresh_token'], $secondo['refresh_token']);
        $this->con($secondo['access_token'], 'GET', 'io')->assertOk();

        // Il vecchio token di rinnovo torna: o l'app o un ladro ne ha una copia, si chiude tutto.
        $this->rinnova($primo['refresh_token'])->assertStatus(400);
        $this->errore($this->con($secondo['access_token'], 'GET', 'io'), 401, 'token_non_valido');
        $this->rinnova($secondo['refresh_token'])->assertStatus(400);
        $this->assertStringContainsString('due volte', $this->dispositivo('studente1')->motivo);
        // Scambiare il token di accesso con quello di rinnovo non serve a nulla.
        $t = $this->scambia($this->consenso('docente.italiano')['code'])->json();
        $this->rinnova($t['access_token'])->assertStatus(400);
        $this->errore($this->con($t['refresh_token'], 'GET', 'io'), 401, 'token_non_valido');
    }

    public function test_scadenze_del_rinnovo(): void
    {
        $t = $this->entra('studente1');
        $this->travel(61)->days();
        $this->rinnova($t['refresh_token'])->assertStatus(400);
        // Anche usando l'app ogni giorno, dopo sei mesi si entra di nuovo.
        $this->travelBack();
        $this->travelTo(self::OGGI);
        $t = $this->entra('genitore1');
        foreach ([50, 100, 150] as $g) {
            $this->travelTo(now()->parse(self::OGGI)->addDays($g));
            $t = $this->rinnova($t['refresh_token'])->assertOk()->json();
        }
        $this->travelTo(now()->parse(self::OGGI)->addDays(181));
        $this->rinnova($t['refresh_token'])->assertStatus(400);
    }

    public function test_password_utenza_e_app_disattivate(): void
    {
        $u = User::firstWhere('username', 'docente.scienze');
        $t = $this->entra('docente.scienze');
        $u->update(['password' => Hash::make('UnaPasswordNuova2027')]);
        $this->errore($this->con($t['access_token'], 'GET', 'io'), 401, 'token_non_valido');
        $this->rinnova($t['refresh_token'])->assertStatus(400);

        $u = User::firstWhere('username', 'studente1');
        $t = $this->entra('studente1');
        $u->update(['attivo' => false]);
        $this->errore($this->con($t['access_token'], 'GET', 'io'), 401, 'token_non_valido');
        $this->rinnova($t['refresh_token'])->assertStatus(400);

        // Anche una modifica fatta senza passare dal modello si nota alla prima richiesta.
        $t = $this->entra('genitore1');
        DB::table('users')->where('username', 'genitore1')->update(['attivo' => false]);
        $this->errore($this->con($t['access_token'], 'GET', 'io'), 401, 'token_non_valido');

        $t = $this->entra('segreteria');
        $this->app_->update(['ruoli' => ['docente']]);
        $this->errore($this->con($t['access_token'], 'GET', 'io'), 401, 'token_non_valido');
        $t = $this->entra('docente.italiano');
        $this->app_->update(['attiva' => false]);
        $this->errore($this->con($t['access_token'], 'GET', 'io'), 401, 'token_non_valido');
    }

    public function test_accesso_da_completare_sul_sito(): void
    {
        $t = $this->entra('docente.italiano');
        DB::table('users')->where('username', 'docente.italiano')->update(['cambio_password' => true]);
        $r = $this->errore($this->con($t['access_token'], 'GET', 'io'), 403, 'accesso_da_completare');
        $this->assertStringStartsWith('http', $r->json('errore.indirizzo'));
        DB::table('users')->where('username', 'docente.italiano')->update(['cambio_password' => false]);
        $this->con($t['access_token'], 'GET', 'io')->assertOk();
        // Codice temporaneo obbligatorio per il ruolo: prima va attivato dal sito.
        Impostazione::scrivi('due_fattori_ruoli', 'docente');
        $this->errore($this->con($t['access_token'], 'GET', 'io'), 403, 'accesso_da_completare');
    }

    public function test_api_spente_per_impostazione_predefinita(): void
    {
        $t = $this->entra('studente1');
        Impostazione::where('chiave', 'api_attive')->delete();
        Impostazione::scrivi('api_attive', '0');
        $this->errore($this->con($t['access_token'], 'GET', 'io'), 503, 'api_spente');
        $this->errore($this->con(null, 'GET', 'io'), 503, 'api_spente');
        $this->errore($this->getJson('/api/openapi.json'), 503, 'api_spente');
        $this->rinnova($t['refresh_token'])->assertStatus(503);
        $this->come('studente1');
        $this->get($this->indirizzo())->assertStatus(400);
        $this->assertArrayNotHasKey('revocation_endpoint', $this->getJson('/.well-known/openid-configuration')->json() ?? []);
    }

    public function test_nessuna_rotta_senza_token(): void
    {
        $rotte = Contratto::rotte();
        $this->assertGreaterThan(130, count($rotte));
        foreach ($rotte as $r) {
            $percorso = preg_replace_callback('/\{(\w+)\}/', fn ($m) => $r['testi'][$m[1]][0] ?? '1', $r['percorso']);
            $this->errore($this->con(null, $r['metodo'], $percorso), 401, 'token_mancante');
            $this->errore($this->con(str_repeat('x', 64), $r['metodo'], $percorso), 401, 'token_non_valido');
        }
        // Il token nell'indirizzo o la sessione del sito non bastano.
        $this->errore($this->con(null, 'GET', 'io?access_token='.$this->entra('studente1')['access_token']), 401, 'token_mancante');
        $this->come('dirigente');
        $this->errore($this->getJson('/api/v1/io'), 401, 'token_mancante');
    }

    public function test_limite_di_richieste_e_indirizzi_inesistenti(): void
    {
        $t = $this->entra('studente1')['access_token'];
        $this->errore($this->con($t, 'GET', 'non-esiste'), 404, 'non_trovato');
        $this->errore($this->con($t, 'PUT', 'io'), 405, 'metodo_non_ammesso');
        for ($i = 0; $i < 120; $i++) {
            $r = $this->con($t, 'GET', 'io/dispositivi');
            if ($r->status() !== 200) {
                break;
            }
        }
        $this->assertGreaterThan(110, $i);
        $r = $this->errore($this->con($t, 'GET', 'io/dispositivi'), 429, 'troppe_richieste');
        $this->assertGreaterThan(0, (int) $r->headers->get('Retry-After'));
        $this->api('genitore1', 'GET', 'io')->assertOk();
        $this->travel(61)->seconds();
        $this->con($t, 'GET', 'io')->assertOk();
    }

    public function test_dispositivi_dal_profilo_dall_app_e_dalla_dirigenza(): void
    {
        $t = $this->entra('studente1');
        $d = $this->dispositivo('studente1');
        $this->api('studente1', 'GET', 'io/dispositivi')->assertJsonPath('dati.0.nome', 'Telefono di prova')->assertJsonPath('dati.0.questo', true);
        $this->api('genitore1', 'DELETE', "io/dispositivi/$d->id")->assertForbidden();
        $this->come('genitore1');
        $this->delete("/profilo/app/$d->id")->assertForbidden();
        $this->come('studente1');
        $this->get('/profilo')->assertOk()->assertSee('Telefono di prova')->assertDontSee($t['access_token']);
        $this->delete("/profilo/app/$d->id")->assertRedirect();
        $this->errore($this->con($t['access_token'], 'GET', 'io'), 401, 'token_non_valido');

        // Uscita chiesta dall'app.
        $t = $this->scambia($this->consenso('studente1')['code'])->json();
        $this->post('/sso/revoca', ['client_id' => 'app-prova', 'token' => $t['refresh_token']])->assertOk();
        $this->errore($this->con($t['access_token'], 'GET', 'io'), 401, 'token_non_valido');

        $a = $this->entra('docente.italiano');
        $b = $this->entra('genitore1');
        $this->come('docente.italiano');
        $this->delete('/impostazioni/api/dispositivi')->assertForbidden();
        $this->come('vicedirigente');
        $this->delete('/impostazioni/api/dispositivi/'.$this->dispositivo('docente.italiano')->id)->assertRedirect();
        $this->errore($this->con($a['access_token'], 'GET', 'io'), 401, 'token_non_valido');
        $this->con($b['access_token'], 'GET', 'io')->assertOk();
        $this->come('dirigente');
        $this->delete('/impostazioni/api/dispositivi')->assertRedirect();
        $this->errore($this->con($b['access_token'], 'GET', 'io'), 401, 'token_non_valido');
    }

    public function test_notifiche_push_solo_registrate(): void
    {
        $this->api('studente1', 'PUT', 'io/dispositivo/spinta', ['piattaforma' => 'android', 'token' => 'codice-del-telefono'])->assertOk();
        $this->assertStringNotContainsString('codice-del-telefono', (string) DB::table('api_dispositivi')->value('spinta_token'));
        $this->api('studente1', 'GET', 'io/dispositivi')->assertJsonPath('dati.0.spinta', true);
        $this->errore($this->api('studente1', 'PUT', 'io/dispositivo/spinta', ['piattaforma' => 'altro']), 422, 'dati_non_validi')->assertJsonStructure(['errore' => ['campi' => ['piattaforma', 'token']]]);
        $this->api('studente1', 'DELETE', 'io/dispositivo/spinta')->assertOk();
        $this->assertNull(DB::table('api_dispositivi')->value('spinta_token'));
    }

    public function test_impostazioni(): void
    {
        $this->come('segreteria');
        $this->get('/impostazioni/api')->assertForbidden();
        $this->come('vicedirigente');
        $this->get('/impostazioni/api')->assertOk()->assertSee('App di prova')->assertDontSee('data-modale="#nuova-app"', false);
        $this->put('/impostazioni/api', ['attive' => 0])->assertForbidden();
        $this->post('/impostazioni/api/app', [])->assertForbidden();
        $this->come('dirigente');
        $this->get('/impostazioni/api')->assertOk()->assertSee('data-modale="#nuova-app"', false);
        $this->get('/impostazioni/api/funzioni')->assertOk()->assertSee('alunni/{alunno}/voti');
        $this->put('/impostazioni/api', ['attive' => 0])->assertRedirect();
        $this->assertSame('0', impostazione('api_attive'));
        $this->put('/impostazioni/api', ['attive' => 1])->assertRedirect();
        $dati = ['nome' => 'Nuova', 'ruoli' => ['studente'], 'attiva' => 1];
        foreach (['http://sito.example.org/x', 'javascript:alert(1)', 'miaapp:/ritorno', 'https://a@b.it/x', 'https://sito.example.org/#x'] as $no) {
            $this->post('/impostazioni/api/app', $dati + ['ritorni' => $no])->assertSessionHasErrors('ritorni');
        }
        $this->post('/impostazioni/api/app', $dati + ['ritorni' => "it.edu.prova.app:/ritorno\r\nhttps://prova.edu.it/app"])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sso_applicazioni', ['nome' => 'Nuova', 'tipo' => 'app']);
        // Le app non si mescolano con i siti collegati.
        $this->get('/impostazioni/applicazioni')->assertDontSee('App di prova');
        $t = $this->entra('studente1');
        $this->come('dirigente');
        $this->delete('/impostazioni/api/app/'.$this->app_->id)->assertRedirect();
        $this->errore($this->con($t['access_token'], 'GET', 'io'), 401, 'token_non_valido');
    }
}
