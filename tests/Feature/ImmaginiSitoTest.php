<?php

namespace Tests\Feature;

use App\Models\Circolare;
use App\Models\Classe;
use App\Models\ImmagineTesto;
use App\Models\ImmagineTestoUso;
use App\Models\Periodo;
use App\Models\Riunione;
use App\Models\Scrutinio;
use App\Models\Sito\Contenuto;
use App\Models\Sito\File;
use App\Models\User;
use App\Services\DestinatariCircolare;
use App\Services\ImmaginiTesto;
use App\Services\Sito;
use App\Support\TestoFormattato;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImmaginiSitoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function da(string $username): static
    {
        $this->come($username);

        return $this;
    }

    private function visitatore(): static
    {
        auth()->logout();
        $this->app['auth']->forgetGuards();

        return $this;
    }

    private function foto(string $nome = 'foto.jpg', int $lato = 900): UploadedFile
    {
        return UploadedFile::fake()->image($nome, $lato, 600);
    }

    private function carica(array $dati = []): File
    {
        $this->da('vicedirigente')->post('/gestione-sito/raccolta', $dati + ['immagini' => [$this->foto()]])->assertSessionHasNoErrors();

        return File::latest('id')->first();
    }

    /** Carica un'immagine nei testi riservati e ne restituisce l'indirizzo. */
    private function riservata(string $chi): string
    {
        return $this->da($chi)->postJson('/immagini-testo', ['file' => $this->foto()])->assertOk()->json('location');
    }

    public function test_raccolta_solo_per_chi_gestisce_il_sito(): void
    {
        $this->get('/gestione-sito/raccolta')->assertRedirect('/login');
        foreach (['docente.italiano', 'studente1', 'genitore1'] as $u) {
            $this->da($u)->get('/gestione-sito/raccolta')->assertForbidden();
            $this->da($u)->post('/gestione-sito/raccolta', ['immagini' => [$this->foto()]])->assertForbidden();
            $this->da($u)->get('/gestione-sito/scegli-immagine')->assertForbidden();
        }
        $this->assertSame(0, File::count());
        $this->da('vicedirigente')->get('/gestione-sito/raccolta')->assertOk()->assertSee('Carica immagini');
    }

    public function test_caricamento_di_piu_immagini_ricerca_e_modifica(): void
    {
        $this->da('vicedirigente')->post('/gestione-sito/raccolta', ['immagini' => [$this->foto('a.jpg'), $this->foto('b.png')], 'etichetta' => 'Laboratorio', 'descrizione' => 'Banchi e provette', 'parole' => 'chimica, open day'])->assertSessionHasNoErrors();
        $this->assertSame(['Laboratorio 1', 'Laboratorio 2'], File::orderBy('id')->pluck('etichetta')->all());
        $palestra = $this->carica(['immagini' => [$this->foto('palestra.jpg')]]);
        $this->assertSame('palestra', $palestra->etichetta);

        $cerca = fn (string $q) => $this->da('vicedirigente')->get('/gestione-sito/raccolta?q='.urlencode($q))->assertOk();
        $cerca('open')->assertSee('Laboratorio 1')->assertDontSee('<strong>palestra', false);
        $cerca('Laboratorio 2')->assertDontSee('Laboratorio 1<', false)->assertSee('Laboratorio 2');
        $cerca('palestra')->assertSee('palestra')->assertDontSee('Laboratorio 1');
        $this->da('vicedirigente')->getJson('/gestione-sito/scegli-immagine?q=chimica')->assertOk()->assertJsonCount(2, 'immagini')->assertJsonPath('altre', false);

        $this->da('vicedirigente')->put("/gestione-sito/raccolta/{$palestra->id}", ['etichetta' => 'Palestra nuova', 'parole' => 'sport'])->assertSessionHasNoErrors();
        $cerca('sport')->assertSee('Palestra nuova');
        // Le immagini non sono nella pagina dei file, e i file non sono fra le immagini.
        $this->da('vicedirigente')->post('/gestione-sito/file', ['file' => [UploadedFile::fake()->createWithContent('regolamento.pdf', "%PDF-1.4\n%%EOF")]])->assertSessionHasNoErrors();
        $this->da('vicedirigente')->get('/gestione-sito/file')->assertSee('regolamento')->assertDontSee('Palestra nuova');
        $this->da('vicedirigente')->get('/gestione-sito/raccolta')->assertDontSee('regolamento');
    }

    public function test_caricamenti_non_validi(): void
    {
        $svg = UploadedFile::fake()->createWithContent('disegno.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $finta = UploadedFile::fake()->createWithContent('foto.jpg', '<?php echo 1;');
        $html = UploadedFile::fake()->createWithContent('foto.png', '<html><script>alert(1)</script></html>');
        foreach ([$svg, $finta, $html, UploadedFile::fake()->create('grande.jpg', 30000, 'image/jpeg')] as $f) {
            $this->da('vicedirigente')->postJson('/gestione-sito/raccolta', ['immagini' => [$f]])->assertUnprocessable();
            $this->da('docente.italiano')->postJson('/immagini-testo', ['file' => $f])->assertUnprocessable();
        }
        $this->assertSame(0, File::count() + ImmagineTesto::count());
    }

    public function test_miniatura_piu_piccola_e_avviso_se_usata(): void
    {
        $f = $this->carica();
        app(Sito::class)->attiva(true);
        $r = $this->visitatore()->get($f->miniatura)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame(400, getimagesizefromstring($r->streamedContent())[0]);
        $this->assertSame(900, getimagesizefromstring($this->get($f->indirizzo)->assertOk()->streamedContent())[0]);

        $c = Contenuto::create(['tipo' => 'notizia', 'titolo' => 'Notizia con foto', 'testo' => '<p><img src="'.$f->indirizzo.'" alt="x"></p>', 'stato' => 'pubblicato']);
        $this->da('vicedirigente')->delete("/gestione-sito/file/{$f->id}")->assertSessionHasErrors();
        $this->assertNotSoftDeleted($f);
        $c->update(['testo' => '<p>Senza foto</p>']);
        $this->da('vicedirigente')->delete("/gestione-sito/file/{$f->id}")->assertSessionHasNoErrors();
        $this->assertSoftDeleted($f);
        $this->get($f->miniatura)->assertNotFound();
        $this->da('vicedirigente')->delete("/gestione-sito/file/{$f->id}");
        $this->assertSame([], Storage::allFiles('sito'));
    }

    public function test_immagine_usata_in_un_campo_json_e_riconosciuta(): void
    {
        $f = $this->carica();
        Contenuto::create(['tipo' => 'progetto', 'titolo' => 'Progetto con foto', 'dati' => ['obiettivi' => '<p><img src="'.$f->indirizzo.'" alt="x"></p>']]);
        $this->da('vicedirigente')->delete("/gestione-sito/file/{$f->id}")->assertSessionHasErrors();
    }

    public function test_migrazione_delle_immagini_gia_presenti(): void
    {
        Storage::put('sito/x.jpg', $this->foto()->getContent());
        $m = require database_path('migrations/2026_12_31_000300_divide_immagini_e_file_del_sito.php');
        $m->down();
        $this->assertFalse(Schema::hasColumn('sito_file', 'etichetta'));
        $base = ['cartella' => 'Open day', 'percorso' => 'sito/x.jpg', 'dimensione' => 1, 'created_at' => now()];
        $con = DB::table('sito_file')->insertGetId($base + ['nome' => 'IMG_1.jpg', 'mime' => 'image/jpeg', 'descrizione' => 'Aula magna']);
        $senza = DB::table('sito_file')->insertGetId($base + ['nome' => 'cortile.png', 'mime' => 'image/png']);
        $pdf = DB::table('sito_file')->insertGetId($base + ['nome' => 'atto.pdf', 'mime' => 'application/pdf', 'descrizione' => 'Atto']);
        $vecchio = "/file/$con/img-1.jpg";
        $m->up();

        $this->assertSame(['Aula magna', 'cortile', null], array_map(fn ($id) => File::find($id)->etichetta, [$con, $senza, $pdf]));
        $this->assertSame('Aula magna', File::find($con)->descrizione);
        $this->da('vicedirigente')->get('/gestione-sito/raccolta?q=open')->assertSee('Aula magna')->assertSee('cortile')->assertDontSee('Atto');
        $this->da('vicedirigente')->get('/gestione-sito/file')->assertSee('Atto')->assertDontSee('cortile');
        $this->get($vecchio)->assertOk();
    }

    public function test_immagine_di_una_circolare_riservata_ai_destinatari(): void
    {
        $url = $this->riservata('vicedirigente');
        $this->assertSame(0, File::count());
        // Prima del salvataggio la vede solo chi l'ha caricata.
        $this->da('vicedirigente')->get($url)->assertOk();
        $this->da('docente.italiano')->get($url)->assertNotFound();

        $c = Circolare::create(['anno_scolastico_id' => anno_corrente()->id, 'tipo' => 'circolare', 'numero' => 900, 'titolo' => 'Solo docenti', 'testo' => '<p><img src="'.$url.'" alt="Mappa"></p>', 'autore_id' => User::firstWhere('username', 'vicedirigente')->id]);
        $c->regole()->create(['gruppo' => 'docenti']);
        app(DestinatariCircolare::class)->aggiorna($c);
        $this->assertStringContainsString($url, $c->fresh()->testo);
        $this->da('docente.italiano')->get($url)->assertNotFound(); // non ancora pubblicata
        $c->update(['pubblicata_il' => now()]);
        $this->da('docente.italiano')->get($url)->assertOk();
        foreach (['studente1', 'genitore1'] as $u) {
            $this->da($u)->get($url)->assertNotFound();
        }
        $this->visitatore()->get($url)->assertNotFound();
        $this->da('vicedirigente')->get('/gestione-sito/raccolta')->assertDontSee('immagini-testo', false);

        // Il PDF la contiene.
        $pdf = $this->da('docente.italiano')->get(route('circolari.pdf', $c))->assertOk()->getContent();
        $this->assertStringContainsString('/Subtype /Image', $pdf);

        // Tolta dal testo resta solo nelle versioni precedenti.
        $c->update(['testo' => '<p>Senza immagine</p>']);
        $this->da('docente.italiano')->get($url)->assertNotFound();
    }

    public function test_immagini_di_verbali_e_scrutini(): void
    {
        $url = $this->riservata('docente.italiano');
        $s = Scrutinio::create(['classe_id' => Classe::correnti()->first()->id, 'periodo_id' => Periodo::first()->id]);
        $s->update(['verbale' => '<p><img src="'.$url.'" alt="Tabella"></p>']);
        $this->assertSame(1, ImmagineTestoUso::where('attuale', true)->count());
        $this->da('dirigente')->get($url)->assertOk();
        foreach (['studente1', 'genitore1'] as $u) {
            $this->da($u)->get($url)->assertNotFound();
        }

        $url = $this->riservata('dirigente');
        $r = Riunione::firstOrFail();
        $r->update(['verbale' => '<p><img src="'.$url.'" alt="Schema"></p>']);
        $this->da('studente1')->get($url)->assertNotFound();
    }

    public function test_caricamento_nei_testi_solo_per_chi_scrive_documenti(): void
    {
        $this->postJson('/immagini-testo', ['file' => $this->foto()])->assertUnauthorized();
        foreach (['studente1', 'genitore1'] as $u) {
            $this->da($u)->postJson('/immagini-testo', ['file' => $this->foto()])->assertForbidden();
        }
        // Dalla raccolta del sito copia solo chi gestisce il sito.
        $f = $this->carica();
        $this->da('docente.italiano')->postJson('/immagini-testo/da-raccolta', ['id' => $f->id])->assertForbidden();
        $url = $this->da('vicedirigente')->postJson('/immagini-testo/da-raccolta', ['id' => $f->id])->assertOk()->json('location');
        $this->da('vicedirigente')->get($url)->assertOk();
    }

    public function test_la_ripulitura_lascia_solo_immagini_del_registro(): void
    {
        $chiave = str_repeat('a', 40);
        foreach (['https://esempio.org/x.png', '//esempio.org/file/1/x.png', '/\\esempio.org/file/1/x.png', 'data:image/png;base64,'.str_repeat('A', 5000), 'javascript:alert(1)', '/immagini-testo/corta', "/immagini-testo/$chiave/../../login", "https://esempio.org/immagini-testo/$chiave"] as $src) {
            $this->assertStringNotContainsString('src=', (string) TestoFormattato::pulisci('<p>a<img src="'.$src.'" alt="x"></p>'), $src);
            $this->assertStringNotContainsString('src=', (string) TestoFormattato::pulisci('<p>a<img src="'.$src.'" alt="x"></p>', true), $src);
        }
        $this->assertStringContainsString("/immagini-testo/$chiave", TestoFormattato::pulisci('<p><img src="/immagini-testo/'.$chiave.'" alt="x"></p>'));
        $this->assertStringContainsString('/file/3/foto.jpg', TestoFormattato::pulisci('<p><img src="/file/3/foto.jpg" alt="x"></p>', true));
        // Ogni ambito accetta solo le proprie.
        $this->assertStringNotContainsString('src=', (string) TestoFormattato::pulisci('<p>a<img src="/file/3/foto.jpg" alt="x"></p>'));
    }

    public function test_editor_con_caricamento_solo_per_chi_puo(): void
    {
        $this->da('docente.italiano')->get('/agenda')->assertOk()->assertSee('data-carica="'.route('immagini-testo.carica').'"', false)->assertDontSee('data-raccolta', false);
        $this->da('vicedirigente')->get(route('circolari.create'))->assertOk()->assertSee('data-raccolta', false)->assertSee('data-copia', false);
        $this->da('vicedirigente')->get('/gestione-sito/contenuti/nuovo/notizia')->assertOk()->assertSee('data-scegli', false);
    }

    public function test_pulizia_delle_immagini_mai_usate(): void
    {
        $usata = $this->riservata('docente.italiano');
        $this->riservata('docente.italiano');
        Circolare::first()->update(['testo' => '<p><img src="'.$usata.'" alt="x"></p>']);
        $this->assertSame(0, app(ImmaginiTesto::class)->pulisci());
        $this->travel(31)->days();
        $this->assertSame(1, app(ImmaginiTesto::class)->pulisci());
        $this->assertCount(1, Storage::allFiles('immagini-testo'));
    }
}
