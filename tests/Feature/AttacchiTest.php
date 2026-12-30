<?php

namespace Tests\Feature;

use App\Http\Controllers\AccessoController;
use App\Jobs\InviaRecuperoPassword;
use App\Mail\Messaggio;
use App\Models\Allegato;
use App\Models\Alunno;
use App\Models\Corsi\Annuncio;
use App\Models\Corsi\Elemento;
use App\Models\Nota;
use App\Models\Osservazione;
use App\Models\Scrutinio;
use App\Models\ScrutinioEsito;
use App\Models\User;
use App\Services\Posta;
use App\Support\TestoFormattato;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\ApiTestCase;

/** Attacchi provati uno per uno: iniezioni, script nei testi, ruoli, file, sessioni e password a tentativi. */
class AttacchiTest extends ApiTestCase
{
    private const SCRIPT = '"\'><script>alert(1)</script><img src=x onerror=alert(1)>';

    // --- Iniezioni SQL

    public static function iniezioni(): array
    {
        return [["' OR '1'='1"], ['") OR 1=1 --'], ["x' UNION SELECT username, password FROM users --"], ['1; DROP TABLE users; --'], ["\\' OR 1=1 #"]];
    }

    #[DataProvider('iniezioni')]
    public function test_le_iniezioni_restano_testo(string $x): void
    {
        $this->post('/login', ['username' => $x, 'password' => $x])->assertSessionHasErrors('username');
        $this->post('/login', ['username' => 'dirigente', 'password' => $x])->assertSessionHasErrors('username');
        $this->assertGuest();
        $utenti = User::count();
        $q = urlencode($x);
        $this->come('segreteria');
        foreach (['/utenti', '/studenti', '/genitori', '/docenti', '/circolari', '/certificati', '/magazzino/articoli', '/magazzino/beni', '/protocollo', '/libri/catalogo'] as $p) {
            $r = $this->get("$p?q=$q&cerca=$q&ruolo=$q&classe=$q&tipo=$q&stato=$q&ordine=$q&sort=$q&page=$q");
            $this->assertContains($r->getStatusCode(), [200, 302, 404], $p);
            $r->assertDontSee('$2y$', false)->assertDontSee('SQLSTATE');
        }
        $this->get("/studenti?q=$q")->assertOk()->assertDontSee(Alunno::first()->nominativo);
        $this->get('/studenti?q='.urlencode(Alunno::first()->cognome))->assertOk()->assertSee(Alunno::first()->nominativo);
        $this->api('segreteria', 'GET', 'studenti', ['q' => $x])->assertOk()->assertJsonCount(0, 'dati');
        $this->assertSame($utenti, User::count());
    }

    // --- Script nei testi

    public function test_uno_script_nei_campi_di_testo_non_parte(): void
    {
        $x = self::SCRIPT;
        $alunno = User::firstWhere('username', 'studente1')->alunno;
        $classe = $alunno->classe;
        $this->come('docente.italiano');
        $this->post("/registro/{$classe->id}/note", ['data' => '2026-12-10', 'tipo' => 'didattica', 'testo' => "NOTA $x", 'alunni' => [$alunno->id]])->assertSessionHasNoErrors();
        $this->assertSame(1, Nota::where('testo', 'like', 'NOTA%')->count());
        Osservazione::create(['classe_id' => $classe->id, 'alunno_id' => $alunno->id, 'autore_id' => auth()->id(), 'data' => '2026-12-10', 'testo' => "OSSERVA $x", 'visibile_famiglia' => true]);
        $annuncio = Annuncio::firstOrFail();
        $annuncio->update(['commenti' => true]);
        $this->come('studente1');
        $this->post("/corsi/annunci/{$annuncio->id}/commenti", ['testo' => "COMMENTO $x"])->assertSessionHasNoErrors();
        $s = Scrutinio::create(['classe_id' => $classe->id, 'periodo_id' => anno_corrente()->periodi[0]->id, 'stato' => 'chiuso', 'chiuso_il' => now(), 'pubblicato_il' => now()]);
        ScrutinioEsito::create(['scrutinio_id' => $s->id, 'alunno_id' => $alunno->id, 'comportamento' => 9, 'giudizio' => "GIUDIZIO $x"]);

        foreach (['genitore1', 'studente1', 'docente.italiano', 'dirigente'] as $chi) {
            $this->come($chi);
            foreach (["/famiglia/{$alunno->id}/note", "/famiglia/{$alunno->id}/scrutini", "/registro/{$classe->id}?data=2026-12-10", "/registro/{$classe->id}/studenti/{$alunno->id}", "/osservazioni?classe={$classe->id}", "/corsi/{$annuncio->corso_id}", "/scrutini/{$s->id}/alunni/{$alunno->id}"] as $p) {
                $this->get($p)->assertDontSee('<script>alert(1)', false)->assertDontSee('<img src=x', false);
            }
        }
        $this->come('genitore1');
        $this->get("/famiglia/{$alunno->id}/note")->assertOk()->assertSee("NOTA $x");
    }

