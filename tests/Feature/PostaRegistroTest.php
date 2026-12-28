<?php

namespace Tests\Feature;

use App\Mail\Messaggio;
use App\Models\Impostazione;
use App\Services\Google\Directory;
use App\Services\Posta;
use App\Support\Segreti;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

/** Indirizzo riservato alle comunicazioni del registro: SMTP proprio oppure Google Workspace. */
class PostaRegistroTest extends TestCase
{
    /** @var list<Request> */
    private array $ricevute = [];

    private bool $gmail = false;

    private bool $delega = true;

    private array $account = [];

    private function peo(): void
    {
        foreach (['host' => 'smtp.scuola.it', 'mittente' => 'ufficiale@scuola.it'] as $k => $v) {
            Impostazione::scrivi(Posta::chiave('peo', $k), $v);
        }
    }

    private function google(): void
    {
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $pem);
        Directory::salvaChiave(json_encode(['type' => 'service_account', 'client_email' => 'r@p.iam.gserviceaccount.com', 'client_id' => '1', 'private_key' => $pem]));
        Impostazione::scrivi('google_admin', 'admin@scuola.edu.it');
        Impostazione::scrivi('sso_dominio', 'scuola.edu.it');
        Http::preventStrayRequests();
        Http::fake(function (Request $r) {
            if (str_starts_with($r->url(), 'https://oauth2.googleapis.com/')) {
                $chi = json_decode(base64_decode(strtr(explode('.', $r['assertion'])[1], '-_', '+/')), true);
                if (str_contains($chi['scope'], 'gmail') && ! $this->delega) {
                    return Http::response(['error' => 'unauthorized_client'], 401);
                }

                return Http::response(['access_token' => $chi['sub'].'|'.$chi['scope']]);
            }
            $this->ricevute[] = $r;
            if (str_contains($r->url(), 'gmail.googleapis.com')) {
                return $this->gmail ? Http::response(['id' => '1']) : Http::response(['error' => ['message' => 'Mail service not enabled']], 400);
            }
            if ($r->method() === 'GET') {
                $a = $this->account[basename(rawurldecode($r->url()))] ?? null;

                return $a ? Http::response($a) : Http::response(['error' => ['message' => 'Resource Not Found']], 404);
            }

            return Http::response([]);
        });
    }

    public function test_smtp_dedicato_solo_per_le_comunicazioni_del_registro(): void
    {
        Mail::fake();
        $this->peo();
        $posta = app(Posta::class);
        $this->come('dirigente');
        $this->get('/impostazioni/posta')->assertOk()->assertSee('Indirizzo email per le sole comunicazioni del registro')->assertSee('colleghi Google Workspace');
        $posta->invia('a@example.org', new Messaggio('Prima', ['x']));
        Mail::assertSent(Messaggio::class, fn ($m) => $m->hasFrom('ufficiale@scuola.it') && $m->mailer === 'registro_peo');

        $d = ['attiva' => 1, 'host' => 'smtp.altro.it', 'protezione' => 'starttls', 'mittente' => 'no-reply@scuola.it', 'utente' => 'u', 'password' => 'segreta'];
        $this->put('/impostazioni/posta/registro', ['registro' => ['host' => ''] + $d])->assertSessionHasErrors('registro.host');
        $this->assertFalse(Posta::separata());
        $this->put('/impostazioni/posta/registro', ['registro' => $d])->assertSessionHasNoErrors();
        $this->assertSame('segreta', Segreti::leggi('registro_posta_password'));
        $this->get('/impostazioni/posta')->assertOk()->assertDontSee('segreta');
        $posta->invia('b@example.org', new Messaggio('Avviso', ['x']));
        Mail::assertSent(Messaggio::class, fn ($m) => $m->hasTo('b@example.org') && $m->hasFrom('no-reply@scuola.it') && $m->mailer === 'registro_registro');
        // Le email protocollate restano sulla posta ufficiale.
        $posta->invia('c@example.org', new Messaggio('Protocollo', ['x']), 'peo');
        Mail::assertSent(Messaggio::class, fn ($m) => $m->hasTo('c@example.org') && $m->hasFrom('ufficiale@scuola.it'));

        // La password salvata non va a un server diverso.
        $this->put('/impostazioni/posta/registro', ['registro' => ['host' => 'smtp.terzo.it', 'password' => ''] + $d])->assertSessionHasErrors('registro.password');
        $this->put('/impostazioni/posta/registro', ['registro' => []])->assertSessionHasNoErrors();
        $posta->invia('d@example.org', new Messaggio('Dopo', ['x']));
        Mail::assertSent(Messaggio::class, fn ($m) => $m->hasTo('d@example.org') && $m->hasFrom('ufficiale@scuola.it'));
        $this->come('segreteria');
        $this->put('/impostazioni/posta/registro', ['registro' => $d])->assertForbidden();
    }

    public function test_google_crea_l_indirizzo_e_spedisce_senza_password(): void
    {
        $this->google();
        $dati = ['registro' => ['attiva' => 1, 'modo' => 'google', 'google' => 'No-Reply-Registro']];
        $this->come('vicedirigente');
        $this->put('/impostazioni/posta/registro', $dati)->assertForbidden();
        $this->come('dirigente');
        $this->get('/impostazioni/posta')->assertOk()->assertSee('no-reply-registro')->assertSee('gmail.send');
        $this->put('/impostazioni/posta/registro', ['registro' => ['google' => 'a@b'] + $dati['registro']])->assertSessionHasErrors('registro.google');

        // Senza autorizzazione a spedire non si crea nulla.
        $this->delega = false;
        $this->put('/impostazioni/posta/registro', $dati)->assertSessionHasErrors('registro.google');
        $this->assertSame([], $this->ricevute);
        $this->delega = true;
        // Un account di un'altra persona non si usa.
        $this->account = ['mario.rossi@scuola.edu.it' => ['primaryEmail' => 'mario.rossi@scuola.edu.it', 'name' => ['givenName' => 'Mario', 'familyName' => 'Rossi']]];
        $this->put('/impostazioni/posta/registro', ['registro' => ['google' => 'mario.rossi'] + $dati['registro']])->assertSessionHasErrors('registro.google');
        $this->assertFalse(Posta::separata());

        $this->put('/impostazioni/posta/registro', $dati)->assertSessionHasNoErrors();
        $creato = collect($this->ricevute)->first(fn ($r) => $r->method() === 'POST');
        $this->assertSame(['no-reply-registro@scuola.edu.it', false], [$creato['primaryEmail'], $creato['changePasswordAtNextLogin']]);
        $this->assertDatabaseMissing('impostazioni', ['valore' => $creato['password']]);
        $this->get('/impostazioni/posta')->assertSee('In attivazione');

        config(['mail.default' => 'log']); // Nessun'altra posta configurata.
        $posta = app(Posta::class);
        // La prova mostra l'errore di Google; gli invii veri aspettano senza andare persi.
        $this->post('/impostazioni/posta/registro/prova', ['destinatario' => 'x@example.org'])->assertSessionHasErrors();
        try {
            $posta->invia('x@example.org', new Messaggio('Prova', ['x']));
            $this->fail('Senza altra posta l\'errore deve arrivare alla coda.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Mail service not enabled', $e->getMessage());
        }
        $this->gmail = true;
        $posta->invia('genitore@example.org', new Messaggio('Avviso perché è così', ['x']));
        $ultima = end($this->ricevute);
        $this->assertSame(['Bearer no-reply-registro@scuola.edu.it|https://www.googleapis.com/auth/gmail.send'], $ultima->header('Authorization'));
        $testo = base64_decode(strtr($ultima['raw'], '-_', '+/'));
        $this->assertStringContainsString('no-reply-registro@scuola.edu.it', $testo);
        $this->assertStringContainsString('To: genitore@example.org', $testo);
        $this->assertSame('1', impostazione('registro_posta_google_pronta'));
        $this->get('/impostazioni/posta')->assertDontSee('In attivazione');
        // Il vicedirigente può salvare di nuovo lo stesso indirizzo, ma non crearne altri.
        $this->come('vicedirigente');
        $this->put('/impostazioni/posta/registro', $dati)->assertSessionHasNoErrors();
        $this->put('/impostazioni/posta/registro', ['registro' => ['google' => 'altro'] + $dati['registro']])->assertForbidden();
    }

    public function test_fino_al_primo_invio_di_google_si_usa_la_posta_ordinaria(): void
    {
        $this->google();
        $this->peo();
        config(['mail.mailers.registro_peo' => ['transport' => 'array']]);
        foreach (['attiva' => '1', 'modo' => 'google', 'google' => 'no-reply@scuola.edu.it', 'google_pronta' => '0'] as $k => $v) {
            Impostazione::scrivi("registro_posta_$k", $v);
        }
        Impostazione::scrivi('posta_host', null); // Resta il server del file di configurazione.
        config(['mail.default' => 'array']);
        $posta = app(Posta::class);
        $posta->invia('x@example.org', new Messaggio('Avviso', ['x']));
        $this->assertCount(1, app('mailer')->getSymfonyTransport()->messages());
        // Dopo il primo invio riuscito un errore non passa più dalla posta ufficiale.
        Impostazione::scrivi('registro_posta_google_pronta', '1');
        $this->expectException(RuntimeException::class);
        $posta->invia('x@example.org', new Messaggio('Avviso', ['x']));
    }
}
