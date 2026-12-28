<?php

namespace Tests\Feature;

use App\Models\Circolare;
use App\Models\Impostazione;
use App\Models\Sito\Argomento;
use App\Models\Sito\Contenuto;
use App\Models\Sito\File;
use App\Services\Sito;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

/** Il sito letto da altri programmi e la sua esportazione. */
class SitoApertoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        app(Sito::class)->attiva(true);
    }

    private function crea(string $tipo, array $dati = []): Contenuto
    {
        return Contenuto::create($dati + ['tipo' => $tipo, 'titolo' => 'Prova '.$tipo, 'sommario' => 'Breve', 'testo' => '<p>Testo di prova</p>', 'stato' => 'pubblicato']);
    }

    private function file(string $nome, array $dati = []): File
    {
        Storage::put("sito/$nome", "contenuto di $nome");

        return File::create($dati + ['nome' => $nome, 'percorso' => "sito/$nome", 'mime' => str_ends_with($nome, 'png') ? 'image/png' : 'application/pdf', 'dimensione' => 20]);
    }

    private function xml(TestResponse $r): \SimpleXMLElement
    {
        $x = simplexml_load_string($r->assertOk()->content());
        $this->assertNotFalse($x);

        return $x;
    }

    public function test_feed_mappa_e_robots_con_solo_cio_che_e_pubblico(): void
    {
        $foto = $this->file('foto.png');
        $a = Argomento::create(['nome' => 'Inclusione', 'slug' => 'inclusione']);
        $n = $this->crea('notizia', ['titolo' => 'Festa & <giochi>', 'copertina_id' => $foto->id, 'categoria' => 'Articoli', 'testo' => '<p>Vedi <a href="/file/1/x.pdf">qui</a></p>']);
        $n->argomenti()->attach($a);
        $this->crea('evento', ['titolo' => 'Porte aperte', 'inizio' => '2026-12-20 10:00']);
        $this->crea('notizia', ['titolo' => 'Per docenti', 'visibilita' => 'docenti']);
        $this->crea('notizia', ['titolo' => 'Una bozza', 'stato' => 'bozza']);
        $c = Circolare::whereNotNull('pubblicata_il')->first();
        $c->regole()->create(['gruppo' => 'sito_web']);

        // Anche chi vedrebbe di più, da qui riceve solo la parte pubblica.
        foreach ([null, 'dirigente'] as $utente) {
            $utente && $this->come($utente);
            $f = $this->xml($this->get('/feed'));
            $titoli = array_map('strval', $f->xpath('//item/title'));
            $this->assertContains('Festa & <giochi>', $titoli);
            $this->assertContains('Porte aperte', $titoli);
            $this->assertCount(1, preg_grep('/'.preg_quote($c->titolo, '/').'$/', $titoli));
            $this->assertEmpty(array_intersect(['Per docenti', 'Una bozza'], $titoli));
            $this->assertSame(url($foto->indirizzo), (string) $f->xpath('//enclosure/@url')[0]);
            foreach (['/sitemap.xml', '/dati/contenuti.json', '/feed/notizie', '/feed/argomenti/inclusione'] as $u) {
                $this->get($u)->assertOk()->assertDontSee('Per docenti')->assertDontSee('per-docenti')->assertDontSee('una-bozza');
            }
        }
        $this->assertStringContainsString('href="'.url('/file/1/x.pdf'), (string) $this->xml($this->get('/feed/notizie'))->xpath('//content:encoded')[0]);
        $this->assertSame(['Porte aperte'], array_values(array_filter(array_map('strval', $this->xml($this->get('/feed/eventi'))->xpath('//item/title')), fn ($t) => $t === 'Porte aperte')));
        $this->assertCount(1, $this->xml($this->get('/feed/argomenti/inclusione'))->xpath('//item'));
        $this->xml($this->get('/feed/trasparenza'));
        $this->get('/feed/albo')->assertNotFound();
        $mappa = $this->get('/sitemap.xml')->content();
        foreach ([$n->url, route('sito.circolare', $c), route('sito.trasparenza'), route('sito.argomento', 'inclusione')] as $u) {
            $this->assertStringContainsString("<loc>$u</loc>", $mappa);
        }
        $this->assertStringNotContainsString('albo-online', $mappa);
        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: '.route('sito.mappa'));
        // La trasparenza si può indicizzare, l'albo no.
        auth()->logout();
        $this->app['auth']->forgetGuards();
        $this->get('/amministrazione-trasparente')->assertOk()->assertDontSee('noindex');
        $this->get('/albo-online')->assertOk()->assertSee('noindex')->assertDontSee('ld+json');

        app(Sito::class)->attiva(false);
        foreach (['/feed', '/sitemap.xml', '/dati', '/dati/scuola.json', '/eventi.ics'] as $u) {
            $this->get($u)->assertNotFound();
        }
        $this->get('/robots.txt')->assertOk()->assertDontSee('Sitemap');
    }

    public function test_dati_aperti_e_dati_strutturati(): void
    {
        Impostazione::scrivi('istituto_nome', 'Istituto </script> "Prova"');
        $riservato = $this->crea('struttura', ['titolo' => 'Ufficio interno', 'visibilita' => 'personale']);
        $s = $this->crea('servizio', ['dati' => ['scopo' => '<p>Serve</p>', 'struttura' => $riservato->id]]);
        $this->crea('persona', ['titolo' => 'Maria Bianchi']);
        for ($i = 0; $i < 52; $i++) {
            $this->crea('scheda', ['titolo' => "Scheda $i"]);
        }
        $this->get('/dati')->assertOk()->assertSee('Come si leggono i dati');
        $this->get('/dati/scuola.json')->assertOk()->assertHeader('Access-Control-Allow-Origin', '*')->assertJsonPath('sito', url('/'));
        $r = $this->get('/dati/contenuti.json?tipo=scheda')->assertOk()->assertJsonCount(50, 'elementi')->assertJsonPath('pagine', 2);
        $this->assertStringContainsString('tipo=scheda', $r->json('successiva'));
        $this->get($r->json('successiva'))->assertOk()->assertJsonPath('successiva', null);
        $this->get('/dati/contenuti.json?tipo=servizio')->assertJsonFragment(['scopo' => '<p>Serve</p>'])->assertDontSee('Ufficio interno');
        // Le persone non si scaricano in blocco.
        $this->get('/dati/contenuti.json?tipo=persona')->assertStatus(422);
        foreach ([1, 2] as $p) {
            $this->get("/dati/contenuti.json?pagina=$p")->assertDontSee('Maria Bianchi');
        }
        $this->get('/dati/contenuti.json?modificati_dal=2099-01-01')->assertJsonPath('totale', 0);
        $this->get('/dati/contenuti.json?modificati_dal=ieri')->assertStatus(422);
        foreach (['circolari', 'trasparenza'] as $x) {
            $this->get("/dati/$x.json")->assertOk()->assertJsonStructure(['totale', 'elementi']);
        }
        $n = $this->crea('notizia');
        $this->assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $this->get($n->url)->content(), $m));
        $grafo = collect(json_decode($m[1], true, flags: JSON_THROW_ON_ERROR)['@graph']);
        $this->assertSame(['School', 'BreadcrumbList', 'NewsArticle'], $grafo->pluck('@type')->all());
        $this->assertSame('Istituto </script> "Prova"', $grafo[0]['name']);
        $this->get($s->url)->assertOk();
    }

    public function test_calendario_degli_eventi(): void
    {
        $this->crea('evento', ['titolo' => 'Incontro; con, virgole', 'inizio' => '2026-12-20 10:00', 'fine' => '2026-12-20 12:30', 'sommario' => str_repeat('È così ', 30)]);
        $this->crea('evento', ['titolo' => 'Vacanza', 'inizio' => '2026-12-24 00:00', 'fine' => '2026-12-26 00:00']);
        // Dal lunedì, ma solo mercoledì e venerdì.
        $this->crea('evento', ['titolo' => 'Corso', 'inizio' => '2027-01-11 15:00', 'fine' => '2027-02-05 17:00', 'dati' => ['giorni' => [3, 5]]]);
        $x = $this->get('/eventi.ics')->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=UTF-8')->content();
        foreach (explode("\r\n", $x) as $riga) {
            $this->assertLessThanOrEqual(75, strlen($riga));
            $this->assertTrue(mb_check_encoding($riga, 'UTF-8'));
        }
        $x = str_replace("\r\n ", '', $x);
        foreach (['SUMMARY:Incontro\; con\, virgole', 'DTSTART;TZID=Europe/Rome:20261220T100000', 'DTEND;TZID=Europe/Rome:20261220T123000', 'DTSTART;VALUE=DATE:20261224', 'DTEND;VALUE=DATE:20261227',
            'DTSTART;TZID=Europe/Rome:20270113T150000', 'DTEND;TZID=Europe/Rome:20270113T170000', 'RRULE:FREQ=WEEKLY;BYDAY=WE,FR;UNTIL=20270205T225959Z'] as $riga) {
            $this->assertStringContainsString("\r\n$riga\r\n", $x);
        }
    }

    public function test_esportazione_completa_e_per_wordpress(): void
    {
        $foto = $this->file('foto.png');
        $n = $this->crea('notizia', ['titolo' => '=Formula', 'copertina_id' => $foto->id, 'testo' => '<p><img src="'.$foto->indirizzo.'" alt="x"> ]]&gt; fine</p>']);
        $allegato = $this->file('modulo.pdf', ['contenuto_id' => $n->id, 'uso' => 'allegato']);
        $bozza = $this->crea('notizia', ['titolo' => 'Una bozza', 'stato' => 'bozza']);
        $segreto = $this->file('segreto.pdf', ['contenuto_id' => $bozza->id, 'uso' => 'allegato']);
        $this->crea('evento', ['titolo' => 'Porte aperte', 'inizio' => '2026-12-20 10:00']);

        $this->come('docente.italiano');
        $this->get('/gestione-sito/esporta')->assertForbidden();
        $this->post('/gestione-sito/esporta/zip')->assertForbidden();
        $this->come('dirigente');
        $this->get('/gestione-sito/esporta')->assertOk()->assertSee('Copia completa')->assertSee(route('sito.feed'));
        $this->get('/gestione-sito')->assertSee('Esporta');

        $apri = function (array $dati): array {
            $r = $this->post('/gestione-sito/esporta/zip', $dati)->assertOk();
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($percorso = $r->baseResponse->getFile()->getPathname()));
            $tutti = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $tutti[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
            }
            $zip->close();
            unlink($percorso);

            return $tutti;
        };
        $z = $apri([]);
        $pagina = $z["pagine/notizia/{$n->slug}.html"];
        $this->assertStringContainsString("src=\"../../file/{$foto->id}-foto.png\"", $pagina);
        $this->assertSame('contenuto di modulo.pdf', $z["file/{$allegato->id}-modulo.pdf"]);
        $this->assertStringContainsString("'=Formula", $z['elenco.csv']);
        $this->assertContains('=Formula', array_column(json_decode($z['sito.json'], true)['contenuti'], 'titolo'));
        $this->assertStringNotContainsString('Una bozza', $z['sito.json'].$z['elenco.csv']);
        $this->assertArrayNotHasKey("file/{$segreto->id}-segreto.pdf", $z);
        $z = $apri(['tutto' => 1]);
        $this->assertStringContainsString('Una bozza', $z['sito.json']);
        $this->assertArrayHasKey("file/{$segreto->id}-segreto.pdf", $z);

        $w = $this->xml($this->post('/gestione-sito/esporta/wordpress'));
        $this->assertCount(0, $w->xpath('//item[title="Una bozza"]'));
        $i = $w->xpath('//item[title="=Formula"]')[0];
        $wp = $i->children('http://wordpress.org/export/1.2/');
        $this->assertSame(['post', 'publish'], [(string) $wp->post_type, (string) $wp->status]);
        $this->assertSame((string) (1000000 + $foto->id), (string) $wp->postmeta->meta_value);
        $testo = (string) $i->children('http://purl.org/rss/1.0/modules/content/')->encoded;
        $this->assertStringContainsString('src="'.url($foto->indirizzo).'"', $testo);
        $this->assertStringContainsString(url($allegato->indirizzo), $testo);
        $this->assertCount(1, $w->xpath("//item[wp:attachment_url='".url($foto->indirizzo)."']"));
        $w = $this->xml($this->post('/gestione-sito/esporta/wordpress', ['tutto' => 1]));
        $this->assertSame('draft', (string) $w->xpath('//item[title="Una bozza"]')[0]->children('http://wordpress.org/export/1.2/')->status);
    }
}
