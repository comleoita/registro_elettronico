<?php

namespace Tests\Feature;

use App\Mail\Messaggio;
use App\Models\Alunno;
use App\Models\Avviso;
use App\Models\ChiaveDueFattori;
use App\Models\CodiceMonouso;
use App\Models\Genitore;
use App\Models\IdentitaEsterna;
use App\Models\Impostazione;
use App\Models\LogAttivita;
use App\Models\User;
use App\Services\DueFattori;
use App\Services\OpenId;
use App\Support\CodiceFiscale;
use App\Support\Collegamento;
use App\Support\Segreti;
use App\Support\Totp;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SicurezzaAccessiTest extends TestCase
{
    private const PASSWORD = 'Registro2026';

    private const NUOVA = 'NuovaPassword1';

    private function utente(string $username): User
    {
        return User::firstWhere('username', $username);
    }

    private function entra(string $username, string $password = self::PASSWORD)
    {
        return $this->post('/login', ['username' => $username, 'password' => $password]);
    }

    /** Attiva il codice e restituisce chiave e codici di recupero. */
    private function conCodice(User $u): array
    {
        $servizio = app(DueFattori::class);
        $chiave = $servizio->prepara($u)->segreto;

        return [$chiave, $servizio->attiva($u, $this->codice($chiave, -1))];
    }

    private function codice(string $chiave, int $spostamento = 0): string
    {
        return Totp::codice($chiave, intdiv(now()->getTimestamp(), 30) + $spostamento);
    }

    // --- TOTP

    public function test_codici_della_rfc_6238(): void
    {
        $chiave = Totp::base32('12345678901234567890');
        $this->assertSame('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', $chiave);
        // Appendice B della RFC, ultime 6 cifre degli 8 pubblicati per SHA1.
        foreach ([59 => '287082', 1111111109 => '081804', 1111111111 => '050471', 1234567890 => '005924', 2000000000 => '279037', 20000000000 => '353130'] as $t => $atteso) {
            $this->assertSame($atteso, Totp::codice($chiave, intdiv($t, 30)));
        }
        $this->assertSame(1, Totp::passo($chiave, '287082', 89));
        $this->assertNull(Totp::passo($chiave, '287082', 120));
    }

    public function test_attivazione_e_accesso_con_codice(): void
    {
        $u = $this->come('docente.scienze');
        $this->get('/profilo/codice')->assertOk()->assertSee('<svg', false);
        $chiave = ChiaveDueFattori::find($u->id)->segreto;
        $this->post('/profilo/codice', ['codice' => '000000'])->assertSessionHasErrors('codice');
        $this->assertFalse(app(DueFattori::class)->attivo($u));
        $risposta = $this->post('/profilo/codice', ['codice' => $this->codice($chiave)])->assertRedirect('/profilo/codice/recupero');
        $recupero = $risposta->getSession()->get('recupero');
        $this->assertCount(10, $recupero);
        $this->get('/profilo/codice/recupero')->assertOk()->assertSee($recupero[0]);
        $this->get('/profilo/codice/recupero')->assertRedirect('/profilo'); // Una volta sola.
        // Nel database non c'è nulla in chiaro.
        $riga = DB::table('due_fattori')->where('user_id', $u->id)->first();
        $this->assertStringNotContainsString($chiave, $riga->segreto);
        $this->assertStringNotContainsString($recupero[0], json_encode(ChiaveDueFattori::find($u->id)->recupero));
        $this->post('/logout');

        $this->entra('docente.scienze')->assertRedirect('/accesso/codice');
        $this->assertGuest();
        $this->get('/registro')->assertRedirect('/login');
        // Il codice usato per attivare non vale una seconda volta.
        $this->post('/accesso/codice', ['codice' => $this->codice($chiave)])->assertSessionHasErrors('codice');
        $this->travel(30)->seconds();
        $this->post('/accesso/codice', ['codice' => $this->codice($chiave)])->assertRedirect();
        $this->assertAuthenticatedAs($u);
    }

    public function test_codici_di_recupero_monouso(): void
    {
        $u = $this->utente('docente.scienze');
        [, $recupero] = $this->conCodice($u);
        $this->entra('docente.scienze');
        $this->post('/accesso/codice', ['codice' => strtoupper($recupero[3])])->assertRedirect('/');
        $this->assertCount(9, ChiaveDueFattori::find($u->id)->recupero);
        $this->post('/logout');
        $this->entra('docente.scienze');
        $this->post('/accesso/codice', ['codice' => $recupero[3]])->assertSessionHasErrors('codice');
        $this->assertGuest();
    }

    public function test_limite_di_tentativi_del_codice_vale_per_utente(): void
    {
        [$chiave] = $this->conCodice($this->utente('docente.scienze'));
        $this->entra('docente.scienze');
        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$i"])->post('/accesso/codice', ['codice' => '000000'])->assertSessionHasErrors('codice');
        }
        $this->post('/accesso/codice', ['codice' => $this->codice($chiave)])->assertRedirect('/login');
        $this->entra('docente.scienze');
        $this->post('/accesso/codice', ['codice' => $this->codice($chiave)])->assertRedirect('/login');
        $this->assertGuest();
        $this->travel(16)->minutes();
        $this->entra('docente.scienze');
        $this->post('/accesso/codice', ['codice' => $this->codice($chiave)])->assertRedirect('/');
        $this->assertAuthenticated();
    }

    public function test_il_primo_passaggio_scade_e_non_sopravvive_al_cambio_password(): void
    {
        $u = $this->utente('docente.scienze');
        $this->conCodice($u);
        $this->get('/accesso/codice')->assertRedirect('/login');
        $this->entra('docente.scienze');
        $this->travel(11)->minutes();
        $this->get('/accesso/codice')->assertRedirect('/login');
        $this->entra('docente.scienze');
        $this->get('/accesso/codice')->assertOk();
        $u->fresh()->update(['password' => self::NUOVA]);
        $this->get('/accesso/codice')->assertRedirect('/login');
    }

    public function test_disattivazione_solo_con_password(): void
    {
        $u = $this->come('docente.scienze');
        $this->conCodice($u);
        $this->delete('/profilo/codice', ['password_codice' => 'sbagliata'])->assertSessionHasErrors('password_codice');
        $this->post('/profilo/codice/recupero', [])->assertSessionHasErrors('password_codice');
        $this->assertTrue(app(DueFattori::class)->attivo($u));
        $this->delete('/profilo/codice', ['password_codice' => self::PASSWORD])->assertRedirect('/profilo');
        $this->assertFalse(app(DueFattori::class)->attivo($u));
    }

    public function test_azzeramento_solo_della_dirigenza_e_registrato(): void
    {
        $u = $this->utente('docente.scienze');
        $dirigente = $this->utente('dirigente');
        $this->conCodice($u);
        $this->conCodice($dirigente);
        foreach (['segreteria', 'docente.italiano', 'genitore1'] as $chi) {
            $this->come($chi);
            $this->post("/utenti/{$u->id}/azzera-codice")->assertForbidden();
        }
        $this->come('vicedirigente');
        $this->post("/utenti/{$dirigente->id}/azzera-codice")->assertForbidden();
        $this->get('/utenti?q=pace')->assertSee('Azzera codice temporaneo');
        $this->post("/utenti/{$u->id}/azzera-codice")->assertRedirect();
        $this->assertFalse(app(DueFattori::class)->attivo($u));
        $this->assertTrue(app(DueFattori::class)->attivo($dirigente));
        $this->assertTrue(LogAttivita::where(['azione' => 'sicurezza', 'oggetto_id' => $u->id, 'user_id' => $this->utente('vicedirigente')->id])->exists());
        $this->artisan('registro:azzera-codice', ['utente' => 'dirigente'])->assertSuccessful();
        $this->assertFalse(app(DueFattori::class)->attivo($dirigente));
    }

    public function test_codice_obbligatorio_per_ruolo(): void
    {
        $this->come('segreteria');
        $this->put('/impostazioni/accessi/codice', ['ruoli' => []])->assertForbidden();
        $this->come('dirigente');
        $this->put('/impostazioni/accessi/codice', ['ruoli' => ['docente', 'inventato']])->assertSessionHasErrors();
        $this->put('/impostazioni/accessi/codice', ['ruoli' => ['docente']])->assertSessionHasNoErrors();
        $this->get('/')->assertOk();
        $this->post('/logout');
        $this->entra('docente.scienze');
        $this->get('/registro')->assertRedirect('/profilo/codice');
        $this->get('/avvisi')->assertRedirect('/profilo/codice');
        $this->get('/profilo/codice')->assertOk()->assertSee('completa l')->assertDontSee('class="campanella"', false);
        $this->post('/profilo/codice', ['codice' => $this->codice(ChiaveDueFattori::find(auth()->id())->segreto)]);
        $this->get('/registro')->assertOk();
        $this->come('genitore1');
        $this->get('/')->assertOk();
    }

    // --- Password dimenticata

    private function chiediPassword(string $chi): ?string
    {
        Mail::fake();
        $this->post('/password-dimenticata', ['chi' => $chi])->assertRedirect('/password-dimenticata')->assertSessionHas('ok');
        $url = Mail::sent(Messaggio::class)->first()?->collegamento;

        return $url ? parse_url($url, PHP_URL_PATH) : null;
    }

    public function test_password_dimenticata(): void
    {
        $u = $this->utente('genitore1');
        DB::table('sessions')->insert(['id' => 'vecchia', 'user_id' => $u->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);
        config(['session.driver' => 'database']);
        $url = $this->chiediPassword('Genitore1');
        config(['session.driver' => 'array']);
        $this->assertMatchesRegularExpression('#^/nuova-password/[a-f0-9]{48}$#', $url);
        $codice = basename($url);
        $this->assertDatabaseMissing('codici_monouso', ['impronta' => $codice]);
        $this->get($url)->assertOk();
        $dati = ['codice' => $codice, 'password' => self::NUOVA, 'password_confirmation' => self::NUOVA];
        $this->post('/nuova-password', ['password' => 'debole', 'password_confirmation' => 'debole'] + $dati)->assertSessionHasErrors('password');
        config(['session.driver' => 'database']);
        $this->post('/nuova-password', $dati)->assertRedirect('/login');
        config(['session.driver' => 'array']);
        $this->assertGuest();
        $this->assertDatabaseMissing('sessions', ['id' => 'vecchia']);
        // Monouso.
        $this->post('/nuova-password', ['password' => 'AltraPassword1', 'password_confirmation' => 'AltraPassword1'] + $dati)->assertRedirect('/password-dimenticata');
        $this->entra('genitore1');
        $this->assertGuest();
        $this->entra('genitore1', self::NUOVA)->assertRedirect('/');
    }

    public function test_il_collegamento_scade_e_uno_nuovo_annulla_il_precedente(): void
    {
        $primo = $this->chiediPassword('genitore1@example.org');
        $secondo = $this->chiediPassword('genitore1');
        $this->get($primo)->assertRedirect('/password-dimenticata');
        $this->get($secondo)->assertOk();
        $this->travel(61)->minutes();
        $this->get($secondo)->assertRedirect('/password-dimenticata');
        $this->post('/nuova-password', ['codice' => basename($secondo), 'password' => self::NUOVA, 'password_confirmation' => self::NUOVA])->assertRedirect('/password-dimenticata');
    }

    public function test_risposta_identica_se_l_utente_non_esiste(): void
    {
        $this->utente('genitore2')->update(['email' => 'genitore2@example.org']); // Mai confermata.
        $testi = [];
        foreach (['genitore1', 'inesistente', 'genitore2'] as $chi) {
            Mail::fake();
            $r = $this->post('/password-dimenticata', ['chi' => $chi]);
            $testi[] = [$r->status(), $r->headers->get('Location'), session('ok')];
            Mail::assertSentCount($chi === 'genitore1' ? 1 : 0);
        }
        $this->assertCount(1, array_unique($testi, SORT_REGULAR));
        // Dopo tre richieste per la stessa persona non parte altro, ma la risposta non cambia.
        $this->chiediPassword('genitore1');
        $this->chiediPassword('genitore1');
        $this->assertNull($this->chiediPassword('genitore1'));
    }

    public function test_il_collegamento_non_segue_l_host_della_richiesta(): void
    {
        Mail::fake();
        $this->call('POST', 'http://sito-falso.example/password-dimenticata', ['chi' => 'genitore1']);
        $this->assertStringStartsWith(config('app.url').'/', Mail::sent(Messaggio::class)->first()->collegamento);
    }

    public function test_utenza_disattivata_non_recupera(): void
    {
        $u = $this->utente('genitore1');
        $url = $this->chiediPassword('genitore1');
        $u->update(['attivo' => false]);
        $this->assertNull($this->chiediPassword('genitore1'));
        $this->assertSame(0, CodiceMonouso::where('user_id', $u->id)->where('impronta', hash('sha256', basename($url)))->whereNotNull('usato_il')->count());
        $this->post('/nuova-password', ['codice' => basename($url), 'password' => self::NUOVA, 'password_confirmation' => self::NUOVA])->assertRedirect('/password-dimenticata');
    }

    // --- Sessioni

    public function test_la_sessione_cambia_identificativo_a_ogni_passaggio(): void
    {
        $this->conCodice($this->utente('docente.scienze'));
        $this->get('/login');
        $prima = session()->getId();
        $this->entra('docente.scienze');
        $attesa = session()->getId();
        $this->assertNotSame($prima, $attesa);
        $this->travel(30)->seconds();
        $this->post('/accesso/codice', ['codice' => $this->codice(ChiaveDueFattori::first()->segreto)]);
        $this->assertNotSame($attesa, session()->getId());
        $this->assertNull(session('accesso.attesa'));
    }

    public function test_il_cambio_password_chiude_le_altre_sessioni(): void
    {
        $this->entra('docente.scienze');
        $this->get('/')->assertOk();
        // Password cambiata altrove: questa sessione non vale più, qualunque sia il driver.
        $this->utente('docente.scienze')->update(['password' => self::NUOVA]);
        $this->get('/')->assertRedirect('/login');
        $this->assertGuest();
        $this->entra('docente.scienze', self::NUOVA);
        $this->put('/password', ['attuale' => self::NUOVA, 'password' => 'AncoraNuova12', 'password_confirmation' => 'AncoraNuova12'])->assertRedirect('/');
        $this->get('/')->assertOk();
    }

    public function test_elenco_e_chiusura_delle_sessioni(): void
    {
        config(['session.driver' => 'database']);
        $riga = fn ($id, $u) => DB::table('sessions')->insert(['id' => $id, 'user_id' => $this->utente($u)->id, 'ip_address' => '10.1.2.3', 'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Firefox/140.0', 'payload' => '', 'last_activity' => now()->getTimestamp()]);
        $riga('sessione-mia', 'genitore1');
        $riga('sessione-altrui', 'genitore2');
        $this->come('genitore1');
        $this->get('/profilo')->assertOk()->assertSee('Firefox su Windows')->assertDontSee('sessione-mia');
        $impronta = fn ($id) => hash_hmac('sha256', $id, config('app.key'));
        $this->delete('/profilo/sessioni/'.$impronta('sessione-altrui'))->assertSessionHasErrors();
        $this->assertDatabaseHas('sessions', ['id' => 'sessione-altrui']);
        $this->delete('/profilo/sessioni/'.$impronta('sessione-mia'))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('sessions', ['id' => 'sessione-mia']);
        $riga('sessione-mia', 'genitore1');
        $this->delete('/profilo/sessioni');
        $this->assertDatabaseMissing('sessions', ['id' => 'sessione-mia']);
        $this->assertDatabaseHas('sessions', ['id' => 'sessione-altrui']);
    }

    // --- Email

    public function test_conferma_dell_email(): void
    {
        Mail::fake();
        $u = $this->come('genitore2');
        $this->post('/profilo/email', ['email' => 'mia@example.org'])->assertSessionHasErrors('password_email');
        $this->post('/profilo/email', ['email' => 'mia@example.org', 'password_email' => self::PASSWORD])->assertSessionHasNoErrors();
        $this->assertNull($u->fresh()->email);
        $m = Mail::sent(Messaggio::class)->first();
        $this->assertTrue($m->hasTo('mia@example.org'));
        $url = parse_url($m->collegamento, PHP_URL_PATH);
        // Un altro utente non può usare il collegamento, e aprirlo non basta.
        $this->come('genitore3');
        $this->get($url)->assertRedirect('/profilo');
        $this->post($url)->assertRedirect('/profilo');
        $this->assertNull($this->utente('genitore3')->email);
        $this->come('genitore2');
        $this->get($url)->assertOk()->assertSee('mia@example.org');
        $this->assertNull($u->fresh()->email);
        $this->post($url)->assertSessionHas('ok');
        $this->assertSame('mia@example.org', $u->fresh()->email);
        $this->assertNotNull($u->fresh()->email_verificata_il);
        $this->post($url)->assertSessionHasErrors();
        // Se l'indirizzo cambia in altro modo va confermato di nuovo.
        $u->fresh()->update(['email' => 'altra@example.org']);
        $this->assertNull($u->fresh()->email_verificata_il);
    }

    public function test_avvisa_il_vecchio_indirizzo(): void
    {
        Mail::fake();
        $this->come('genitore1');
        $this->post('/profilo/email', ['email' => 'nuova@example.org', 'password_email' => self::PASSWORD]);
        $this->post(parse_url(Mail::sent(Messaggio::class)->first()->collegamento, PHP_URL_PATH));
        Mail::assertSent(Messaggio::class, fn ($m) => $m->hasTo('genitore1@example.org') && $m->titolo === 'Il tuo indirizzo email è cambiato');
    }

    // --- Google, SPID e CIE con un servizio simulato

    private static $chiavePrivata;

    private const CF = 'RSSMRA80A01H501U';

    private function servizio(string $fornitore, array $identita, array $cambia = []): string
    {
        self::$chiavePrivata ??= openssl_pkey_new(['private_key_bits' => 2048] + (is_file($c = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf') ? ['config' => $c] : []));
        $rsa = openssl_pkey_get_details(self::$chiavePrivata)['rsa'];
        $emittente = OpenId::EMITTENTI[$fornitore];
        Impostazione::scrivi("{$fornitore}_client", 'client-prova');
        Segreti::scrivi("{$fornitore}_segreto", 'segreto-prova');
        Impostazione::scrivi("{$fornitore}_attivo", '1');
        Impostazione::scrivi('google_domini', 'scuola.edu.it');
        Cache::flush();
        $this->simula($emittente, $rsa, fn () => '');
        $rotta = $this->get("/accesso/$fornitore")->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith("$emittente/autorizza?", $rotta);
        parse_str(parse_url($rotta, PHP_URL_QUERY), $q);
        $this->assertSame('S256', $q['code_challenge_method']);
        $this->assertStringEndsWith("/accesso/$fornitore/ritorno", $q['redirect_uri']);
        $token = JWT::encode($identita + $cambia + ['iss' => $emittente, 'aud' => 'client-prova', 'nonce' => $q['nonce'], 'iat' => now()->getTimestamp(), 'exp' => now()->addMinutes(5)->getTimestamp()], self::$chiavePrivata, 'RS256', 'k1');
        $this->simula($emittente, $rsa, fn ($richiesta) => hash_equals($q['code_challenge'], JWT::urlsafeB64Encode(hash('sha256', $richiesta['code_verifier'], true))) && $richiesta->hasHeader('Authorization', 'Basic '.base64_encode('client-prova:segreto-prova')) ? $token : '');

        return "/accesso/$fornitore/ritorno?code=abc&state=".$q['state'];
    }

    private function simula(string $emittente, array $rsa, callable $token): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([
            '*/.well-known/openid-configuration' => Http::response(['issuer' => $emittente, 'authorization_endpoint' => "$emittente/autorizza", 'token_endpoint' => "$emittente/token", 'jwks_uri' => "$emittente/chiavi", 'token_endpoint_auth_methods_supported' => ['client_secret_basic']]),
            '*/chiavi' => Http::response(['keys' => [['kty' => 'RSA', 'kid' => 'k1', 'n' => JWT::urlsafeB64Encode($rsa['n']), 'e' => JWT::urlsafeB64Encode($rsa['e'])]]]),
            '*/token' => fn ($r) => Http::response(['access_token' => 'x', 'id_token' => $token($r)]),
        ]);
    }

    private function identitaGoogle(array $cambia = []): array
    {
        return $cambia + ['sub' => 'g-1', 'email' => 'Docente@scuola.edu.it', 'email_verified' => true, 'hd' => 'scuola.edu.it'];
    }

    public function test_accessi_esterni_spenti_finche_non_configurati(): void
    {
        foreach (['google', 'spid'] as $f) {
            $this->get("/accesso/$f")->assertNotFound();
            $this->get("/accesso/$f/ritorno?code=x&state=y")->assertNotFound();
        }
        $this->get('/login')->assertDontSee('SPID')->assertDontSee('Google');
    }

    public function test_accesso_con_google(): void
    {
        $u = $this->utente('docente.scienze');
        $u->update(['email' => 'docente@scuola.edu.it']);
        $this->get('/registro')->assertRedirect('/login');
        $ritorno = $this->servizio('google', $this->identitaGoogle());
        $this->get($ritorno)->assertRedirect(url('/registro')); // Torna dove stava andando.
        $this->assertAuthenticatedAs($u);
        $this->assertDatabaseHas('identita_esterne', ['user_id' => $u->id, 'soggetto' => 'g-1']);
        $this->post('/logout');
        // Il codice di ritorno non si riusa.
        $this->get($ritorno)->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_google_chiede_comunque_il_codice_temporaneo(): void
    {
        $u = $this->utente('docente.scienze');
        $u->update(['email' => 'docente@scuola.edu.it']);
        $this->conCodice($u);
        $this->get($this->servizio('google', $this->identitaGoogle()))->assertRedirect('/accesso/codice');
        $this->assertGuest();
    }

    public function test_google_rifiuta_identita_non_ammesse(): void
    {
        $u = $this->utente('docente.scienze');
        $u->update(['email' => 'docente@scuola.edu.it']);
        $prova = function (array $identita, array $cambia = []) {
            $this->get($this->servizio('google', $identita, $cambia))->assertRedirect('/login')->assertSessionHasErrors('username');
            $this->assertGuest();
        };
        $prova($this->identitaGoogle(['hd' => 'altra.edu.it']));
        $prova(array_diff_key($this->identitaGoogle(), ['hd' => 1]));
        $prova($this->identitaGoogle(['email_verified' => false]));
        $prova($this->identitaGoogle(['email' => 'sconosciuto@scuola.edu.it']));
        $prova($this->identitaGoogle(), ['aud' => 'un-altro-client']);
        $prova($this->identitaGoogle(), ['iss' => 'https://falso.example']);
        $prova($this->identitaGoogle(), ['nonce' => 'altro']);
        $prova($this->identitaGoogle(), ['exp' => now()->subMinutes(5)->getTimestamp()]);
        $utenti = User::count();
        // Email condivisa da due utenze: corrispondenza ambigua.
        $this->utente('docente.arte')->update(['email' => 'docente@scuola.edu.it']);
        $prova($this->identitaGoogle());
        $this->assertSame($utenti, User::count());
        $this->assertSame(0, IdentitaEsterna::count());
    }

    public function test_indirizzo_google_riassegnato_non_apre_la_vecchia_utenza(): void
    {
        $u = $this->utente('docente.scienze');
        $u->update(['email' => 'docente@scuola.edu.it']);
        IdentitaEsterna::create(['user_id' => $u->id, 'fornitore' => 'google', 'soggetto' => 'g-precedente']);
        $this->get($this->servizio('google', $this->identitaGoogle()))->assertRedirect('/login')->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_state_e_firma_errati(): void
    {
        $this->utente('docente.scienze')->update(['email' => 'docente@scuola.edu.it']);
        $url = $this->servizio('google', $this->identitaGoogle());
        $this->get(preg_replace('/state=.*/', 'state=falso', $url))->assertRedirect('/login');
        $this->get($url)->assertRedirect('/login'); // Il tentativo fallito ha consumato la richiesta.
        $this->assertGuest();
        // Token firmato con un'altra chiave.
        $buona = self::$chiavePrivata;
        $url = $this->servizio('google', $this->identitaGoogle());
        $altra = openssl_pkey_new(['private_key_bits' => 2048] + (is_file($c = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf') ? ['config' => $c] : []));
        $this->simula(OpenId::EMITTENTI['google'], openssl_pkey_get_details($altra)['rsa'], fn () => JWT::encode($this->identitaGoogle() + ['iss' => OpenId::EMITTENTI['google'], 'aud' => 'client-prova', 'nonce' => session('accesso.oidc.google.nonce'), 'iat' => now()->getTimestamp(), 'exp' => now()->addMinutes(5)->getTimestamp()], $altra, 'RS256', 'k1'));
        $this->get($url)->assertRedirect('/login'); // Le chiavi vere sono in cache.
        $this->assertGuest();
        $this->assertSame($buona, self::$chiavePrivata);
        $this->get('/accesso/google/ritorno?error=access_denied&state=x')->assertRedirect('/login');
    }

    public function test_accesso_con_spid_o_cie_per_codice_fiscale(): void
    {
        $this->assertTrue(CodiceFiscale::valido(self::CF));
        $u = $this->utente('genitore1');
        Genitore::where('user_id', $u->id)->update(['codice_fiscale' => self::CF]);
        $u->update(['cambio_password' => true]);
        $this->get($this->servizio('spid', ['sub' => 'TINIT-'.self::CF]))->assertRedirect('/');
        $this->assertAuthenticatedAs($u);
        $this->get('/')->assertOk(); // Non usa la password temporanea, quindi non deve cambiarla.
        $this->post('/logout');
        // Lo stesso codice fiscale su due utenze (per esempio docente e genitore): sceglie quale usare.
        $this->utente('docente.arte')->update(['codice_fiscale' => strtolower(self::CF)]);
        $this->get($this->servizio('spid', ['sub' => self::CF]))->assertRedirect('/accesso/scelta');
        $this->assertGuest();
        $this->get('/accesso/scelta')->assertOk()->assertSee('Docente')->assertSee('Genitore');
        $this->post('/accesso/scelta', ['utente' => $this->utente('dirigente')->id])->assertRedirect('/login');
        $this->post('/accesso/scelta', ['utente' => $this->utente('docente.arte')->id])->assertRedirect('/');
        $this->assertAuthenticatedAs($this->utente('docente.arte'));
        $this->post('/logout');
        $this->get('/accesso/scelta')->assertRedirect('/login');
        $this->utente('docente.arte')->update(['attivo' => false]);
        $this->get($this->servizio('spid', ['sub' => self::CF]))->assertRedirect('/');
        $this->post('/logout');
        $this->get($this->servizio('spid', ['sub' => 'non-un-codice']))->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_spid_sostituisce_il_codice_salvo_diversa_scelta(): void
    {
        $u = $this->utente('genitore1');
        $u->update(['codice_fiscale' => self::CF]);
        $this->conCodice($u);
        Impostazione::scrivi('due_fattori_non_con_spid', '0');
        $this->get($this->servizio('spid', ['sub' => self::CF]))->assertRedirect('/accesso/codice');
        Impostazione::scrivi('due_fattori_non_con_spid', '1');
        $this->get($this->servizio('spid', ['sub' => self::CF]))->assertRedirect('/');
        $this->assertAuthenticatedAs($u);
    }

    public function test_utenza_disattivata_non_entra_con_google(): void
    {
        $u = $this->utente('docente.scienze');
        IdentitaEsterna::create(['user_id' => $u->id, 'fornitore' => 'google', 'soggetto' => 'g-1']);
        $u->update(['attivo' => false]);
        $this->get($this->servizio('google', $this->identitaGoogle()))->assertRedirect('/login')->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    // --- Impostazioni

    public function test_segreti_cifrati_e_mai_mostrati(): void
    {
        $this->come('segreteria');
        $this->put('/impostazioni/accessi/google', [])->assertForbidden();
        $this->come('dirigente');
        $dati = ['google_client' => 'id-client', 'google_segreto' => 'segretissimo', 'google_domini' => 'Scuola.edu.it, studenti.scuola.edu.it', 'google_attivo' => 1];
        $this->put('/impostazioni/accessi/google', ['google_domini' => ''] + $dati)->assertSessionHasErrors('google_domini');
        $this->assertNull(old('google_segreto'));
        $this->put('/impostazioni/accessi/google', $dati)->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('segretissimo', DB::table('impostazioni')->where('chiave', 'google_segreto')->value('valore'));
        $this->assertSame(['scuola.edu.it', 'studenti.scuola.edu.it'], OpenId::domini());
        $this->get('/impostazioni/accessi')->assertOk()->assertDontSee('segretissimo');
        $this->get('/impostazioni/google')->assertOk()->assertDontSee('segretissimo')->assertSee('Già salvato');
        $this->assertStringNotContainsString('segretissimo', LogAttivita::all()->toJson());
        $this->post('/logout');
        $this->get('/login')->assertSee('Google');
        // Un segreto salvato non può essere dirottato verso un altro servizio.
        $this->come('dirigente');
        $this->put('/impostazioni/accessi/spid', ['spid_client' => 'a', 'spid_segreto' => 'b', 'spid_attivo' => 1])->assertSessionHasNoErrors();
        $this->put('/impostazioni/accessi/spid', ['spid_client' => 'a', 'spid_emittente' => 'https://altro.example', 'spid_attivo' => 1])->assertSessionHasErrors('spid_segreto');
        $this->put('/impostazioni/accessi/spid', ['spid_client' => 'a', 'spid_segreto' => 'c', 'spid_emittente' => 'http://altro.example', 'spid_attivo' => 1])->assertSessionHasErrors('spid_emittente');
    }

    public function test_solo_indirizzi_interni_negli_avvisi(): void
    {
        $this->assertSame('/circolari/1', Collegamento::relativo(url('/circolari/1')));
        $this->assertSame('/circolari/1?a=b', Collegamento::relativo(config('app.url').'/circolari/1?a=b'));
        foreach (['https://altro.example/x', '//altro.example', '/\\altro.example', 'javascript:alert(1)', url('/').'.altro.example/x', "/a\nb", '', null] as $u) {
            $this->assertNull(Collegamento::relativo($u), (string) $u);
        }
        $u = $this->come('genitore1');
        $a = Avviso::create(['user_id' => $u->id, 'evento' => 'altro', 'titolo' => 'x', 'url' => '/circolari', 'lotto' => 'x']);
        $this->get("/avvisi/{$a->id}/apri")->assertRedirect('/circolari');
        $this->come('genitore2');
        $this->get("/avvisi/{$a->id}/apri")->assertForbidden();
        $this->assertGreaterThan(0, Alunno::count());
    }
}
