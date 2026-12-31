<?php

namespace Tests\Feature;

use App\Models\Impostazione;
use App\Models\User;
use App\Services\Cns;
use App\Services\IdentitaPropria;
use App\Services\MetodiAccesso;
use App\Services\RevocaCarta;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** SPID e CIE con la libreria della scuola e accesso con la CNS: certificati e servizi sono simulati. */
class IdentitaTest extends TestCase
{
    private const CF = 'RSSMRA80A01H501U';

    private string $cartella;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cartella = storage_path('framework/testing/identita-'.getmypid().'-'.bin2hex(random_bytes(3)));
        config(['registro.identita.cartella' => $this->cartella]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->cartella);
        parent::tearDown();
    }

    private static function openssl(string $cn, string $estensioni = ''): array
    {
        $f = tempnam(sys_get_temp_dir(), 'cnf');
        file_put_contents($f, "[req]\ndistinguished_name=dn\nx509_extensions=v3\n[dn]\n[v3]\nbasicConstraints=CA:FALSE\n$estensioni\n");
        $o = ['config' => $f, 'digest_alg' => 'sha256', 'private_key_bits' => 2048, 'x509_extensions' => 'v3'];
        $chiave = openssl_pkey_new($o);
        $c = openssl_csr_sign(openssl_csr_new(['commonName' => $cn, 'countryName' => 'IT'], $chiave, $o), null, $chiave, 3650, $o, 7);
        openssl_x509_export($c, $pem);
        unlink($f);

        return [$chiave, $pem];
    }

    /** Come lascia le cose l'installazione della libreria. */
    private function propria(): array
    {
        [$spid, $c1] = self::openssl('Scuola SPID');
        [$cie, $c2] = self::openssl('Scuola CIE');
        File::ensureDirectoryExists($this->cartella.'/cert');
        File::put($this->cartella.'/cert/spid-sp.crt', $c1);
        File::put($this->cartella.'/cert/cie-sp.crt', $c2);
        File::put($this->cartella.'/spid-php-proxy.json', '{}');
        foreach (['spid_modo' => 'propria', 'spid_attivo' => '1', 'spid_propria_indirizzo' => 'https://accesso.scuola.test'] as $k => $v) {
            Impostazione::scrivi($k, $v);
        }

        return ['spid' => $spid, 'cie' => $cie];
    }

    /** Parte dalla pagina di accesso e simula la risposta firmata della libreria. */
    private function entra(string $chi, $chiave, array $cambia = [], ?string $stato = null, bool $invia = true)
    {
        $url = $this->get("/accesso/$chi")->assertRedirect()->headers->get('Location');
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $d = $cambia + ['iss' => 'accesso.scuola.test', 'aud' => $q['redirect_uri'], 'iat' => now()->getTimestamp(), 'exp' => now()->addMinutes(2)->getTimestamp(), 'data' => ['fiscalNumber' => 'TINIT-'.self::CF]];
        $dopo = $this->post("/accesso/$chi/risposta", ['data' => JWT::encode($d, $chiave, 'RS256'), 'state' => $stato ?? $q['state']])->assertStatus(303)->headers->get('Location');

        return $invia ? $this->get($dopo) : $dopo;
    }

    public function test_spid_e_cie_installati_a_scuola(): void
    {
        $chiavi = $this->propria();
        $u = User::firstWhere('username', 'genitore1');
        $u->update(['codice_fiscale' => self::CF]);
        $this->get('/login')->assertOk()->assertSee('Entra con SPID')->assertSee('Entra con CIE')->assertDontSee('Entra con CNS')->assertDontSee('Si apre la pagina del Ministero');

        $url = $this->get('/accesso/cie')->headers->get('Location');
        $this->assertStringStartsWith('https://accesso.scuola.test/proxy.php?action=login&idp=CIE&client_id=registro', $url);
        $this->assertStringStartsWith('https://accesso.scuola.test/proxy-home.php?', $this->get('/accesso/spid')->headers->get('Location'));

        foreach (['spid', 'cie'] as $chi) {
            $ritorno = $this->entra($chi, $chiavi[$chi], invia: false);
            $this->get($ritorno)->assertRedirect('/');
            $this->assertAuthenticatedAs($u);
            $this->post('/logout');
            $this->get($ritorno)->assertRedirect('/login'); // Non si riusa.
            $this->assertGuest();
        }
    }

    public function test_risposte_non_valide_rifiutate(): void
    {
        $chiavi = $this->propria();
        User::firstWhere('username', 'genitore1')->update(['codice_fiscale' => self::CF]);
        $prova = function (...$x) {
            $this->entra(...$x)->assertRedirect('/login')->assertSessionHasErrors('username');
            $this->assertGuest();
        };
        $prova('spid', self::openssl('Altro')[0]);
        $prova('spid', $chiavi['cie']); // Firmata con il certificato dell'altro servizio.
        $prova('spid', $chiavi['spid'], ['aud' => 'https://altro.test/']);
        $prova('spid', $chiavi['spid'], ['iss' => 'altro.test']);
        $prova('spid', $chiavi['spid'], ['exp' => now()->subMinutes(5)->getTimestamp()]);
        $prova('spid', $chiavi['spid'], ['data' => []]);
        $prova('spid', $chiavi['spid'], [], str_repeat('x', 40));
        $prova('spid', $chiavi['spid'], ['data' => ['fiscalNumber' => 'VRDLGU80A01H501X']]);
        $this->get('/accesso/spid/ritorno')->assertRedirect('/login');
        // Con il gateway del Ministero la risposta diretta non esiste.
        Impostazione::scrivi('spid_modo', 'ministero');
        $this->post('/accesso/spid/risposta', ['data' => 'x', 'state' => 'x'])->assertNotFound();
    }

    public function test_impostazioni_gateway_e_installazione_si_escludono(): void
    {
        $this->come('dirigente');
        $this->put('/impostazioni/accessi/propria', ['spid_propria_indirizzo' => 'http://accesso.scuola.test'])->assertSessionHasErrors('spid_propria_indirizzo');
        $this->put('/impostazioni/accessi/propria', ['spid_propria_indirizzo' => str_replace('http://', 'https://', config('app.url'))])->assertSessionHasErrors('spid_propria_indirizzo');
        $this->put('/impostazioni/accessi/propria', ['spid_propria_indirizzo' => 'https://accesso.scuola.test', 'propria_attiva' => 1])->assertSessionHasErrors('propria_attiva');
        $this->propria();
        Impostazione::scrivi('spid_modo', 'ministero');
        $this->put('/impostazioni/accessi/propria', ['spid_propria_indirizzo' => 'https://accesso.scuola.test/', 'propria_attiva' => 1])->assertSessionHasNoErrors();
        $this->assertSame('propria', impostazione('spid_modo'));
        $this->get('/impostazioni/accessi')->assertOk()->assertSee('Installata la versione');
        $this->put('/impostazioni/accessi/spid', ['spid_client' => 'c', 'spid_segreto' => 's', 'spid_attivo' => 1])->assertSessionHasNoErrors();
        $this->assertSame('ministero', impostazione('spid_modo'));
        $this->assertSame(['spid', 'cie'], array_keys(app(MetodiAccesso::class)->attivi()));
        $this->come('segreteria');
        $this->put('/impostazioni/accessi/cns', [])->assertForbidden();
    }

    private function cartaCns(string $cn = self::CF.'/1234567890123456.abcDEF', string $politica = '1.3.76.16.2.1'): string
    {
        return self::openssl($cn, "extendedKeyUsage=clientAuth\ncertificatePolicies=$politica")[1];
    }

    public function test_accesso_con_la_cns(): void
    {
        $this->travelBack(); // I certificati di prova valgono da adesso.
        $this->get('/accesso/cns')->assertNotFound();
        $this->come('dirigente');
        $this->put('/impostazioni/accessi/cns', ['cns_indirizzo' => 'https://cns.scuola.test', 'cns_attivo' => 1])->assertSessionHasNoErrors();
        $this->post('/logout');
        $u = User::firstWhere('username', 'docente.arte');
        $u->update(['codice_fiscale' => self::CF]);
        $this->get('/login')->assertSee('Entra con CNS');
        $server = ['SSL_CLIENT_VERIFY' => 'SUCCESS', 'SSL_CLIENT_CERT' => $this->cartaCns()];
        $revoca = 'valido';
        $this->mock(RevocaCarta::class)->shouldReceive('stato')->andReturnUsing(function () use (&$revoca) {
            return $revoca;
        });

        $url = $this->get('/accesso/cns')->headers->get('Location');
        $this->assertStringStartsWith('https://cns.scuola.test/accesso/cns/carta?stato=', $url);
        $ritorno = $this->call('GET', $url, server: $server)->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(rtrim(config('app.url'), '/').'/accesso/cns/ritorno?codice=', $ritorno);
        $this->get($ritorno)->assertRedirect('/');
        $this->assertAuthenticatedAs($u);
        $this->post('/logout');
        $this->get($ritorno)->assertRedirect('/login');

        $rifiutata = function (string $url, array $server) {
            $this->assertStringContainsString('/login?cns=errore', $this->call('GET', $url, server: $server)->headers->get('Location'));
            $this->assertGuest();
        };
        $url = $this->get('/accesso/cns')->headers->get('Location');
        $rifiutata($url, ['SSL_CLIENT_VERIFY' => 'FAILED:unable to verify'] + $server);
        // Chi visita può scrivere solo intestazioni, che il server consegna con il prefisso HTTP_.
        $rifiutata($url, ['HTTP_SSL_CLIENT_VERIFY' => 'SUCCESS', 'HTTP_SSL_CLIENT_CERT' => $server['SSL_CLIENT_CERT']]);
        $rifiutata(str_replace('https://cns.scuola.test', rtrim(config('app.url'), '/'), $url), $server);
        $this->get('/login?cns=errore')->assertOk()->assertSee('La carta non è stata letta');
        // Revocata, o senza risposta dall'ente: non si entra.
        foreach (['revocato' => ['revocata', 'è stata revocata'], 'ignoto' => ['controllo', 'Non è stato possibile controllare']] as $revoca => [$codice, $testo]) {
            $this->assertStringContainsString("/login?cns=$codice", $this->call('GET', $url, server: $server)->headers->get('Location'));
            $this->get(rtrim(config('app.url'), '/')."/login?cns=$codice")->assertSee($testo);
            $this->assertGuest();
        }
        $revoca = 'valido';
        // Da quell'indirizzo non si raggiunge altro.
        $this->get('https://cns.scuola.test/login')->assertNotFound();
        // Una carta letta in un'altra sessione non vale per questa.
        $altro = $this->call('GET', 'https://cns.scuola.test/accesso/cns/carta?stato='.str_repeat('a', 40), server: $server)->headers->get('Location');
        $this->get('/accesso/cns');
        $this->get($altro)->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_certificato_della_carta(): void
    {
        $this->travelBack(); // I certificati di prova valgono da adesso.
        $this->assertSame(self::CF, Cns::codiceFiscale($this->cartaCns()));
        // L'impronta è in base64: su molte carte vere contiene altre barre.
        $this->assertSame(self::CF, Cns::codiceFiscale($this->cartaCns(self::CF.'/1234567890123456.a+bcDE1fG2/34+hIJklmn5oPQR=')));
        $this->assertSame(self::CF, Cns::codiceFiscale(str_replace("\n", "\n\t", $this->cartaCns())));
        foreach ([$this->cartaCns(politica: '1.2.3.4'), $this->cartaCns('Mario Rossi'), 'non un certificato'] as $c) {
            try {
                Cns::codiceFiscale($c);
                $this->fail('Certificato accettato.');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        $c = $this->cartaCns();
        $this->travel(11)->years();
        $this->expectException(RuntimeException::class);
        Cns::codiceFiscale($c);
    }

    public function test_elenco_dei_certificatori(): void
    {
        Storage::fake();
        $s = fn (string $tipo, string $stato, string $c) => "<TSPService><ServiceInformation><ServiceTypeIdentifier>http://uri.etsi.org/TrstSvc/Svctype/$tipo</ServiceTypeIdentifier><X509Certificate>$c</X509Certificate><ServiceStatus>http://uri.etsi.org/TrstSvc/TrustedList/Svcstatus/$stato</ServiceStatus></ServiceInformation></TSPService>";
        $b64 = fn (string $n) => preg_replace('/-----[^-]+-----|\s/', '', self::openssl($n)[1]);
        $buoni = array_map(fn ($i) => $s('IdV', 'recognisedatnationallevel', $b64("CA CNS $i")), range(1, 5));
        Http::fake(['*' => Http::sequence()->push('<L>'.implode($buoni).$s('CA/QC', 'granted', $b64('Altra')).$s('IdV', 'withdrawn', $b64('Ritirata')).'</L>')->push('<L>'.$buoni[0].'</L>')->push('no', 500)]);
        $this->artisan('registro:identita', ['azione' => 'cns'])->assertSuccessful();
        $f = Storage::get(Cns::AUTORITA);
        $this->assertSame(5, substr_count($f, 'BEGIN CERTIFICATE'));
        $this->assertStringNotContainsString('Ritirata', $f);
        // Un elenco monco non sostituisce quello buono.
        $this->artisan('registro:identita', ['azione' => 'cns'])->assertFailed();
        $this->artisan('registro:identita', ['azione' => 'cns'])->assertFailed();
        $this->assertSame($f, Storage::get(Cns::AUTORITA));
    }

    public function test_installazione_e_aggiornamento_della_libreria(): void
    {
        foreach (['istituto_nome' => "Istituto L'Esempio", 'istituto_telefono' => '06 1234567', 'protocollo_ipa' => 'istsc_x', 'istituto_cf' => '80000000000', 'spid_propria_indirizzo' => 'https://accesso.scuola.test'] as $k => $v) {
            Impostazione::scrivi($k, $v);
        }
        $i = app(IdentitaPropria::class);
        $guasto = false;
        Process::fake(function ($p) use (&$guasto) {
            if ($p->command[0] === 'git') {
                File::ensureDirectoryExists($this->cartella.'/setup');
                File::ensureDirectoryExists($this->cartella.'/www');
                File::put($this->cartella.'/setup/Setup.php', 'x');
            } elseif ($guasto) {
                return Process::result('', 'rotto', 1);
            } else {
                $c = json_decode(File::get($this->cartella.'/spid-php-setup.json'), true);
                File::put($this->cartella.'/spid-php-proxy.json', json_encode(['production' => false, 'spDomain' => $c['spDomain'], 'clients' => ['altro' => []]]));
                File::put($this->cartella.'/www/proxy.php', 'x');
                File::put($this->cartella.'/www/proxy-sample.php', 'x');
                if (! is_file($f = $this->cartella.'/cert/spid-sp.crt')) {
                    File::put($f, 'certificato '.random_int(1, PHP_INT_MAX));
                }
            }

            return Process::result('ok');
        });
        $i->installa('3.20.1', 'H501', 'RM', fn () => null);
        $this->assertTrue($i->installata());
        $this->assertSame('3.20.1', $i->versione());
        $proxy = json_decode(File::get($this->cartella.'/spid-php-proxy.json'), true);
        $this->assertTrue($proxy['production']);
        $this->assertTrue($proxy['signProxyResponse']);
        $this->assertSame(['registro'], array_keys($proxy['clients']));
        $this->assertSame([IdentitaPropria::ritorno('spid'), IdentitaPropria::ritorno('cie')], $proxy['clients']['registro']['redirect_uri']);
        $this->assertFileDoesNotExist($this->cartella.'/www/proxy-sample.php');
        $c = json_decode(File::get($this->cartella.'/spid-php-setup.json'), true);
        $this->assertSame('Istituto L’Esempio', $c['spName']);
        $this->assertSame('+39061234567', $c['spOrganizationTelephoneNumber']);

        $certificato = File::get($this->cartella.'/cert/spid-sp.crt');
        $i->installa('3.21.0', 'H501', 'RM', fn () => null);
        $this->assertSame('3.21.0', $i->versione());
        $this->assertSame($certificato, File::get($this->cartella.'/cert/spid-sp.crt'));
        $guasto = true;
        try {
            $i->installa('3.22.0', 'H501', 'RM', fn () => null);
            $this->fail();
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('rotto', $e->getMessage());
        }
        $this->assertSame('3.21.0', $i->versione());
        $this->assertSame($certificato, File::get($this->cartella.'/cert/spid-sp.crt'));
        File::deleteDirectory($this->cartella.'-precedente');

        Http::fake(['*' => Http::response(['tag_name' => '3.23.0'])]);
        Impostazione::scrivi('spid_modo', 'propria');
        Impostazione::scrivi('spid_attivo', '1');
        $guasto = false;
        $this->artisan('registro:identita', ['azione' => 'controlla'])->assertSuccessful();
        $this->assertDatabaseHas('avvisi', ['titolo' => 'SPID e CIE: è uscita la versione 3.23.0']);
        $this->assertSame('3.21.0', $i->versione());
    }
}