    public static function formattati(): array
    {
        return [['<script>alert(1)</script>'], ['<img src=x onerror=alert(1)>'], ['<svg/onload=alert(1)>'], ['<a href="javascript:alert(1)">x</a>'], ['<a href="JaVa&#09;Script:alert(1)">x</a>'], ['<a href="data:text/html,<script>alert(1)</script>">x</a>'],
            ['<p style="background:url(javascript:alert(1))">x</p>'], ['<iframe srcdoc="<script>alert(1)</script>"></iframe>'], ['<math><mtext><table><mglyph><style><img src=x onerror=alert(1)></style></mglyph></table></mtext></math>'],
            ['<p onmouseover=alert(1)>x</p>'], ['<form action="https://altro.example"><input name=password></form>'], ['<noscript><p title="</noscript><img src=x onerror=alert(1)>"></noscript>'], ['<style>@import "https://altro.example/x"</style>']];
    }

    #[DataProvider('formattati')]
    public function test_i_testi_formattati_perdono_ogni_codice(string $x): void
    {
        foreach ([false, true] as $sito) {
            $dom = new \DOMDocument;
            @$dom->loadHTML('<?xml encoding="utf-8"?><div>'.TestoFormattato::pulisci("<p>Testo buono</p>$x", $sito).'</div>');
            $this->assertStringContainsString('Testo buono', $dom->textContent);
            foreach ($dom->getElementsByTagName('*') as $e) {
                $this->assertNotContains($e->nodeName, ['script', 'style', 'iframe', 'svg', 'math', 'form', 'input', 'object', 'embed', 'img']);
                foreach ($e->attributes as $a) {
                    $this->assertDoesNotMatchRegularExpression('/^on/i', $a->nodeName);
                    $this->assertDoesNotMatchRegularExpression('/script:|data:|url\(/i', $a->nodeValue);
                }
            }
        }
    }

    // --- Ruoli

    public function test_nessuno_sale_di_ruolo(): void
    {
        $ruoli = fn () => User::orderBy('id')->pluck('ruolo', 'id')->map->value->all();
        $prima = $ruoli();
        $dirigente = User::firstWhere('username', 'dirigente');
        $hash = $dirigente->password;
        foreach (['genitore1' => 'segreteria', 'studente1' => 'docente', 'docente.italiano' => 'dirigente', 'segreteria' => 'vicedirigente'] as $chi => $ruolo) {
            $u = $this->come($chi);
            $extra = ['ruolo' => $ruolo, 'user_id' => $dirigente->id, 'attivo' => 1, 'user' => ['ruolo' => $ruolo]];
            foreach (['/profilo/notifiche' => ['email' => []], '/password' => ['attuale' => 'Registro2026', 'password' => 'NuovaChiave2027', 'password_confirmation' => 'NuovaChiave2027']] as $p => $dati) {
                $this->put($p, $dati + $extra)->assertRedirect();
            }
            $this->post("/utenti/{$u->id}/ruolo", $extra)->assertForbidden();
            $this->post("/utenti/{$dirigente->id}/password")->assertForbidden();
            $this->post("/utenti/{$dirigente->id}/attiva")->assertForbidden();
            $this->post('/utenti', ['cognome' => 'Falso', 'nome' => 'Utente', 'codice_fiscale' => $this->fiscale('Falso', 'Utente')] + ['ruolo' => $chi === 'segreteria' ? 'dirigente' : $ruolo])->assertForbidden();
        }
        $this->assertSame($prima, $ruoli());
        $this->assertSame($hash, $dirigente->fresh()->password);
        // Il caso lecito: il dirigente nomina un vicario.
        $docente = User::firstWhere('username', 'docente.scienze');
        $this->come('dirigente');
        $this->post("/utenti/{$docente->id}/ruolo", ['ruolo' => 'vicedirigente'])->assertSessionHasNoErrors();
        $this->assertSame('vicedirigente', $docente->fresh()->ruolo->value);
    }

