<?php

namespace Tests\Feature;

use App\Models\Sito\Contenuto;
use App\Models\Sito\File;
use App\Models\Sito\Importazione;
use App\Models\Sito\Minisito;
use App\Models\Sito\Reindirizzamento;
use App\Models\User;
use App\Services\RispostaWeb;
use App\Services\ScaricaWeb;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Support\WebFinto;
use Tests\TestCase;

class ImportaMinisitoTest extends TestCase
{
    private const B = 'https://giornalino.example';

    private Minisito $m;

    private Minisito $altro;

    private WebFinto $web;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->m = Minisito::firstWhere('slug', 'erasmus');
        $this->altro = Minisito::firstWhere('slug', 'biblioteca');
        $this->m->update(['tema' => 'giornalino', 'rubriche' => [['id' => 1, 'nome' => 'Sport']], 'stato' => 'pubblicato']);
        $this->m->refresh();
        $png = UploadedFile::fake()->image('foto.png', 40, 30)->getContent();
        $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF";
        $file = fn ($corpo, $nome) => new RispostaWeb('https://file.example/x', 200, $corpo, ['content-disposition' => 'attachment; filename="'.$nome.'"']);
        $elenco = fn ($r) => self::B."/wp-json/wp/v2/$r?per_page=100&page=1&_fields=id%2Cdate%2Cdate_gmt%2Clink%2Ctitle%2Cslug";
        $voce = fn ($id, $titolo, $p) => ['id' => $id, 'date' => '2025-03-0'.$id.'T10:00:00', 'link' => self::B."/$p/", 'title' => ['rendered' => $titolo], 'slug' => $p];
        $intero = fn ($id, $titolo, $p, $testo, $cat = []) => $voce($id, $titolo, $p) + ['content' => ['rendered' => $testo], 'excerpt' => ['rendered' => ''], '_embedded' => ['wp:term' => [array_map(fn ($c) => ['taxonomy' => 'category', 'name' => $c], $cat), [['taxonomy' => 'post_tag', 'name' => 'etichetta']]]]];
        $home = '<html><head><link rel="https://api.w.org/" href="'.self::B.'/wp-json/"></head><body><p>Ciao</p></body></html>';
        $this->web = new WebFinto([
            self::B => $home, self::B.'/' => $home,
            self::B.'/wp-json/wp/v2/types' => ['post' => ['rest_base' => 'posts'], 'page' => ['rest_base' => 'pages']],
            $elenco('posts') => [$voce(1, 'La finale', 'finale'), $voce(2, 'Un film da vedere', 'film')],
            $elenco('pages') => [$voce(3, 'La redazione', 'redazione')],
            self::B.'/wp-json/wp/v2/posts/1?_embed=1' => $intero(1, 'La finale', 'finale', '<p>Vittoria! Leggi <a href="'.self::B.'/film/">il film</a>.</p><p><a href="'.self::B.'/foto-grande.png"><img src="'.self::B.'/foto.png"></a> <a href="'.self::B.'/persa.png"><img src="'.self::B.'/foto.png"></a></p><p><a href="'.self::B.'/tabellino.pdf">Tabellino</a></p><script>alert(1)</script>', ['Sport']),
            self::B.'/wp-json/wp/v2/posts/2?_embed=1' => $intero(2, 'Un film da vedere', 'film', '<p>Bello.</p>', ['Cinema']),
            self::B.'/wp-json/wp/v2/pages/3?_embed=1' => $intero(3, 'La redazione', 'redazione', '<p>Siamo noi.</p><figure><video src="/riprese/gita%20a%20Roma.mp4"></video></figure><figure><iframe src="https://www.youtube.com/embed/UFZO70gDQLI?feature=oembed&start=64" title="Il trailer"></iframe></figure>'),
            self::B.'/foto.png' => $file($png, 'foto.png'), self::B.'/foto-grande.png' => $file($png, 'foto-grande.png'), self::B.'/tabellino.pdf' => $file($pdf, 'tabellino.pdf'),
        ]);
        $this->app->instance(ScaricaWeb::class, $this->web);
    }

    private function rotta(string $nome, ?Importazione $i = null, ?Minisito $m = null): string
    {
        return route('gestione-minisiti.importa.'.$nome, array_filter([$m ?? $this->m, $i]));
    }

    private function importa(string $stato = 'pubblicato', bool $rubriche = true): Importazione
    {
        $this->come('dirigente');
        $this->post($this->rotta('crea'), ['indirizzo' => self::B, 'fonte' => 'wordpress', 'titolare' => 1])->assertSessionHasNoErrors();
        $i = Importazione::latest('id')->firstOrFail();
        $this->finoInFondo($i);
        $this->get($this->rotta('mostra', $i))->assertOk()->assertSee('Articoli');
        $this->post($this->rotta('avvia', $i), ['tipi' => ['notizia', 'pagina'], 'stato' => $stato] + ($rubriche ? ['rubriche' => 1] : []))->assertSessionHasNoErrors();
        $this->finoInFondo($i);

        return $i;
    }

    private function finoInFondo(Importazione $i): void
    {
        for ($n = 0; $n < 10 && $i->refresh()->inCorso(); $n++) {
            $this->postJson($this->rotta('avanza', $i))->assertOk();
        }
        $this->assertFalse($i->inCorso());
    }

    /** Quello che non deve cambiare: sito della scuola e altri minisiti. */
    private function fuori(): array
    {
        return [Contenuto::withTrashed()->count(), File::where(fn ($q) => $q->whereNull('minisito_id')->orWhere('minisito_id', '!=', $this->m->id))->count(), $this->altro->contenuti()->withTrashed()->count(), Reindirizzamento::whereNotNull('contenuto_id')->count()];
    }

    public function test_tutto_resta_nel_minisito_scelto(): void
    {
        $prima = $this->fuori();
        $i = $this->importa();
        $this->assertSame(['finita', $this->m->id], [$i->stato, $i->minisito_id]);
        $this->assertSame($prima, $this->fuori());

        $finale = $this->m->contenuti()->firstWhere('titolo', 'La finale');
        $film = $this->m->contenuti()->firstWhere('titolo', 'Un film da vedere');
        $this->assertSame(['notizia', 'pubblicato', '2025-03-01', 1], [$finale->tipo, $finale->stato, $finale->pubblicato_il->format('Y-m-d'), $finale->rubrica_id]);
        $this->assertSame('pagina', $this->m->contenuti()->firstWhere('titolo', 'La redazione')->tipo);
        // La rubrica che manca nasce dalla categoria, non dalle etichette.
        $this->assertSame(['Sport', 'Cinema'], array_column($this->m->refresh()->rubriche, 'nome'));
        $this->assertSame($this->m->rubrica('cinema')['id'], $film->rubrica_id);
        $this->assertStringContainsString('src="/file/', $finale->testo);
        // L'immagine che si apre toccando quella piccola è copiata; se non c'è più si apre quella piccola.
        $file = fn ($nome) => File::where('minisito_id', $this->m->id)->where('nome', $nome)->sole()->indirizzo;
        $this->assertStringContainsString('<a href="'.$file('foto-grande.png').'"', $finale->testo);
        $this->assertStringContainsString('<a href="'.$file('foto.png').'"', $finale->testo);
        $this->assertStringNotContainsString('alert', $finale->testo);
        $this->assertStringNotContainsString(self::B, $finale->testo);
        $this->assertStringContainsString($this->m->canonico($film->percorso), $finale->testo);
        $this->assertSame(3, File::where('minisito_id', $this->m->id)->where('created_at', '>=', $i->created_at)->count());
        // Il video dell'altro sito si segnala, quello di YouTube ha il suo lettore.
        $redazione = $this->m->contenuti()->firstWhere('titolo', 'La redazione');
        $this->assertSame(['La redazione'], $i->voci()->where('nota', 'like', 'Video non copiato: gita a Roma.mp4.%')->pluck('titolo')->all());
        $this->get($this->rotta('mostra', $i))->assertSee('Video non copiato');
        $this->get($this->m->url($redazione->percorso))->assertOk()->assertSee('data-video="https://www.youtube-nocookie.com/embed/UFZO70gDQLI?start=64"', false)->assertSee('Il trailer')->assertSee('gita%20a%20Roma.mp4', false);
        // Fuori dall'elenco del sito della scuola.
        $this->get(route('gestione-sito.trasferimento'))->assertOk()->assertDontSee('giornalino.example');
        $this->get(route('gestione-minisiti.importa', $this->altro))->assertOk()->assertDontSee('giornalino.example');
        auth()->logout();
        $this->get($this->m->url($finale->percorso))->assertOk()->assertSee('Vittoria!');
        $this->get('/finale/')->assertNotFound();
    }

    public function test_solo_un_adulto_che_amministra_quel_minisito(): void
    {
        $i = $this->importa('bozza');
        // L'importazione di un minisito non si apre da un altro né dal sito della scuola, e viceversa.
        foreach (['mostra' => 'get', 'avanza' => 'post', 'avvia' => 'post', 'cerca' => 'post', 'ferma' => 'post', 'pubblica' => 'post', 'elimina' => 'delete'] as $nome => $metodo) {
            $this->assertSame(404, $this->$metodo($this->rotta($nome, $i, $this->altro))->status(), "altro $nome");
            $this->assertSame(404, $this->$metodo(route("gestione-sito.trasferimento.$nome", $i))->status(), "sito $nome");
        }
        $scuola = Importazione::create(['fonte' => 'wordpress', 'indirizzo' => 'https://x.example', 'stato' => 'pronta', 'cursore' => [], 'autore_id' => auth()->id()]);
        $this->get($this->rotta('mostra', $scuola))->assertNotFound();

        $docente = User::firstWhere('username', 'docente.scienze');
        $studente = User::firstWhere('username', 'studente1');
        $this->m->persone()->whereIn('user_id', [$docente->id, $studente->id])->delete();
        foreach ([$docente, $studente] as $u) {
            $this->actingAs($u->fresh())->get($this->rotta('mostra', $i))->assertForbidden();
        }
        $this->m->persone()->create(['user_id' => $docente->id, 'ruolo' => 'redattore']);
        $this->actingAs($docente->fresh())->get(route('gestione-minisiti.importa', $this->m))->assertForbidden();
        $this->post($this->rotta('pubblica', $i))->assertForbidden();
        $this->m->persone()->where('user_id', $docente->id)->update(['ruolo' => 'amministratore']);
        $this->m->persone()->create(['user_id' => $studente->id, 'ruolo' => 'amministratore']);
        $this->actingAs($docente->fresh())->get($this->rotta('mostra', $i))->assertOk();
        $this->get(route('gestione-minisiti.importa', $this->altro))->assertForbidden();
        $this->actingAs($studente->fresh())->post($this->rotta('crea'), ['indirizzo' => self::B, 'titolare' => 1])->assertForbidden();
        $this->assertSame(0, $this->m->contenuti()->where('titolo', 'La finale')->where('stato', 'pubblicato')->count());
    }

    public function test_annulla_toglie_solo_cio_che_ha_copiato(): void
    {
        $prima = [$this->m->contenuti()->withTrashed()->count(), File::count()];
        $fuori = $this->fuori();
        $i = $this->importa('bozza', false);
        $this->assertSame(['Sport'], array_column($this->m->refresh()->rubriche, 'nome'));
        $this->post($this->rotta('pubblica', $i))->assertSessionHasNoErrors();
        $film = $this->m->contenuti()->firstWhere('titolo', 'Un film da vedere');
        $this->assertSame('pubblicato', $film->stato);
        $film->update(['testo' => '<p>Corretto a mano.</p>']);
        $this->delete($this->rotta('elimina', $i))->assertRedirect(route('gestione-minisiti.importa', $this->m));
        $this->assertNotNull($film->fresh());
        $this->assertSame([$prima[0] + 1, $prima[1]], [$this->m->contenuti()->withTrashed()->count(), File::count()]);
        $this->assertSame($fuori, $this->fuori());
    }

    public function test_vecchi_indirizzi_solo_sul_dominio_del_minisito(): void
    {
        $this->importa();
        $this->m->update(['dominio' => 'giornale.scuola-esempio.it', 'dominio_verificato_il' => now()]);
        auth()->logout();
        $film = $this->m->contenuti()->firstWhere('titolo', 'Un film da vedere');
        $va = fn (string $p) => tap($this->get("http://giornale.scuola-esempio.it$p"), fn () => URL::setRequest(Request::create((string) config('app.url'))));
        $r = $va('/film/');
        $this->assertSame(301, $r->status());
        $this->assertStringEndsWith($film->percorso, $r->headers->get('Location'));
        $film->update(['stato' => 'bozza']);
        $va('/film/')->assertNotFound();
        $va('/mai-esistito')->assertNotFound();
    }
}
