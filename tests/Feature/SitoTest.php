<?php

namespace Tests\Feature;

use App\Enums\Ruolo;
use App\Models\Attivita;
use App\Models\Circolare;
use App\Models\Impostazione;
use App\Models\Incarico;
use App\Models\Sito\Area;
use App\Models\Sito\AvvisoSito;
use App\Models\Sito\Contenuto;
use App\Models\Sito\File;
use App\Models\Sito\Voce;
use App\Models\User;
use App\Services\Sito;
use App\Support\CodiceFiscale;
use App\Support\ModuliRegistro;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SitoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
    }

    private function accendi(): void
    {
        app(Sito::class)->attiva(true);
    }

    private function visitatore(): void
    {
        auth()->logout();
        $this->app['auth']->forgetGuards();
    }

    private function id(string $u): int
    {
        return User::firstWhere('username', $u)->id;
    }

    private function crea(string $tipo, array $dati = []): Contenuto
    {
        return Contenuto::create($dati + ['tipo' => $tipo, 'titolo' => 'Prova '.$tipo, 'sommario' => 'Breve', 'testo' => '<p>Testo di prova</p>', 'stato' => 'pubblicato']);
    }

    public function test_spento_non_esiste_e_lo_accende_solo_la_dirigenza(): void
    {
        $this->get('/')->assertRedirect('/login');
        foreach (['/sito', '/novita', '/albo-online', '/amministrazione-trasparente', '/sitemap.xml'] as $u) {
            $this->get($u)->assertNotFound();
        }
        $this->come('segreteria');
        $this->get('/gestione-sito')->assertForbidden();
        $this->come('vicedirigente');
        $this->get('/gestione-sito')->assertOk()->assertSee('Il sito è spento');
        $this->get('/sito')->assertOk()->assertSee('Anteprima');
        // Il permesso "Web" fa curare il sito, non metterlo in linea.
        $web = User::firstWhere('username', 'segreteria');
        Incarico::create(['tipo' => 'web', 'user_id' => $web->id, 'anno_scolastico_id' => anno_corrente()->id, 'dal' => '2026-09-01']);
        $this->come('segreteria');
        $this->get('/gestione-sito')->assertOk();
        $this->put('/gestione-sito/attivo', ['attivo' => 1])->assertForbidden();
        $this->come('vicedirigente');
        $this->put('/gestione-sito/attivo', ['attivo' => 1])->assertSessionHasNoErrors();
        $this->get('/')->assertOk()->assertSee('scorciatoie', false);
        $this->visitatore();
        $this->get('/')->assertOk()->assertSee('data-element="school-submenu"', false)->assertSee('Accedi');
        $this->get('/login')->assertOk();
        $this->come('dirigente');
        $this->put('/gestione-sito/attivo', ['attivo' => 0]);
        $this->visitatore();
        $this->get('/')->assertRedirect('/login');
    }

    public function test_tutte_le_pagine_si_aprono(): void
    {
        $this->accendi();
        $scuola = Contenuto::firstWhere('tipo', 'struttura');
        foreach (array_keys(config('sito.tipi')) as $t) {
            if ($t !== 'percorso') {
                $this->crea($t, ['inizio' => in_array($t, ['evento', 'progetto'], true) ? '2026-12-20 10:00' : null, 'dati' => ['struttura' => $scuola->id, 'telefono' => '06 123', 'video' => 'https://youtu.be/abcdefghijk']]);
            }
        }
        foreach (array_keys(config('sito.aree')) as $n => $tipo) {
            Area::create(['tipo' => $tipo, 'titolo' => 'Area '.$tipo, 'ordine' => 50 + $n, 'opzioni' => ['testo' => '<p>Libero</p>']]);
        }
        $a = Area::firstWhere('tipo', 'domande');
        $a->elementi()->create(['titolo' => 'Una domanda?', 'testo' => 'Una risposta']);
        AvvisoSito::create(['testo' => 'Scuola chiusa domani', 'colore' => 'urgente']);
        $pagine = ['/', '/sito', '/la-scuola', '/servizi', '/novita', '/didattica', '/la-scuola/numeri', '/servizi/personale', '/servizi/famiglie', '/novita/eventi', '/novita/eventi?mese=2026-12', '/novita/eventi?mese=boh', '/novita/circolari', '/albo-online', '/amministrazione-trasparente', '/amministrazione-trasparente/bilanci', '/argomenti', '/ricerca', '/ricerca?q=prova', '/orari', '/feed', '/sitemap.xml', '/didattica/progetti?q=pro'];
        foreach (['luogo', 'persona', 'struttura', 'notizia', 'percorso', 'scheda', 'progetto', 'documento'] as $t) {
            $pagine[] = '/'.config("sito.tipi.$t.percorso");
        }
        foreach (Contenuto::where('stato', 'pubblicato')->get() as $c) {
            $pagine[] = $c->url;
        }
        foreach ($pagine as $p) {
            $r = $this->get($p);
            $this->assertSame(200, $r->status(), $p.' '.($r->exception?->getMessage() ?? ''));
        }
        $this->get('/')->assertSee('Scuola chiusa domani')->assertSee('Una domanda?');
        $this->get('/amministrazione-trasparente/inesistente')->assertNotFound();
        $this->assertNotFalse(simplexml_load_string($this->get('/feed')->content()));
        $this->assertNotFalse(simplexml_load_string($this->get('/sitemap.xml')->content()));
        $this->come('dirigente');
        $gestione = ['/gestione-sito', '/gestione-sito/contenuti', '/gestione-sito/contenuti?stato=cestino', '/gestione-sito/home', '/gestione-sito/menu', '/gestione-sito/file', '/gestione-sito/avvisi', '/gestione-sito/argomenti', '/gestione-sito/registro', '/impostazioni/istituto', '/gestione-sito/permessi?q=ma', '/gestione-sito/elenchi/collegamenti', '/gestione-sito/elenchi/immagini', '/gestione-sito/home/'.Contenuto::firstWhere('tipo', 'pagina')->id];
        foreach (config('sito.tipi') as $t => $x) {
            $gestione[] = "/gestione-sito/contenuti/nuovo/$t";
            $gestione[] = '/gestione-sito/contenuti/'.Contenuto::firstWhere('tipo', $t)->id.'/modifica';
        }
        foreach ($gestione as $p) {
            $r = $this->get($p);
            $this->assertSame(200, $r->status(), $p.' '.($r->exception?->getMessage() ?? ''));
        }
    }

    public function test_permesso_web_a_piu_persone(): void
    {
        $this->accendi();
        $ids = [$this->id('docente.arte'), $this->id('segreteria')];
        $this->come('segreteria');
        $this->post('/gestione-sito/permessi', ['persone' => $ids])->assertForbidden();
        $this->post('/incarichi', ['tipo' => 'web', 'dal' => '2026-10-20', 'persone' => $ids])->assertForbidden();
        $this->come('vicedirigente');
        $this->post('/gestione-sito/permessi', ['persone' => [...$ids, $this->id('genitore1'), $this->id('studente1')]])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing($ids, Incarico::where('tipo', 'web')->pluck('user_id')->all());
        foreach (['docente.arte', 'segreteria'] as $u) {
            $this->come($u);
            $this->get('/gestione-sito')->assertOk();
            $this->get('/')->assertSee('Sito web');
            $this->get('/gestione-sito/permessi')->assertForbidden();
            $this->put('/gestione-sito/attivo', ['attivo' => 0])->assertForbidden();
        }
        foreach (['docente.italiano', 'studente1', 'genitore1'] as $u) {
            $this->come($u);
            $this->get('/gestione-sito')->assertForbidden();
            $this->get('/gestione-sito/contenuti')->assertForbidden();
            $this->post('/gestione-sito/contenuti/notizia', ['titolo' => 'x'])->assertForbidden();
        }
        $this->come('dirigente');
        $this->delete('/gestione-sito/permessi/'.Incarico::where('tipo', 'web')->firstWhere('user_id', $ids[0])->id)->assertSessionHasNoErrors();
        $this->come('docente.arte');
        $this->get('/gestione-sito')->assertForbidden();
    }

    public function test_orario_si_spegne_dal_sito(): void
    {
        $this->accendi();
        $this->get('/orari')->assertOk()->assertSee('sito-testata', false);
        $this->get('/orari/stampa/classe/1')->assertOk();
        $this->come('dirigente');
        $this->put('/gestione-sito/registro', ['parti' => ['circolari' => 1]])->assertSessionHasNoErrors();
        $this->visitatore();
        $this->get('/orari')->assertRedirect('/login');
        $this->get('/orari/stampa/classe/1')->assertRedirect('/login');
        $this->get('/')->assertDontSee('Orario delle lezioni');
        $this->get('/la-scuola/numeri')->assertNotFound();
        $this->come('studente1');
        $this->get('/orari')->assertOk();
    }

    public function test_circolari_solo_con_al_sito_web(): void
    {
        $this->accendi();
        $this->come('segreteria');
        $base = ['tipo' => 'circolare', 'testo' => '<p>Testo riservato</p>'];
        $this->post('/circolari', $base + ['titolo' => 'Interna', 'destinatari' => ['docenti']])->assertSessionHasNoErrors();
        $this->post('/circolari', $base + ['titolo' => 'Aperta', 'destinatari' => ['sito_web']])->assertSessionHasNoErrors();
        $this->post('/circolari', $base + ['titolo' => 'Personale', 'destinatari' => ['alunno:1', 'sito_web']])->assertSessionHasErrors('destinatari');
        $interna = Circolare::firstWhere('titolo', 'Interna');
        $aperta = Circolare::firstWhere('titolo', 'Aperta');
        $this->visitatore();
        $this->get("/novita/circolari/{$aperta->id}")->assertNotFound();
        $this->come('dirigente');
        foreach ([$interna, $aperta] as $c) {
            $this->post("/circolari/{$c->id}/pubblica")->assertSessionHasNoErrors();
        }
        $this->visitatore();
        $this->get('/novita/circolari')->assertSee('Aperta')->assertDontSee('Interna');
        $this->get("/novita/circolari/{$aperta->id}")->assertOk();
        $this->get("/novita/circolari/{$aperta->id}/pdf")->assertOk();
        $this->get("/novita/circolari/{$interna->id}")->assertNotFound();
        $this->get("/novita/circolari/{$interna->id}/pdf")->assertNotFound();
        $this->come('docente.italiano');
        $this->post("/circolari/{$interna->id}/sito")->assertForbidden();
        $this->come('dirigente');
        $this->post("/circolari/{$interna->id}/sito")->assertSessionHasNoErrors();
        $this->visitatore();
        $this->get("/novita/circolari/{$interna->id}")->assertOk();
        $this->come('dirigente');
        $this->post("/circolari/{$interna->id}/sito");
        $this->visitatore();
        $this->get("/novita/circolari/{$interna->id}")->assertNotFound();
        $this->get('/ricerca?q=riservato')->assertDontSee('Interna');
    }

    public function test_attivita_solo_se_scelte_e_senza_iscritti(): void
    {
        $this->accendi();
        $a = Attivita::has('alunni')->first();
        $this->get("/didattica/attivita/{$a->id}")->assertNotFound();
        $a->update(['sul_sito' => true]);
        $r = $this->get("/didattica/attivita/{$a->id}")->assertOk()->assertSee($a->titolo);
        foreach ($a->alunni as $x) {
            $r->assertDontSee($x->cognome.' '.$x->nome);
        }
        $this->get('/didattica/progetti')->assertSee($a->titolo);
    }

    public function test_visibilita_periodo_e_file(): void
    {
        $this->accendi();
        $bozza = $this->crea('notizia', ['stato' => 'bozza']);
        $futura = $this->crea('notizia', ['titolo' => 'Futura', 'dal' => now()->addDay()]);
        $docenti = $this->crea('notizia', ['titolo' => 'Per docenti', 'visibilita' => 'docenti']);
        Storage::put('sito/x.pdf', 'x');
        $f = File::create(['contenuto_id' => $docenti->id, 'uso' => 'allegato', 'nome' => 'x.pdf', 'percorso' => 'sito/x.pdf', 'mime' => 'application/pdf', 'dimensione' => 1]);
        $pubblico = File::create(['nome' => 'y.html', 'percorso' => 'sito/x.pdf', 'mime' => 'text/html', 'dimensione' => 1]);
        $this->get($bozza->url)->assertNotFound();
        $this->get($futura->url)->assertNotFound();
        $this->get($docenti->url)->assertForbidden()->assertDontSee('Testo di prova')->assertDontSee('Per docenti');
        $this->get($f->indirizzo)->assertNotFound();
        $this->assertStringContainsString('attachment', $this->get($pubblico->indirizzo)->assertOk()->headers->get('content-disposition'));
        foreach (['/novita/notizie', '/ricerca?q=docenti', '/feed', '/sitemap.xml'] as $u) {
            $this->get($u)->assertDontSee('Per docenti')->assertDontSee('Futura');
        }
        $this->come('genitore1');
        $this->get($docenti->url)->assertForbidden();
        $this->come('docente.italiano');
        $this->get($docenti->url)->assertOk()->assertSee('Testo di prova');
        $this->get($f->indirizzo)->assertOk();
    }

    public function test_testi_puliti_e_immagini_descritte(): void
    {
        $this->accendi();
        $this->come('dirigente');
        $this->post('/gestione-sito/contenuti/notizia', ['titolo' => 'Con codice', 'azione' => 'pubblica', 'testo' => '<p onclick="x()">Ciao<script>alert(1)</script></p><img src="https://altrove.it/a.png" alt="x"><img src="/file/3/foto.jpg" alt="Foto"><a class="btn btn-primary" href="/novita">Vai</a>'])->assertSessionHasNoErrors();
        $t = Contenuto::firstWhere('titolo', 'Con codice')->testo;
        $this->assertStringNotContainsString('script', $t);
        $this->assertStringNotContainsString('onclick', $t);
        $this->assertStringNotContainsString('altrove', $t);
        $this->assertStringContainsString('/file/3/foto.jpg', $t);
        $this->assertStringContainsString('btn btn-primary', $t);
        $this->post('/gestione-sito/contenuti/notizia', ['titolo' => 'Senza alt', 'azione' => 'pubblica', 'testo' => '<img src="/file/3/foto.jpg" alt="">'])->assertSessionHasErrors('testo');
        $this->post('/gestione-sito/contenuti/servizio', ['titolo' => 'Finto', 'azione' => 'pubblica', 'dati' => ['link' => 'javascript:alert(1)']])->assertSessionHasErrors('dati.link');
        $this->post('/gestione-sito/contenuti/evento', ['titolo' => 'Senza data', 'azione' => 'pubblica'])->assertSessionHasErrors('inizio_giorno');
        $this->post('/gestione-sito/file', ['file' => [UploadedFile::fake()->create('x.php', 1)]])->assertSessionHasErrors();
        $this->post('/gestione-sito/file', ['file' => [UploadedFile::fake()->create('x.svg', 1, 'image/svg+xml')]])->assertSessionHasErrors();
        $this->post('/gestione-sito/immagini', ['file' => UploadedFile::fake()->image('grande.jpg', 2600, 1000)])->assertOk()->assertJsonStructure(['location']);
        $this->assertSame(1920, getimagesize(Storage::path(File::latest('id')->first()->percorso))[0]);
    }

    public function test_pagine_affidate(): void
    {
        $this->accendi();
        $p = Contenuto::firstWhere('titolo', 'Offerta formativa');
        $altra = Contenuto::firstWhere('titolo', 'La storia');
        $this->come('dirigente');
        $this->put("/gestione-sito/contenuti/{$p->id}/curatori", ['curatori' => [$this->id('docente.arte')]])->assertSessionHasNoErrors();
        $this->come('docente.arte');
        $this->get('/gestione-sito/contenuti')->assertOk()->assertSee('Offerta formativa')->assertDontSee('La storia');
        $this->get("/gestione-sito/contenuti/{$altra->id}/modifica")->assertForbidden();
        $this->get('/gestione-sito')->assertForbidden();
        $this->post('/gestione-sito/contenuti/notizia', ['titolo' => 'x'])->assertForbidden();
        $this->post('/gestione-sito/contenuti/pagina', ['titolo' => 'Fuori posto', 'genitore_id' => $altra->id, 'azione' => 'pubblica'])->assertSessionHasErrors('genitore_id');
        $this->post('/gestione-sito/contenuti/pagina', ['titolo' => 'Laboratorio teatro', 'genitore_id' => $p->id, 'azione' => 'pubblica'])->assertSessionHasNoErrors();
        $n = Contenuto::firstWhere('titolo', 'Laboratorio teatro');
        $this->assertSame('da_approvare', $n->stato);
        $this->post("/gestione-sito/contenuti/{$n->id}/stato", ['stato' => 'pubblicato'])->assertForbidden();
        $this->come('dirigente');
        $this->get('/gestione-sito')->assertSee('Laboratorio teatro');
        $this->post("/gestione-sito/contenuti/{$n->id}/stato", ['stato' => 'pubblicato'])->assertSessionHasNoErrors();
        $this->visitatore();
        $this->get($n->url)->assertOk();
    }

    public function test_home_menu_e_cestino(): void
    {
        $this->accendi();
        $prima = [Voce::count(), Area::count(), Contenuto::count()];
        $this->accendi();
        app(Sito::class)->importa();
        $this->assertSame($prima, [Voce::count(), Area::count(), Contenuto::count()]);
        $this->come('dirigente');
        $ids = Area::orderBy('ordine')->pluck('id')->reverse()->values()->all();
        $this->postJson('/gestione-sito/ordine/aree', ['ids' => $ids])->assertNoContent();
        $this->assertSame($ids, Area::orderBy('ordine')->pluck('id')->all());
        $area = Area::create(['tipo' => 'collegamenti']);
        $this->post("/gestione-sito/aree/{$area->id}/elementi", ['titolo' => 'Biblioteca'])->assertSessionHasErrors();
        $this->post("/gestione-sito/aree/{$area->id}/elementi", ['titolo' => 'Biblioteca', 'url' => 'https://example.org'])->assertSessionHasNoErrors();
        $this->get('/sito')->assertSee('Biblioteca');
        $scuola = Voce::firstWhere('chiave', 'scuola');
        $this->delete("/gestione-sito/menu/{$scuola->id}")->assertStatus(422);
        $this->put("/gestione-sito/menu/{$scuola->id}", ['visibile_solo' => 1])->assertStatus(422);
        $this->post('/gestione-sito/menu', ['nome' => 'PNRR', 'url' => 'https://example.org'])->assertSessionHasNoErrors();
        $c = $this->crea('notizia', ['titolo' => 'Da buttare']);
        $this->delete("/gestione-sito/contenuti/{$c->id}")->assertSessionHasNoErrors();
        $this->get('/gestione-sito/contenuti?stato=cestino')->assertSee('Da buttare');
        $this->get("/gestione-sito/contenuti/{$c->id}/modifica")->assertOk();
        $this->post("/gestione-sito/contenuti/{$c->id}/ripristina")->assertSessionHasNoErrors();
        $this->assertSame('bozza', $c->fresh()->stato);
        $this->put('/impostazioni/istituto', ['istituto_nome' => 'Istituto di prova', 'sito_motto' => 'Imparare insieme', 'sito_facebook' => 'https://facebook.com/x', 'sito_pagina_privacy' => impostazione('sito_pagina_privacy'), 'sito_pagina_note' => impostazione('sito_pagina_note')])->assertSessionHasNoErrors();
        $this->get('/sito')->assertSee('Imparare insieme')->assertSee('https://facebook.com/x');
    }

    public function test_accesso_dal_sito_e_installazione(): void
    {
        $this->accendi();
        $this->from('/')->post('/login', ['username' => 'nessuno', 'password' => 'x'])->assertRedirect('/');
        $this->get('/')->assertSee('data-apri', false);
        User::query()->where('ruolo', Ruolo::Dirigente)->update(['ruolo' => Ruolo::Vicedirigente]);
        Impostazione::scrivi('sito_attivo', '0');
        Voce::query()->delete();
        $this->artisan('registro:installa', ['--scuola' => 'Scuola Nuova', '--cognome' => 'Verdi', '--nome' => 'Anna', '--codice-fiscale' => CodiceFiscale::calcola('Verdi', 'Anna', 'F', '1970-05-01', 'H501'), '--sito' => true, '--moduli' => 'registro,sostituzioni,sito'])->assertSuccessful();
        $this->assertSame(['registro', 'orario', 'sostituzioni', 'sito'], ModuliRegistro::accesi());
        $this->assertTrue(app(Sito::class)->attivo());
        $this->visitatore();
        $this->get('/')->assertOk()->assertSee('Scuola Nuova');
    }
}
