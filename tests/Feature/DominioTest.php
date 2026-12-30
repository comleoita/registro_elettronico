<?php

namespace Tests\Feature;

use App\Models\Impostazione;
use App\Models\Sito\Minisito;
use App\Services\Cloudflare;
use App\Services\Dominio;
use App\Services\Minisiti;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DominioTest extends TestCase
{
    private const TOKEN = 'abcdefghijklmnopqrstuvwxyz0123456789ABCD';

    private const ZONA = '0123456789abcdef0123456789abcdef';

    private const IP = '93.184.216.34';

    /** @var list<array{string, string, array}> modifiche ricevute dal finto Cloudflare */
    private array $ricevute = [];

    private array $presenti = [];

    /** Finto DNS: nessuna prova esce su Internet. */
    private function dns(array $ns, array $indirizzi = []): void
    {
        $this->app->instance(Dominio::class, new class($ns, $indirizzi) extends Dominio
        {
            public function __construct(private array $ns, private array $indirizzi) {}

            protected function nameserver(string $zona): array
            {
                return $this->ns[$zona] ?? [];
            }

            protected function indirizzi(string $nome): array
            {
                return $this->indirizzi[preg_replace('/^prova-[a-z0-9]{10}\./', '*.', $nome)] ?? [];
            }
        });
    }

    private function cloudflare(int $stato = 200): void
    {
        Http::preventStrayRequests();
        Http::fake(function (Request $r) use ($stato) {
            $this->assertStringStartsWith('https://api.cloudflare.com/client/v4/', $r->url());
            $this->assertSame(['Bearer '.self::TOKEN], $r->header('Authorization'));
            if ($stato !== 200) {
                return Http::response(['success' => false, 'errors' => [['code' => 9109, 'message' => 'Invalid access token']]], $stato);
            }
            $p = parse_url($r->url(), PHP_URL_PATH);
            if ($r->method() !== 'GET') {
                $this->ricevute[] = [$r->method(), $p, $r->data()];

                return Http::response(['success' => true, 'result' => []]);
            }
            if ($p === '/client/v4/zones') {
                return Http::response(['success' => true, 'result' => [['id' => self::ZONA, 'name' => 'scuola.edu.it', 'status' => 'active']]]);
            }
            // Un record per pagina: vanno lette tutte.
            parse_str(parse_url($r->url(), PHP_URL_QUERY), $q);

            return Http::response(['success' => true, 'result' => array_slice($this->presenti, $q['page'] - 1, 1), 'result_info' => ['total_pages' => max(1, count($this->presenti))]]);
        });
    }

    private function pronto(): void
    {
        $this->dns(['scuola.edu.it' => ['gabe.ns.cloudflare.com', 'sima.ns.cloudflare.com']], ['registro.scuola.edu.it' => [self::IP], '*.scuola.edu.it' => [self::IP]]);
        $this->come('dirigente');
        $this->post('/impostazioni/dominio', ['dominio' => 'https://www.Scuola.edu.it/home'])->assertSessionHasNoErrors();
        $this->put('/impostazioni/dominio', ['registro' => 'registro.scuola.edu.it', 'ip' => self::IP, 'minisiti' => 1])->assertSessionHasNoErrors();
    }

    private function record(string $id, string $tipo, string $nome, string $valore, bool $nuvola = false): array
    {
        return ['id' => str_repeat($id, 32), 'type' => $tipo, 'name' => $nome, 'content' => $valore, 'proxied' => $nuvola];
    }

    public function test_solo_il_dirigente(): void
    {
        foreach (['vicedirigente', 'segreteria', 'docente.italiano', 'studente1', 'genitore1'] as $chi) {
            $this->come($chi);
            $this->get('/impostazioni/dominio')->assertForbidden();
            $this->post('/impostazioni/dominio/applica')->assertForbidden();
            $this->post('/impostazioni/dominio/cloudflare', ['token' => self::TOKEN])->assertForbidden();
        }
        $this->come('dirigente');
        $this->get('/impostazioni/dominio')->assertOk();
    }

    public function test_riconosce_chi_gestisce_il_dns(): void
    {
        $d = fn (array $ns) => tap(null, fn () => $this->dns($ns)) ?? app(Dominio::class)->gestione('a.b.scuola.edu.it', true);
        $this->assertSame(['scuola.edu.it', 'Cloudflare', true], array_values(array_intersect_key($d(['scuola.edu.it' => ['x.ns.cloudflare.com']]), array_flip(['zona', 'gestore', 'cloudflare']))));
        $this->assertSame('Aruba', $d(['scuola.edu.it' => ['dns.technorail.com']])['gestore']);
        // Un nome che contiene quello di Cloudflare, o server misti, non bastano.
        $this->assertFalse($d(['scuola.edu.it' => ['ns.cloudflare.com.esempio.it']])['cloudflare']);
        $this->assertFalse($d(['scuola.edu.it' => ['x.ns.cloudflare.com', 'dns.technorail.com']])['cloudflare']);
        $this->assertNull($d(['edu.it' => ['ns1.garr.net']])['zona']);

        $this->come('dirigente');
        foreach (['', 'scuola', '10.0.0.1', 'scuola .it', '-a.it', 'nessuno.edu.it'] as $x) {
            $this->post('/impostazioni/dominio', ['dominio' => $x])->assertSessionHasErrors('dominio');
        }
    }

    public function test_senza_cloudflare_mostra_i_record_da_creare_a_mano(): void
    {
        $this->dns(['scuola.edu.it' => ['dns.technorail.com']]);
        $this->come('dirigente');
        $this->post('/impostazioni/dominio', ['dominio' => 'scuola.edu.it'])->assertSessionHasNoErrors();
        foreach (['192.168.1.4', '127.0.0.1', 'x', '::1'] as $ip) {
            $this->put('/impostazioni/dominio', ['registro' => 'registro.scuola.edu.it', 'ip' => $ip])->assertSessionHasErrors('ip');
        }
        $this->put('/impostazioni/dominio', ['registro' => 'registro.altra.edu.it', 'ip' => self::IP])->assertSessionHasErrors('registro');
        $this->put('/impostazioni/dominio', ['registro' => 'registro.scuola.edu.it', 'ip' => self::IP, 'cns' => 1])->assertSessionHasNoErrors();
        $this->get('/impostazioni/dominio')->assertOk()->assertSee('Aruba')->assertSee('cns.scuola.edu.it')->assertSee('Crea i record a mano')->assertDontSee('Token di Cloudflare');
        $this->post('/impostazioni/dominio/cloudflare', ['token' => self::TOKEN])->assertSessionHasErrors('token');
    }

    public function test_crea_i_record_dopo_la_conferma_e_dimentica_il_token(): void
    {
        $this->pronto();
        $this->cloudflare();
        $this->presenti = [$this->record('a', 'MX', 'scuola.edu.it', 'aspmx.l.google.com'), $this->record('b', 'A', 'www.scuola.edu.it', '93.184.216.1'), $this->record('c', 'CNAME', 'registro.scuola.edu.it', 'vecchio.esempio.it', true)];
        $this->get('/impostazioni/dominio')->assertSee('Apri Cloudflare')->assertSee('*.scuola.edu.it');
        $this->post('/impostazioni/dominio/cloudflare', ['token' => self::TOKEN])->assertRedirect('/impostazioni/dominio/conferma');
        $this->assertStringNotContainsString(self::TOKEN, json_encode(session()->all()));
        $pagina = $this->get('/impostazioni/dominio/conferma')->assertOk()->assertSee('vecchio.esempio.it')->assertDontSee('aspmx')->assertDontSee(self::TOKEN);
        $this->assertSame([], $this->ricevute);
        preg_match('/name="sostituisci\[\]"[^>]*value="([a-f0-9]{64})"/', $pagina->getContent(), $m);

        // Dopo l'anteprima il record cambia: la vecchia conferma non vale più.
        $this->presenti[2]['content'] = 'altro.esempio.it';
        $this->post('/impostazioni/dominio/applica', ['crea' => ['*.scuola.edu.it'], 'sostituisci' => [$m[1]]])->assertSessionHasErrors('saltati');
        $this->assertCount(1, $this->ricevute);
        [$metodo, $percorso, $dati] = $this->ricevute[0];
        $this->assertSame(['POST', '/client/v4/zones/'.self::ZONA.'/dns_records', 'A', '*.scuola.edu.it', self::IP, false], [$metodo, $percorso, $dati['type'], $dati['name'], $dati['content'], $dati['proxied']]);
        $this->assertNull(session('dominio.cloudflare'));
        $this->assertSame(0, Impostazione::where('valore', 'like', '%'.self::TOKEN.'%')->count());
        $this->post('/impostazioni/dominio/applica', ['crea' => ['*.scuola.edu.it']])->assertSessionHasErrors('token');
        $this->assertCount(1, $this->ricevute);
    }

    public function test_sostituisce_solo_se_richiesto_e_non_tocca_i_casi_dubbi(): void
    {
        $this->pronto();
        $this->cloudflare();
        $this->presenti = [$this->record('a', 'A', 'registro.scuola.edu.it', self::IP, true), $this->record('b', 'AAAA', '*.scuola.edu.it', '2001:db8::1')];
        $c = app(Cloudflare::class);
        $piano = $c->confronta(self::TOKEN, self::ZONA, app(Dominio::class)->record('scuola.edu.it', 'registro.scuola.edu.it', self::IP, true, true))['record'];
        $this->assertSame(['cambia', 'mano'], array_column($piano, 'stato'));
        $this->post('/impostazioni/dominio/cloudflare', ['token' => self::TOKEN]);
        $this->post('/impostazioni/dominio/applica', ['crea' => ['*.scuola.edu.it'], 'sostituisci' => [$piano[0]['chiave']]])->assertSessionHasErrors('saltati');
        $this->assertSame([['PUT', '/client/v4/zones/'.self::ZONA.'/dns_records/'.str_repeat('a', 32)]], array_map(fn ($x) => array_slice($x, 0, 2), $this->ricevute));
        $this->assertNotSame('1', impostazione('dominio_pronto'));
    }

    public function test_il_sito_della_scuola_usa_il_dominio_principale(): void
    {
        Impostazione::scrivi('sito_attivo', '1');
        $this->dns(['scuola.edu.it' => ['x.ns.cloudflare.com']]);
        $this->come('dirigente');
        $this->post('/impostazioni/dominio', ['dominio' => 'scuola.edu.it'])->assertSessionHasNoErrors();
        $this->put('/impostazioni/dominio', ['registro' => 'registro.scuola.edu.it', 'ip' => self::IP, 'sito' => 1, 'minisiti' => 1])->assertSessionHasNoErrors();
        $this->get('/impostazioni/dominio')->assertSee('APP_URL=https://scuola.edu.it')->assertSee('REGISTRO_HOST=www.scuola.edu.it,registro.scuola.edu.it')->assertSee('www.scuola.edu.it');
        $this->assertSame('registro.scuola.edu.it', impostazione('dominio_registro'));

        // Finché APP_URL non è quello nuovo non si rimanda nessuno.
        $this->get('http://registro.scuola.edu.it/login')->assertRedirect();
        $this->assertStringNotContainsString('https://scuola.edu.it', (string) $this->get('http://registro.scuola.edu.it/')->headers->get('Location'));
        config(['app.url' => 'https://scuola.edu.it']);
        $this->get('http://registro.scuola.edu.it/')->assertRedirect('https://scuola.edu.it/login');
        $this->get('http://registro.scuola.edu.it/circolari?q=a')->assertRedirect('https://scuola.edu.it/circolari?q=a');
        $this->get('http://www.scuola.edu.it/')->assertRedirect('https://scuola.edu.it/');
        $this->get('http://scuola.edu.it/')->assertOk();
        $this->assertStringNotContainsString('scuola.edu.it', (string) $this->getJson('http://registro.scuola.edu.it/api/v1/niente')->headers->get('Location'));
        // Un percorso strano non porta fuori dal dominio.
        $this->assertStringStartsWith('https://scuola.edu.it/', $this->get('http://www.scuola.edu.it//esempio.org')->headers->get('Location'));
    }

    public function test_non_sostituisce_il_nome_a_cui_arriva_la_posta(): void
    {
        $this->cloudflare();
        $this->presenti = [$this->record('a', 'A', 'scuola.edu.it', '93.184.216.1'), $this->record('b', 'CNAME', 'www.scuola.edu.it', 'scuola.edu.it'), $this->record('c', 'CNAME', 'ftp.scuola.edu.it', 'scuola.edu.it'), $this->record('d', 'MX', 'scuola.edu.it', 'aspmx.l.google.com')];
        $confronta = fn () => app(Cloudflare::class)->confronta(self::TOKEN, self::ZONA, app(Dominio::class)->record('scuola.edu.it', 'registro.scuola.edu.it', self::IP, true, false, true))['record'];
        $this->assertSame(['cambia', 'cambia', 'crea', 'crea'], array_column($confronta(), 'stato'));
        $this->assertSame(['ftp.scuola.edu.it'], $confronta()[0]['seguono']);
        $this->presenti[3]['content'] = 'scuola.edu.it';
        $this->assertSame(['posta', null], [$confronta()[0]['stato'], $confronta()[0]['id']]);
    }

    public function test_token_rifiutato_o_scaduto(): void
    {
        $this->pronto();
        $this->post('/impostazioni/dominio/cloudflare', ['token' => 'corto'])->assertSessionHasErrors('token');
        $this->cloudflare(403);
        $this->post('/impostazioni/dominio/cloudflare', ['token' => self::TOKEN])->assertSessionHasErrors('token');
        $this->assertStringNotContainsString(self::TOKEN, json_encode(session()->all()));
        $this->get('/impostazioni/dominio/conferma')->assertRedirect('/impostazioni/dominio');
    }

    public function test_i_minisiti_ricevono_il_loro_indirizzo(): void
    {
        $e = Minisito::where('slug', 'erasmus')->first() ?? Minisito::create(['nome' => 'Erasmus', 'slug' => 'erasmus']);
        $proprio = Minisito::create(['nome' => 'Proprio', 'dominio' => 'proprio.esempio.it']);
        $this->assertNull(Minisiti::proposto($e));
        $this->pronto();
        $this->post('/impostazioni/dominio/verifica')->assertSessionHasNoErrors();
        $this->assertSame(['erasmus.scuola.edu.it', false], [$e->fresh()->dominio, (bool) $e->fresh()->dominio_principale]);
        $this->assertSame('proprio.esempio.it', $proprio->fresh()->dominio);

        $this->post(route('gestione-minisiti.crea'), ['nome' => 'Orto della scuola'])->assertSessionHasNoErrors();
        $this->assertSame('orto-della-scuola.scuola.edu.it', Minisito::where('slug', 'orto-della-scuola')->value('dominio'));
        foreach (['www', 'registro', 'cns', 'mail'] as $slug) {
            $this->assertNull(Minisiti::proposto(new Minisito(['slug' => $slug])));
        }
        // Se cambia il server, il DNS va controllato di nuovo.
        $this->put('/impostazioni/dominio', ['registro' => 'registro.scuola.edu.it', 'ip' => '93.184.216.35', 'minisiti' => 1]);
        $this->post('/impostazioni/dominio/verifica')->assertSessionHasErrors('dns');
        $this->assertNull(Minisiti::proposto(new Minisito(['slug' => 'nuovo'])));
    }
}
