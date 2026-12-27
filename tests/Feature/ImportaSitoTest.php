<?php

namespace Tests\Feature;

use App\Models\Impostazione;
use App\Models\Sito\Contenuto;
use App\Models\Sito\File;
use App\Models\Sito\Importazione;
use App\Models\Sito\Reindirizzamento;
use App\Models\User;
use App\Services\Importa\Html;
use App\Services\Importa\PrimaVisioneWeb;
use App\Services\Importatore;
use App\Services\RispostaWeb;
use App\Services\ScaricaWeb;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\WebFinto;
use Tests\TestCase;

class ImportaSitoTest extends TestCase
{
    private const SITO = 'https://www.scuolaprova.example';

    private WebFinto $web;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $png = UploadedFile::fake()->image('foto.png', 40, 30)->getContent();
        $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF";
        $menu = '<ul data-element="menu"><li><a href="#"><span>Istituto</span></a><ul><li><a class="list-item" href="/pagine/regolamento">Regolamento</a></li></ul></li></ul>';
        $mesi = fn ($a, $v) => '<main id="maincontent"><div class="menu-laterale"><a href="/'.$a.'?date=2026-11">Novembre <span class="badge">'.$v.'</span></a><a href="/'.$a.'?date=2026-12">Dicembre </a></div></main>';
        $riga = fn ($p, $t, $img = '') => '<div class="media">'.$img.'<div class="media-body"><a href="/pagine/'.$p.'"><h2>'.$t.'</h2></a></div></div>';
        $pagina = fn ($briciole, $titolo, $testo, $allegati = '') => '<main id="maincontent"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="/">Home</a></li>'.$briciole.'<li class="breadcrumb-item">'.$titolo.'</li></ol><section class="contenuto-sito"><h1>'.$titolo.'</h1><div class="pagina">'.$testo.'</div>'.$allegati.'</section></main>';
        $allegato = fn ($id, $nome) => '<div class="box-allegato-new"><p class="box-allegato-titolo"> '.$nome.' </p><a href="/pvw2/app/default/tools.php?act=viewFile&amp;id='.$id.'">V</a><a href="/pvw2/app/default/tools.php?act=downloadFile&amp;id='.$id.'">S</a></div>';
        $news = '<li class="breadcrumb-item"><a href="/panoramica/N">Novità</a></li><li class="breadcrumb-item"><a href="/archivio-news">Le notizie</a></li>';
        $file = fn ($corpo, $nome) => new RispostaWeb('https://file.example/x', 200, $corpo, ['content-disposition' => 'attachment; filename="'.$nome.'"']);
        $this->web = new WebFinto([
            self::SITO => '<html><head><meta name="pvw-sede_codice" content="XX000"></head><body>'.$menu.'</body></html>',
            self::SITO.'/' => '<html><head><meta name="pvw-sede_codice" content="XX000"></head><body>'.$menu.'</body></html>',
            self::SITO.'/archivio-news' => $mesi('archivio-news', 2), self::SITO.'/archivio-info' => $mesi('archivio-info', 2),
            self::SITO.'/archivio-news?date=2026-11' => '<main id="maincontent">'.$riga('gita', 'Gita al museo', '<img src="https://img.example/gita.png?rs=1" alt="Il museo">').$riga('regolamento', 'Regolamento', '<img src="/pvw2/img/placeholder-news.png">').'</main>',
            self::SITO.'/archivio-info?date=2026-11' => '<main id="maincontent">'.$riga('ptof', 'PTOF').$riga('allegati-ptof', 'Allegati del PTOF').'</main>',
            self::SITO.'/sitemap.xml' => '<?xml version="1.0"?><urlset>'.implode('', array_map(fn ($p) => '<url><loc>'.self::SITO.'/'.$p.'</loc><lastmod>2026-11-20</lastmod></url>', ['pagine/gita', 'pagine/regolamento', 'pagine/ptof', 'pagine/allegati-ptof', 'pagine/sparita', 'albo-online'])).'</urlset>',
            self::SITO.'/pagine/gita' => $pagina($news, 'Gita al museo', '<p>Si parte alle 8. Vedi il <a href="/pagine/regolamento">regolamento</a>.</p><p><img src="https://img.example/gita.png?rs=1"></p><script>alert(1)</script><p onclick="x()">Ciao</p>'),
            self::SITO.'/pagine/regolamento' => mb_convert_encoding($pagina($news, 'Regolamento', '<p>Novità: è in vigore.</p>', $allegato(7, 'Regolamento 2026.pdf').$allegato(8, 'programma.exe')), 'Windows-1252', 'UTF-8'),
            self::SITO.'/pagine/allegati-ptof' => $pagina('<li class="breadcrumb-item"><a href="/pagine/ptof">PTOF</a></li>', 'Allegati del PTOF', '<p>Elenco.</p>'),
            self::SITO.'/pagine/ptof' => $pagina('<li class="breadcrumb-item"><a href="/panoramica/I">Istituto</a></li>', 'PTOF', '<p>Il piano triennale.</p>'),
            'https://img.example/gita.png?rs=1' => $file($png, 'gita.png'),
            self::SITO.'/pvw2/app/default/tools.php?act=downloadFile&id=7' => $file($pdf, 'reg.pdf'),
            self::SITO.'/pvw2/app/default/tools.php?act=downloadFile&id=8' => $file("MZ\x90\x00", 'programma.exe'),
        ]);
        $this->app->instance(ScaricaWeb::class, $this->web);
    }

    private function importa(string $stato = 'pubblicato', array $tipi = ['notizia', 'pagina'], ?string $dal = null): Importazione
    {
        $this->come('dirigente');
        $this->post(route('gestione-sito.trasferimento.crea'), ['indirizzo' => 'www.scuolaprova.example', 'titolare' => 1])->assertSessionHasNoErrors();
        $i = Importazione::latest('id')->firstOrFail();
        $this->finoInFondo($i);
        $this->post(route('gestione-sito.trasferimento.avvia', $i), ['tipi' => $tipi, 'dal' => $dal, 'stato' => $stato])->assertSessionHasNoErrors();
        $this->finoInFondo($i);

        return $i;
    }

    private function finoInFondo(Importazione $i): void
    {
        for ($n = 0; $n < 10 && $i->refresh()->inCorso(); $n++) {
            $this->postJson(route('gestione-sito.trasferimento.avanza', $i))->assertOk();
        }
        $this->assertFalse($i->inCorso());
    }

    public function test_copia_notizie_pagine_immagini_e_allegati(): void
    {
        $i = $this->importa();
        $this->assertSame('finita', $i->stato);
        $this->get(route('gestione-sito.trasferimento.mostra', $i))->assertOk()->assertSee('4 contenuti copiati, 1 non riusciti')->assertSee('programma.exe');

        $gita = Contenuto::firstWhere('titolo', 'Gita al museo');
        $reg = Contenuto::where('titolo', 'Regolamento')->latest('id')->first();
        $this->assertSame(['notizia', 'Notizie', '2026-11-20'], [$gita->tipo, $gita->categoria, $gita->dal->format('Y-m-d')]);
        $this->assertNotNull($gita->copertina);
        // La stessa immagine si scarica una volta sola, ha sempre una descrizione e niente codice resta nel testo.
        $this->assertCount(1, array_keys($this->web->richieste, 'https://img.example/gita.png?rs=1', true));
        $this->assertStringContainsString('src="/file/', $gita->testo);
        $this->assertStringNotContainsString('alt=""', $gita->testo);
        $this->assertStringNotContainsString('alert', $gita->testo);
        $this->assertStringNotContainsString('onclick', $gita->testo);
        // I collegamenti interni portano alle pagine nuove, senza creare versioni.
        $this->assertStringContainsString('href="/pagine/'.$reg->slug.'"', $gita->testo);
        $this->assertSame(0, $gita->versioni()->count());

        $this->assertNull($reg->copertina_id);
        // Annunciata fra le notizie ma presente nel menu: resta una pagina, sotto la voce del menu.
        $this->assertSame(['pagina', 'Istituto'], [$reg->tipo, $reg->genitore->titolo]);
        $this->assertStringContainsString('Novità: è in vigore', html_entity_decode($reg->testo));
        $this->assertSame(['Regolamento 2026'], $reg->file->pluck('descrizione')->all());
        // Gli allegati arrivano prima della pagina madre: non se ne creano due.
        $this->assertSame(1, Contenuto::where('titolo', 'PTOF')->where('testo', 'like', '%triennale%')->count());
        $this->assertStringContainsString('triennale', Contenuto::firstWhere('titolo', 'Allegati del PTOF')->genitore->testo);
        $this->assertNotContains(self::SITO.'/pvw2/app/default/tools.php?act=downloadFile&id=8', $this->web->richieste);
        $this->assertNotContains(self::SITO.'/albo-online', $this->web->richieste);
    }

    public function test_i_vecchi_indirizzi_portano_alla_pagina_nuova_solo_se_pubblica(): void
    {
        Impostazione::scrivi('sito_attivo', '1');
        $i = $this->importa('bozza');
        auth()->logout();
        $this->get('/pagine/gita')->assertNotFound();
        $this->come('dirigente');
        $this->post(route('gestione-sito.trasferimento.pubblica', $i))->assertSessionHas('ok');
        auth()->logout();
        $gita = Contenuto::firstWhere('titolo', 'Gita al museo');
        $this->get('/pagine/gita')->assertStatus(301)->assertRedirect($gita->url);
        $this->get('/pagine/gita?fbclid=abc')->assertRedirect($gita->url);
        $this->get('/pvw2/app/default/tools.php?act=downloadFile&id=7')->assertStatus(301);
        $this->get('/pvw2/app/default/tools.php?act=downloadFile&id=99')->assertNotFound();
        // Stesso indirizzo di prima, o sito spento: nessun rinvio a vuoto.
        $ptof = Contenuto::where('titolo', 'PTOF')->latest('id')->first();
        $this->assertSame('ptof', $ptof->slug);
        $this->get('/pagine/ptof')->assertOk();
        Impostazione::scrivi('sito_attivo', '0');
        $this->get('/pagine/ptof')->assertNotFound();
        $this->get('/pagine/gita')->assertNotFound();
        Impostazione::scrivi('sito_attivo', '1');
        $gita->delete();
        $this->get('/pagine/gita')->assertNotFound();
    }

    public function test_si_sceglie_che_cosa_copiare_e_il_resto_si_aggiunge_dopo(): void
    {
        $prima = Contenuto::count();
        // Dal primo dicembre non ci sono notizie; le pagine si copiano comunque.
        $i = $this->importa('bozza', ['notizia', 'pagina'], '2026-12-01');
        $this->assertNull(Contenuto::firstWhere('titolo', 'Gita al museo'));
        $this->assertNotNull(Contenuto::firstWhere('titolo', 'PTOF'));
        $this->assertGreaterThan($prima, Contenuto::count());
        // Più tardi si può aggiungere il resto.
        $this->post(route('gestione-sito.trasferimento.avvia', $i), ['tipi' => ['notizia'], 'stato' => 'bozza'])->assertSessionHasNoErrors();
        $this->finoInFondo($i);
        $this->assertSame(1, Contenuto::where('titolo', 'Gita al museo')->count());
        $this->post(route('gestione-sito.trasferimento.avvia', $i), ['tipi' => ['notizia'], 'stato' => 'bozza'])->assertSessionHasErrors('tipi');
    }

    public function test_ripetere_la_copia_non_crea_doppioni_e_ritenta_gli_errori(): void
    {
        $i = $this->importa('bozza');
        $n = Contenuto::count();
        $this->web->pagine[self::SITO.'/pagine/sparita'] = '<main id="maincontent"><section class="contenuto-sito"><h1>Ritrovata</h1><div class="pagina"><p>Eccomi.</p></div></section></main>';
        $this->post(route('gestione-sito.trasferimento.cerca', $i))->assertRedirect();
        $this->finoInFondo($i);
        $this->post(route('gestione-sito.trasferimento.avvia', $i), ['tipi' => ['notizia', 'pagina'], 'stato' => 'bozza']);
        $this->finoInFondo($i);
        // La pagina ritrovata e la sezione "Altre informazioni".
        $this->assertSame($n + 2, Contenuto::count());
    }

    public function test_annullare_toglie_tutto_tranne_cio_che_e_stato_modificato(): void
    {
        [$prima, $file] = [Contenuto::count(), File::count()];
        $i = $this->importa('bozza');
        Contenuto::firstWhere('titolo', 'Gita al museo')->update(['testo' => '<p>Riscritta da noi.</p>']);
        $this->delete(route('gestione-sito.trasferimento.elimina', $i))->assertRedirect(route('gestione-sito.trasferimento'));
        $this->assertSame($prima + 1, Contenuto::count());
        $this->assertSame($file + 1, File::count());
        $this->assertSame(0, Reindirizzamento::count());
    }

    public function test_solo_chi_cura_il_sito_puo_importare(): void
    {
        foreach (['docente.matematica', 'studente1'] as $u) {
            $this->come($u);
            $this->get(route('gestione-sito.trasferimento'))->assertForbidden();
            $this->post(route('gestione-sito.trasferimento.crea'), ['indirizzo' => 'www.scuolaprova.example', 'titolare' => 1])->assertForbidden();
        }
        $this->come('dirigente');
        $this->get(route('gestione-sito.trasferimento'))->assertOk()->assertSee('Prima Visione Web');
        $this->post(route('gestione-sito.trasferimento.crea'), ['indirizzo' => 'www.scuolaprova.example'])->assertSessionHasErrors('titolare');
        $this->web->pagine['https://altro.example'] = '<p>Il nostro sito è fatto con cura.</p>';
        $this->post(route('gestione-sito.trasferimento.crea'), ['indirizzo' => 'altro.example', 'titolare' => 1])->assertSessionHasErrors('fonte');
        $this->assertSame(0, Importazione::count());
    }

    public function test_un_solo_lavoro_per_volta_e_si_puo_fermare(): void
    {
        $this->come('dirigente');
        $this->post(route('gestione-sito.trasferimento.crea'), ['indirizzo' => 'www.scuolaprova.example', 'titolare' => 1]);
        $i = Importazione::firstOrFail();
        $this->get(route('gestione-sito.trasferimento.mostra', $i))->assertOk()->assertSee('data-importazione', false);
        $this->post(route('gestione-sito.trasferimento.crea'), ['indirizzo' => 'www.scuolaprova.example', 'titolare' => 1])->assertSessionHasErrors('indirizzo');
        $this->post(route('gestione-sito.trasferimento.avvia', $i), ['tipi' => ['notizia'], 'stato' => 'bozza'])->assertStatus(409);
        $this->post(route('gestione-sito.trasferimento.ferma', $i))->assertSessionHas('ok');
        $this->assertSame('pronta', $i->refresh()->stato);
    }

    public function test_una_pagina_che_blocca_il_lavoro_si_lascia_indietro(): void
    {
        $i = app(Importatore::class)->apri(self::SITO, null, User::where('ruolo', 'dirigente')->first());
        $this->artisan('registro:importa-sito');
        app(Importatore::class)->avvia($i->refresh(), ['tipi' => ['pagina'], 'dal' => null, 'stato' => 'bozza']);
        $i->voci()->where('origine', '/pagine/ptof')->update(['tentativi' => 2]);
        $this->artisan('registro:importa-sito');
        $this->assertSame('finita', $i->refresh()->stato);
        $this->assertSame('errore', $i->voci()->where('origine', '/pagine/ptof')->first()->stato);
    }

    public function test_un_evento_senza_giorno_resta_bozza(): void
    {
        $sito = 'https://wp.example';
        $this->web->pagine += [
            $sito => '<html><head><meta name="generator" content="WordPress 7.0"><link rel="https://api.w.org/" href="'.$sito.'/wp-json/"></head><body class="wp-content"><script src="'.$sito.'/wp-content/themes/x/a.js"></script></body></html>',
        ];
        $i = app(Importatore::class)->apri($sito, null, User::where('ruolo', 'dirigente')->first());
        $this->assertSame('wordpress', $i->fonte);
        $i->update(['stato' => 'pronta']);
        $i->voci()->create(['origine' => 'e1', 'tipo' => 'evento', 'titolo' => 'Festa', 'url' => $sito.'/evento/festa/', 'stato' => 'trovata']);
        $this->web->pagine[$sito.'/evento/festa/'] = '<html><body><main><article><h1>Festa</h1><div class="entry-content"><p>Tutti invitati alla festa di fine anno.</p></div></article></main></body></html>';
        app(Importatore::class)->avvia($i, ['tipi' => ['evento'], 'dal' => null, 'stato' => 'pubblicato']);
        $this->artisan('registro:importa-sito');
        $c = Contenuto::where('tipo', 'evento')->latest('id')->first();
        $this->assertSame(['Festa', 'bozza', null], [$c->titolo, $c->stato, $c->inizio]);
        $this->assertStringContainsString('Manca il giorno', $i->voci()->first()->nota);
    }

    public function test_il_comando_prosegue_da_solo(): void
    {
        $i = app(Importatore::class)->apri(self::SITO, null, User::where('ruolo', 'dirigente')->first());
        $this->artisan('registro:importa-sito')->assertSuccessful();
        $this->assertSame('pronta', $i->refresh()->stato);
        $this->assertSame(5, $i->voci()->count());
    }

    public function test_riconosce_il_sito_dai_segni_e_non_dalle_parole(): void
    {
        $r = fn ($s) => PrimaVisioneWeb::riconosce(new RispostaWeb('https://x.example', 200, $s));
        $this->assertSame(100, $r('<meta name="pvw-sede_codice" content="A">'));
        $this->assertSame(0, $r('<p>Un tempo usavamo Prima Visione Web</p>'));
        $this->assertSame('Città perché', Html::piano(Html::utf8("Citt\xE0 perché")));
    }
}