    // --- File

    /** File vero: quelli finti di Laravel ricavano il tipo dal nome e non dal contenuto. */
    private function file(string $nome, string $contenuto): UploadedFile
    {
        file_put_contents($p = tempnam(sys_get_temp_dir(), 'att'), $contenuto);

        return new UploadedFile($p, $nome, 'image/jpeg', null, true);
    }

    public function test_file_malevoli_nelle_consegne(): void
    {
        Storage::fake();
        $pdf = "%PDF-1.4\n%%EOF";
        $php = '<?php echo 1; ?>';
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
        $e = Elemento::where('tipo', 'compito')->firstOrFail();
        $this->come('studente1');
        $invia = fn ($nome, $contenuto) => $this->put("/corsi/elementi/{$e->id}/consegna", ['azione' => 'bozza', 'testo' => 'x', 'allegati' => [$this->file($nome, $contenuto)]]);
        foreach (['foto.php' => $php, 'foto.php.jpg' => $php, 'x.phtml' => $pdf, 'x.php' => $pdf, 'x.svg' => $svg, 'x.png' => $svg, 'x.txt' => '<html><script>alert(1)</script></html>', 'x.pdf' => "MZ\x90\0\x03\0\0\0"] as $nome => $contenuto) {
            $invia($nome, $contenuto)->assertSessionHasErrors();
        }
        $this->assertSame(0, Allegato::where('created_at', '>=', now())->where('nome', 'like', 'x.%')->count());
        foreach (['../../../../public/fuga.pdf' => 'fuga.pdf', '<img src=x onerror=alert(1)>.pdf' => null, 'pagina.html' => null, str_repeat('à', 300).'.pdf' => null] as $nome => $atteso) {
            $invia($nome, $pdf)->assertSessionHasNoErrors();
            $a = Allegato::latest('id')->first();
            $this->assertMatchesRegularExpression('#^allegati/\d{4}/\w{40}\.pdf$#', $a->percorso);
            $this->assertStringNotContainsString('/', $a->nome);
            $this->assertSame($atteso ?? $a->nome, $a->nome);
            $r = $this->get("/allegati/{$a->id}")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringStartsWith('attachment', $r->headers->get('Content-Disposition'));
            $this->assertSame('application/pdf', $r->headers->get('Content-Type'));
            $a->delete();
        }
        $this->get("/corsi/elementi/{$e->id}")->assertOk()->assertDontSee('<img src=x', false);
    }

    // --- Sessioni

    public function test_dopo_l_uscita_il_vecchio_cookie_non_vale(): void
    {
        config(['session.driver' => 'database']);
        $r = $this->post('/login', ['username' => 'genitore1', 'password' => 'Registro2026'])->assertRedirect('/');
        $cookie = $r->getCookie(config('session.cookie'));
        $this->assertSame([true, 'lax'], [$cookie->isHttpOnly(), $cookie->getSameSite()]);
        $id = $cookie->getValue();
        $riusa = function () use ($id) {
            auth()->forgetGuards();
            app('session')->forgetDrivers();

            return $this->withCookie(config('session.cookie'), $id)->get('/avvisi');
        };
        $riusa()->assertOk();
        $this->withCookie(config('session.cookie'), $id)->post('/logout')->assertRedirect('/login');
        $riusa()->assertRedirect('/login');
        config(['session.secure' => true]);
        $this->assertTrue($this->get('/login')->getCookie(config('session.cookie'))->isSecure());
    }

    /** Fuori dal gruppo "web" una scrittura non chiede il gettone contro le richieste da altri siti: sono solo servizi che si presentano con una firma o un codice proprio. */
    public function test_ogni_scrittura_chiede_il_gettone(): void
    {
        $senza = collect(Route::getRoutes())->filter(fn ($r) => array_intersect($r->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) && ! str_starts_with($r->uri(), 'api/v1/')
            && (! in_array('web', $r->gatherMiddleware(), true) || in_array('web', $r->excludedMiddleware(), true)))->map->uri()->unique()->sort()->values()->all();
        $this->assertSame(['accesso/{fornitore}/risposta', 'firme/programma/{id}', 'firme/programma/{id}/prepara', 'sso/revoca', 'sso/token', 'sso/utente', 'storage/{path}', 'telegram/webhook'], $senza);
    }

    // --- Password a tentativi

    private function tenta(string $chi, string $ip = '10.0.0.1', array $altri = []): string
    {
        $r = $this->withServerVariables(['REMOTE_ADDR' => $ip])->withHeaders($altri + ['Accept' => 'application/json'])->post('/login', ['username' => $chi, 'password' => 'Sbagliata2026']);
        $this->flushHeaders();

        return preg_replace('/\d+/', 'N', (string) $r->assertStatus(422)->json('errors.username.0'));
    }

    public function test_il_blocco_e_uguale_per_chi_non_esiste_e_non_si_aggira(): void
    {
        foreach (['docente.italiano', 'nessuno.esiste'] as $chi) {
            for ($i = 0; $i < 6; $i++) {
                $messaggi[$chi][] = $this->tenta($chi);
            }
        }
        $this->assertSame($messaggi['docente.italiano'], $messaggi['nessuno.esiste']);
        $this->assertSame(['Dati di accesso non corretti.', 'Troppi tentativi: riprova tra N secondi.'], array_slice($messaggi['nessuno.esiste'], 4));
        foreach ([[' DOCENTE.Italiano '], ['docente.italiano', '10.0.0.1', ['X-Forwarded-For' => '10.9.9.9', 'Client-IP' => '10.9.9.9']]] as $prova) {
            $this->assertStringStartsWith('Troppi tentativi', $this->tenta(...$prova));
        }
        // Chi è altrove entra: il blocco non chiude fuori la persona.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->post('/login', ['username' => 'docente.italiano', 'password' => 'Registro2026'])->assertRedirect('/');
    }

    /** Qualche database considera uguali due testi diversi: qui il confronto lo imita. */
    public function test_ogni_persona_ha_un_solo_conteggio(): void
    {
        $u = User::firstWhere('username', 'docente.italiano');
        $u->update(['email' => 'docente@example.org', 'email_verificata_il' => now()]);
        DB::connection()->getPdo()->sqliteCreateFunction('lower', fn ($v) => $v === null ? null : Str::lower(Str::ascii((string) $v)), 1);
        $cerca = fn ($chi) => (new \ReflectionMethod(AccessoController::class, 'riconosciuti'))->invoke(app(AccessoController::class), $chi, 'Registro2026')->count();
        $u->newQuery()->whereKey($u->id)->update(['username' => 'dòcente.italiano']);
        $this->assertSame([0, 1], [$cerca('docente.italiano'), $cerca('docente@example.org')]);

        $posta = $this->mock(Posta::class);
        $posta->shouldReceive('attiva')->andReturnTrue();
        $posta->shouldReceive('invia')->once()->withArgs(fn ($a, $m) => $a === 'docente@example.org' && $m instanceof Messaggio);
        (new InviaRecuperoPassword('docente.italiano'))->handle($posta);
        (new InviaRecuperoPassword('docente@example.org'))->handle($posta);
    }

    public function test_api_con_token_inventati_o_di_chi_e_uscito(): void
    {
        $this->errore($this->con(str_repeat('a', 40), 'GET', 'io'), 401, 'token_non_valido');
        $t = $this->entra('genitore1');
        $this->con($t['access_token'], 'GET', 'io')->assertOk();
        // Il codice di rinnovo non vale come token.
        $this->assertSame(401, $this->con($t['refresh_token'], 'GET', 'io')->getStatusCode());
    }

    /** Il proprietario legge i propri scrutini anche quando ce n'è uno pubblicato. */
    public function test_scrutini_pubblicati_dalle_api(): void
    {
        $a = User::firstWhere('username', 'studente1')->alunno;
        $s = Scrutinio::create(['classe_id' => $a->classe->id, 'periodo_id' => anno_corrente()->periodi[0]->id, 'stato' => 'chiuso', 'chiuso_il' => now(), 'pubblicato_il' => now()]);
        ScrutinioEsito::create(['scrutinio_id' => $s->id, 'alunno_id' => $a->id, 'comportamento' => 9, 'giudizio' => 'Buono']);
        $this->api('genitore1', 'GET', "alunni/{$a->id}/scrutini")->assertOk()->assertJsonPath('dati.0.periodo', 'Primo quadrimestre');
    }
}
