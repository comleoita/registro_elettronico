<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\Avviso;
use App\Models\Impostazione;
use App\Models\Sito\Contenuto;
use App\Models\Sito\File;
use App\Models\Sito\Minisito;
use App\Models\Sito\MinisitoContenuto;
use App\Models\User;
use App\Services\Minisiti;
use App\Services\Sito;
use App\Support\Contrasto;
use App\Support\VociMenu;
use ArrayObject;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MinisitiTest extends TestCase
{
    private const DOMINIO = 'erasmus.scuola-esempio.it';

    private Minisito $erasmus;

    private Minisito $biblioteca;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->erasmus = Minisito::firstWhere('slug', 'erasmus');
        $this->biblioteca = Minisito::firstWhere('slug', 'biblioteca');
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

    private function gestione(string $coda = '', ?Minisito $m = null): string
    {
        return '/gestione-minisiti/'.($m ?? $this->erasmus)->id.$coda;
    }

    private function pagina(string $titolo = 'Il progetto'): MinisitoContenuto
    {
        return $this->erasmus->contenuti()->firstWhere('titolo', $titolo);
    }

    private function sulDominio(string $percorso = '/', string $host = self::DOMINIO): TestResponse
    {
        $r = $this->visitatore()->get("http://$host$percorso");
        URL::setRequest(Request::create((string) config('app.url'))); // gli indirizzi relativi dei test tornano al registro

        return $r;
    }

    private function collega(bool $principale = false): void
    {
        $this->erasmus->update(['dominio' => self::DOMINIO, 'dominio_verificato_il' => now(), 'dominio_principale' => $principale]);
    }

    private function privacy(): void
    {
        $c = Contenuto::create(['tipo' => 'pagina', 'titolo' => 'Privacy', 'testo' => '<p>Come trattiamo i dati</p>', 'stato' => 'pubblicato']);
        Impostazione::scrivi('sito_pagina_privacy', (string) $c->id);
    }

    // --- Creazione e permessi

    public function test_li_crea_solo_chi_gestisce_il_sito(): void
    {
        foreach (['docente.inglese', 'studente1'] as $u) {
            $this->da($u)->post('/gestione-minisiti', ['nome' => 'Mio'])->assertForbidden();
        }
        $this->da('genitore1')->get('/gestione-minisiti')->assertForbidden();
        $this->da('docente.scienze')->get('/gestione-minisiti')->assertForbidden();
        $this->visitatore()->get('/gestione-minisiti')->assertRedirect('/login');
        $this->da('vicedirigente')->get('/gestione-minisiti')->assertOk()->assertSee('Erasmus (esempio)')->assertSee('Biblioteca (esempio)');
        $this->post('/gestione-minisiti', ['nome' => 'eTwinning 2026'])->assertSessionHasNoErrors();
        $m = Minisito::firstWhere('slug', 'etwinning-2026');
        $this->assertSame('bozza', $m->stato);
        $this->assertSame('home', $m->contenuti()->sole()->tipo);
        $this->visitatore()->get('/minisiti/etwinning-2026')->assertNotFound();
    }

    public function test_le_pagine_di_gestione_si_aprono_secondo_il_ruolo(): void
    {
        $contenuto = '/contenuti/'.$this->pagina()->id;
        $redattore = ['', '/immagini', '/file', '/nuovo/pagina', '/nuovo/notizia', $contenuto, '/scegli-immagine', '/elenchi/collegamenti'];
        $amministratore = ['/aspetto', '/menu', '/persone'];
        $prove = ['vicedirigente' => [[...$redattore, ...$amministratore, '/indirizzo'], []], 'docente.inglese' => [[...$redattore, ...$amministratore], ['/indirizzo']], 'studente1' => [$redattore, [...$amministratore, '/indirizzo']], 'studente2' => [[], [...$redattore, ...$amministratore, '/indirizzo']], 'docente.scienze' => [[], [...$redattore, ...$amministratore]], 'genitore1' => [[], $redattore]];
        foreach ($prove as $u => [$si, $no]) {
            foreach ($si as $p) {
                $this->da($u)->get($this->gestione($p))->assertOk();
            }
            foreach ($no as $p) {
                $this->da($u)->get($this->gestione($p))->assertForbidden();
            }
        }
    }

    public function test_chi_cura_un_minisito_non_tocca_gli_altri_ne_il_sito(): void
    {
        $altra = $this->biblioteca->contenuti()->firstWhere('tipo', 'pagina');
        foreach (['docente.inglese', 'studente1'] as $u) {
            foreach (['', '/immagini', '/aspetto', '/menu', '/persone', '/contenuti/'.$altra->id] as $p) {
                $this->da($u)->get($this->gestione($p, $this->biblioteca))->assertForbidden();
            }
            // Nemmeno passando il contenuto di un altro minisito dall'indirizzo del proprio.
            $this->da($u)->get($this->gestione('/contenuti/'.$altra->id))->assertNotFound();
            $this->da($u)->put($this->gestione('/contenuti/'.$altra->id), ['titolo' => 'Preso'])->assertNotFound();
            foreach (['gestione-sito', 'gestione-sito/file', 'gestione-sito/raccolta', 'gestione-sito/contenuti', 'gestione-sito/menu'] as $p) {
                $this->da($u)->get($p)->assertForbidden();
            }
            foreach (['put' => '/indirizzo', 'post' => '/verifica', 'delete' => ''] as $metodo => $p) {
                $this->da($u)->$metodo($this->gestione($p), ['slug' => 'mio', 'dominio' => 'mio.esempio.it'])->assertForbidden();
            }
            $this->da($u)->put($this->gestione('/persone/studenti'), ['studenti_pubblicano' => 1])->assertForbidden();
            $this->da($u)->put($this->gestione('/sospeso'), ['sospeso' => 0])->assertForbidden();
        }
        $this->assertSame('Orari e prestito', $altra->fresh()->titolo);
        $this->assertSame('erasmus', $this->erasmus->fresh()->slug);
    }

    public function test_menu_dello_studente_solo_minisiti(): void
    {
        $nomi = fn (string $u) => array_column(VociMenu::per(User::firstWhere('username', $u)), 'nome');
        $this->assertContains('Minisiti', $nomi('studente1'));
        $this->assertNotContains('Sito web', $nomi('studente1'));
        $this->assertNotContains('Minisiti', $nomi('studente2'));
        $this->da('studente1')->get('/')->assertOk()->assertSee(route('gestione-minisiti.index'), false)->assertDontSee('gestione-sito', false);
        $this->get('/gestione-minisiti')->assertRedirect($this->gestione());
    }

    public function test_perde_l_accesso_chi_esce_o_e_disattivato(): void
    {
        $u = User::firstWhere('username', 'studente1');
        $this->da('studente1')->get($this->gestione())->assertOk();
        $u->alunno->iscrizioneCorrente->update(['al' => today()->subDay()]);
        $this->da('studente1')->get($this->gestione())->assertForbidden();
        $this->get('/')->assertDontSee('gestione-minisiti', false);
        $u->alunno->iscrizioneCorrente->update(['al' => null]);
        $this->da('studente1')->get($this->gestione())->assertOk();
        $u->update(['attivo' => false]);
        $this->assertTrue($u->fresh()->minisitiAffidati()->isEmpty());
        $this->assertNotSame(200, $this->da('studente1')->get($this->gestione())->status());
    }

    // --- Contenuti degli studenti

    public function test_lo_studente_redattore_propone_e_l_amministratore_pubblica(): void
    {
        $p = $this->pagina();
        $testo = $p->testo;
        $this->da('studente1')->put($this->gestione('/contenuti/'.$p->id), ['titolo' => 'Titolo cambiato', 'testo' => '<p>Testo nuovo</p>', 'azione' => 'pubblica'])->assertSessionHasNoErrors();
        $this->assertSame([$testo, 'Il progetto'], [$p->fresh()->testo, $p->fresh()->titolo]);
        $this->visitatore()->get('/minisiti/erasmus/pagine/il-progetto?proposta=1')->assertOk()->assertDontSee('Testo nuovo');
        $this->assertTrue(Avviso::where('user_id', User::firstWhere('username', 'docente.inglese')->id)->where('titolo', 'like', '%da approvare%')->exists());

        $this->da('studente1')->post($this->gestione("/contenuti/{$p->id}/proposta"), ['esito' => 'approva'])->assertForbidden();
        $this->da('docente.inglese')->get('/minisiti/erasmus/pagine/il-progetto?proposta=1')->assertSee('Testo nuovo');
        $this->post($this->gestione("/contenuti/{$p->id}/proposta"), ['esito' => 'approva'])->assertSessionHasNoErrors();
        $this->visitatore()->get('/minisiti/erasmus/pagine/il-progetto')->assertSee('Testo nuovo')->assertSee('Titolo cambiato');

        // La versione precedente resta e si può ripristinare, ma non dallo studente.
        $v = $p->versioni()->first();
        $this->assertSame($testo, $v->testo);
        $this->da('studente1')->post($this->gestione("/contenuti/{$p->id}/versione"), ['versione' => $v->id])->assertForbidden();
        $this->da('docente.inglese')->post($this->gestione("/contenuti/{$p->id}/versione"), ['versione' => $v->id])->assertSessionHasNoErrors();
        $this->assertSame($testo, $p->fresh()->testo);
    }

    public function test_lo_studente_redattore_crea_solo_bozze_salvo_consenso(): void
    {
        $this->da('studente1')->post($this->gestione('/contenuti/notizia'), ['titolo' => 'Partenza', 'testo' => '<p>Si parte</p>', 'azione' => 'pubblica', 'stato' => 'pubblicato'])->assertSessionHasNoErrors();
        $n = $this->pagina('Partenza');
        $this->assertSame('da_approvare', $n->stato);
        $this->visitatore()->get('/minisiti/erasmus/notizie/partenza')->assertNotFound();
        $this->get('/minisiti/erasmus/notizie')->assertOk()->assertDontSee('Partenza');
        $this->da('studente1')->post($this->gestione("/contenuti/{$n->id}/stato"), ['stato' => 'pubblicato'])->assertForbidden();
        $this->put($this->gestione('/stato'), ['stato' => 'bozza'])->assertForbidden();
        // Elimina il proprio testo mai pubblicato, non quelli degli altri.
        $this->delete($this->gestione('/contenuti/'.$this->pagina()->id))->assertForbidden();

        $this->da('vicedirigente')->put($this->gestione('/persone/studenti'), ['studenti_pubblicano' => 1])->assertSessionHasNoErrors();
        $this->da('studente1')->put($this->gestione('/contenuti/'.$n->id), ['titolo' => 'Partenza', 'testo' => '<p>Si parte oggi</p>', 'azione' => 'pubblica'])->assertSessionHasNoErrors();
        $this->visitatore()->get('/minisiti/erasmus/notizie/partenza')->assertOk()->assertSee('Si parte oggi');
        $this->assertSame(User::firstWhere('username', 'studente1')->id, $n->fresh()->modificato_da);
    }

    public function test_studente_amministratore_pubblica_ma_non_sceglie_persone(): void
    {
        $this->erasmus->persone()->where('user_id', User::firstWhere('username', 'studente1')->id)->update(['ruolo' => 'amministratore']);
        $this->da('studente1')->get($this->gestione('/persone?q=ro'))->assertOk()->assertDontSee('Aggiungi una persona');
        $altro = User::firstWhere('username', 'studente2');
        $this->post($this->gestione('/persone'), ['persona' => $altro->id, 'ruolo' => 'redattore'])->assertForbidden();
        $docente = $this->erasmus->persone()->where('user_id', User::firstWhere('username', 'docente.inglese')->id)->first();
        $this->put($this->gestione('/persone/'.$docente->id), ['ruolo' => 'redattore'])->assertForbidden();
        $this->delete($this->gestione('/persone/'.$docente->id))->assertForbidden();
        $this->put($this->gestione('/menu'), ['menu' => [['nome' => 'Casa', 'apre' => 'home']]])->assertSessionHasNoErrors();
        $this->put($this->gestione('/stato'), ['stato' => 'bozza'])->assertSessionHasNoErrors();
        $this->visitatore()->get('/minisiti/erasmus')->assertNotFound();
        // La sospensione di chi gestisce il sito prevale.
        $this->da('vicedirigente')->put($this->gestione('/sospeso'), ['sospeso' => 1]);
        $this->da('studente1')->put($this->gestione('/stato'), ['stato' => 'pubblicato']);
        $this->visitatore()->get('/minisiti/erasmus')->assertNotFound();
    }

    public function test_due_persone_sulla_stessa_pagina_non_si_cancellano(): void
    {
        $p = $this->pagina();
        $letto = (string) $p->updated_at->timestamp;
        $this->travel(5)->minutes();
        $this->da('docente.inglese')->put($this->gestione('/contenuti/'.$p->id), ['titolo' => 'Primo', 'letto' => $letto])->assertSessionHasNoErrors();
        $this->da('vicedirigente')->put($this->gestione('/contenuti/'.$p->id), ['titolo' => 'Secondo', 'letto' => $letto])->assertSessionHasErrors('testo');
        $this->assertSame('Primo', $p->fresh()->titolo);
    }

    // --- Persone

    public function test_ricerca_e_assegnazione_delle_persone(): void
    {
        $docente = User::firstWhere('username', 'docente.inglese');
        $visibile = Alunno::whereNotNull('user_id')->get()->first(fn ($a) => $a->iscrizioneCorrente && $a->user->username !== 'studente1' && $docente->vedeAlunno($a));
        $nascosto = Alunno::whereNotNull('user_id')->get()->first(fn ($a) => $a->iscrizioneCorrente && ! $docente->vedeAlunno($a));
        $this->assertNotNull($visibile);
        $this->da('docente.inglese')->get($this->gestione('/persone?q='.urlencode($visibile->user->cognome.' '.$visibile->user->nome)))->assertSee('value="'.$visibile->user_id.'"', false);
        $this->post($this->gestione('/persone'), ['persona' => $visibile->user_id, 'ruolo' => 'redattore'])->assertSessionHasNoErrors();
        $this->assertTrue($visibile->user->fresh()->minisitiAffidati()->has($this->erasmus->id));
        if ($nascosto) {
            $this->get($this->gestione('/persone?q='.urlencode($nascosto->user->cognome.' '.$nascosto->user->nome)))->assertDontSee('value="'.$nascosto->user_id.'"', false);
            $this->post($this->gestione('/persone'), ['persona' => $nascosto->user_id, 'ruolo' => 'redattore'])->assertForbidden();
        }
        $genitore = User::firstWhere('username', 'genitore1');
        $this->post($this->gestione('/persone'), ['persona' => $genitore->id, 'ruolo' => 'redattore'])->assertForbidden();
        // Un redattore, anche docente, non cerca e non aggiunge.
        $this->erasmus->persone()->where('user_id', $docente->id)->update(['ruolo' => 'redattore']);
        $this->da('docente.inglese')->get($this->gestione('/persone?q=ro'))->assertForbidden();
        $this->post($this->gestione('/persone'), ['persona' => $visibile->user_id, 'ruolo' => 'amministratore'])->assertForbidden();
    }

    // --- Pagine pubbliche e file

    public function test_pagine_pubbliche_con_scuola_e_collegamenti_obbligatori(): void
    {
        $this->da('dirigente');
        app(Sito::class)->attiva(true);
        $this->privacy();
        $r = $this->visitatore()->get('/minisiti/erasmus')->assertOk()->assertSee('Benvenuti')->assertSee('Istituto di Istruzione Superiore')->assertSee('Privacy policy')->assertSee('Amministrazione trasparente')->assertDontSee('Diario di viaggio')->assertDontSee('noindex', false);
        $r->assertSee('<link rel="canonical" href="'.config('app.url').'/minisiti/erasmus">', false);
        $this->get('/minisiti/biblioteca')->assertNotFound();
        $this->get('/minisiti/erasmus/pagine/orari-e-prestito')->assertNotFound();
        $this->get('/minisiti/erasmus/notizie/diario-di-viaggio-esempio')->assertNotFound();
        $this->get('/minisiti')->assertOk()->assertSee('Erasmus (esempio)')->assertDontSee('Biblioteca (esempio)');
        $this->get('/sitemap.xml')->assertSee('/minisiti/erasmus');
        $this->get('/minisiti/erasmus/sitemap.xml')->assertOk()->assertSee('/minisiti/erasmus/pagine/il-progetto');
        $this->da('docente.italiano')->get('/minisiti/biblioteca')->assertOk()->assertSee('non è ancora in linea');
        $this->da('docente.inglese')->get('/minisiti/biblioteca')->assertNotFound();
    }

    public function test_con_il_sito_spento_i_minisiti_in_linea_funzionano(): void
    {
        $this->visitatore()->get('/minisiti/erasmus')->assertOk();
        $this->get('/minisiti')->assertNotFound();
        $this->get('/novita')->assertNotFound();
        $this->get('/minisiti/erasmus/privacy')->assertNotFound();
        $this->privacy();
        $this->get('/minisiti/erasmus')->assertSee('/minisiti/erasmus/privacy', false);
        $this->get('/minisiti/erasmus/privacy')->assertOk()->assertSee('Come trattiamo i dati');
    }

    public function test_file_pubblici_solo_se_usati_in_linea(): void
    {
        $foto = UploadedFile::fake()->image('viaggio.jpg', 800, 600);
        $url = $this->da('studente1')->postJson($this->gestione('/carica'), ['file' => $foto])->assertOk()->json('location');
        $f = File::latest('id')->first();
        $this->assertSame($this->erasmus->id, $f->minisito_id);
        $this->da('studente1')->get($url)->assertOk();
        $this->da('docente.italiano')->get($url)->assertNotFound();
        $this->visitatore()->get($url)->assertNotFound();
        // Non entra nell'archivio del sito della scuola.
        $this->da('vicedirigente')->get('/gestione-sito/raccolta')->assertDontSee('viaggio');
        $this->put("/gestione-sito/raccolta/{$f->id}", ['etichetta' => 'x'])->assertNotFound();
        $this->delete("/gestione-sito/file/{$f->id}")->assertNotFound();

        $img = '<p><img src="'.$url.'" alt="Il gruppo"></p>';
        $p = $this->pagina();
        $this->da('studente1')->put($this->gestione('/contenuti/'.$p->id), ['titolo' => $p->titolo, 'testo' => $img]);
        $this->visitatore()->get($url)->assertNotFound(); // solo proposta
        $this->da('docente.inglese')->delete($this->gestione('/file/'.$f->id))->assertSessionHasErrors();
        $this->post($this->gestione("/contenuti/{$p->id}/proposta"), ['esito' => 'approva']);
        $this->visitatore()->get($url)->assertOk();
        $this->get($f->miniatura)->assertOk();
        $this->erasmus->update(['stato' => 'bozza']);
        $this->get($url)->assertNotFound();
    }

    public function test_caricamenti_non_validi(): void
    {
        $svg = UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>');
        $this->da('studente1')->postJson($this->gestione('/carica'), ['file' => $svg])->assertUnprocessable();
        $this->postJson($this->gestione('/immagini'), ['immagini' => [$svg]])->assertUnprocessable();
        $this->postJson($this->gestione('/file'), ['file' => [UploadedFile::fake()->createWithContent('x.php', '<?php')]])->assertUnprocessable();
        $this->da('studente2')->postJson($this->gestione('/carica'), ['file' => UploadedFile::fake()->image('a.jpg')])->assertForbidden();
    }

    // --- Aspetto e menu

    public function test_aspetto_colori_leggibili_e_menu(): void
    {
        $dati = ['nome' => 'Erasmus', 'colori' => ['principale' => '#ffee00', 'testata' => '#ffd54f', 'piede' => '#000000'], 'motto' => 'Un motto', 'pulsanti' => [['nome' => 'Scrivici', 'apre' => 'url', 'url' => 'mailto:erasmus@example.org']],
            'testo_piede' => '<p>Ciao<script>alert(1)</script><img src="https://esempio.org/x.png"></p>', 'colonne' => [1 => ['titolo' => 'Utili', 'voci' => [4 => ['nome' => 'Progetto', 'apre' => 'c:'.$this->pagina()->id]]]]];
        $this->da('docente.inglese')->put($this->gestione('/aspetto'), $dati)->assertSessionHasNoErrors()->assertSessionHas('ok', fn ($x) => str_contains($x, 'troppo chiaro'));
        $m = $this->erasmus->fresh();
        $this->assertGreaterThanOrEqual(4.5, Contrasto::rapporto($m->colore('principale'), '#ffffff'));
        $this->assertStringContainsString('--mini-testata-testo:#000000', $m->stile());
        $this->visitatore()->get('/minisiti/erasmus')->assertSee('Un motto')->assertSee('mailto:erasmus@example.org', false)->assertSee('Utili')->assertDontSee('alert(1)', false)->assertDontSee('esempio.org/x.png', false);

        $cattivi = [['colori' => ['principale' => 'red;}body{x', 'testata' => '#000000', 'piede' => '#000000']], ['pulsanti' => [['nome' => 'X', 'apre' => 'url', 'url' => 'javascript:alert(1)']]], ['pulsanti' => [['nome' => 'X', 'apre' => 'url', 'url' => '//esempio.org']]], ['logo_id' => 99999]];
        foreach ($cattivi as $x) {
            $this->da('docente.inglese')->put($this->gestione('/aspetto'), $x + $dati)->assertSessionHasErrors();
        }

        $bozza = $this->pagina('Diario di viaggio (esempio)');
        $menu = [7 => ['nome' => 'Casa', 'apre' => 'home'], 2 => ['nome' => 'Dentro', 'apre' => 'c:'.$this->pagina()->id, 'sotto' => 1], 3 => ['nome' => 'Segreta', 'apre' => 'c:'.$bozza->id], 9 => ['nome' => '', 'apre' => 'home']];
        $this->put($this->gestione('/menu'), ['menu' => $menu])->assertSessionHasNoErrors();
        $voci = $this->erasmus->fresh()->voci();
        $this->assertSame(['Casa'], $voci->pluck('nome')->all());
        $this->assertSame('Dentro', $voci[0]['voci'][0]['nome']);
        $altra = $this->biblioteca->contenuti()->firstWhere('tipo', 'pagina');
        $this->put($this->gestione('/menu'), ['menu' => [['nome' => 'Altrui', 'apre' => 'c:'.$altra->id]]])->assertSessionHasErrors();
    }

    public function test_ogni_colore_ha_un_testo_leggibile(): void
    {
        foreach (['#000000', '#ffffff', '#767676', '#777777', '#ff0000', '#00ff00', '#808080', '#0066cc', '#ffd54f'] as $c) {
            $this->assertGreaterThanOrEqual(4.5, Contrasto::rapporto(Contrasto::testoSu($c), $c), $c);
            $this->assertGreaterThanOrEqual(4.5, Contrasto::rapporto(Contrasto::suBianco($c), '#ffffff'), $c);
        }
    }

    // --- Dominio apposito

    public function test_il_dominio_apre_il_minisito_senza_sessione(): void
    {
        $this->collega();
        $r = $this->sulDominio()->assertOk()->assertSee('Benvenuti')->assertHeader('X-Frame-Options', 'DENY');
        $this->assertSame([], $r->headers->getCookies());
        $r->assertSee('http://'.self::DOMINIO.'/pagine/il-progetto', false)->assertDontSee('gestione-minisiti', false)->assertDontSee('_token', false);
        $this->sulDominio('/pagine/il-progetto')->assertOk()->assertSee('Descrizione dimostrativa');
        $this->sulDominio('/notizie')->assertOk();
        $this->sulDominio('/sitemap.xml')->assertOk();
        // Il nome si confronta senza maiuscole e senza punto finale.
        $this->sulDominio('/', 'ERASMUS.scuola-esempio.it')->assertOk()->assertSee('Benvenuti');
        $this->sulDominio('/', self::DOMINIO.'.')->assertOk()->assertSee('Benvenuti');
    }

    public function test_dal_dominio_non_si_raggiunge_il_registro(): void
    {
        $this->collega();
        foreach (['/login', '/up', '/gestione-minisiti', '/gestione-sito', '/minisiti/biblioteca', '/minisiti/erasmus', '/sito', '/circolari', '/password', '/notizie/diario-di-viaggio-esempio', '/immagini-testo/'.str_repeat('a', 40)] as $p) {
            $r = $this->sulDominio($p)->assertNotFound()->assertDontSee('name="password"', false);
            $this->assertSame([], $r->headers->getCookies());
        }
        $this->visitatore()->post('http://'.self::DOMINIO.'/login', ['username' => 'dirigente', 'password' => 'Registro2026'])->assertStatus(405);
        $this->assertGuest();
        // Nemmeno chi ha già una sessione vede le bozze da questo dominio.
        $this->da('vicedirigente')->get('http://'.self::DOMINIO.'/notizie/diario-di-viaggio-esempio')->assertNotFound();
    }

    public function test_i_file_del_dominio_sono_solo_i_propri(): void
    {
        $this->collega();
        $crea = fn (array $d) => File::create($d + ['nome' => 'a.jpg', 'percorso' => 'sito/a.jpg', 'mime' => 'image/jpeg', 'dimensione' => 1]);
        Storage::put('sito/a.jpg', UploadedFile::fake()->image('a.jpg')->getContent());
        $mio = $crea(['minisito_id' => $this->erasmus->id]);
        $altrui = $crea(['minisito_id' => $this->biblioteca->id]);
        $scuola = $crea([]);
        $this->erasmus->update(['logo_id' => $mio->id]);
        $this->sulDominio($mio->indirizzo)->assertOk();
        $this->sulDominio($altrui->indirizzo)->assertNotFound();
        $this->sulDominio($scuola->indirizzo)->assertNotFound();
    }

    public function test_domini_di_minisiti_non_in_linea_e_host_sconosciuti(): void
    {
        $this->collega();
        $this->erasmus->update(['stato' => 'bozza']);
        $this->sulDominio()->assertNotFound()->assertDontSee('Erasmus')->assertDontSee('password');
        $this->erasmus->update(['stato' => 'pubblicato']);
        $this->sulDominio()->assertOk();
        $this->erasmus->delete();
        $this->sulDominio()->assertNotFound();
        $this->erasmus->restore();
        // Tolto il dominio, la mappa in cache si aggiorna subito.
        $this->erasmus->update(['dominio' => null]);
        $this->assertSame([], Minisiti::domini());

        config(['sito.host' => ['registro.esempio.it']]);
        $this->sulDominio('/login', 'sconosciuto.esempio.it')->assertNotFound();
        $this->sulDominio('/login', 'registro.esempio.it')->assertOk();
        $this->visitatore()->get('/login')->assertOk();
    }

    public function test_reindirizzamento_e_indirizzo_canonico(): void
    {
        $this->collega();
        $canonico = '<link rel="canonical" href="'.config('app.url').'/minisiti/erasmus">';
        $this->sulDominio()->assertSee($canonico, false);
        $this->visitatore()->get('/minisiti/erasmus')->assertOk()->assertSee($canonico, false);
        $this->collega(true);
        $dominio = $this->erasmus->fresh()->urlDominio();
        $this->visitatore()->get('/minisiti/erasmus/pagine/il-progetto')->assertStatus(301)->assertRedirect($dominio.'/pagine/il-progetto');
        $this->sulDominio('/pagine/il-progetto')->assertSee('<link rel="canonical" href="'.$dominio.'/pagine/il-progetto">', false);
        // Chi lo cura resta sul registro, per vedere le anteprime.
        $this->da('docente.inglese')->get('/minisiti/erasmus')->assertOk();
    }

    public function test_il_dominio_e_controllato_e_lo_sceglie_solo_chi_gestisce_il_sito(): void
    {
        $this->da('vicedirigente');
        foreach (['localhost', '127.0.0.1', '10.0.0.5', 'server.local', 'a.internal', 'erasmus', 'erasmus.it:8080', '[::1]', 'a b.it', '-x.it'] as $x) {
            $this->put($this->gestione('/indirizzo'), ['slug' => 'erasmus', 'dominio' => $x])->assertSessionHasErrors('dominio');
        }
        $this->put($this->gestione('/indirizzo'), ['slug' => 'biblioteca'])->assertSessionHasErrors('slug');
        $this->put($this->gestione('/indirizzo'), ['slug' => '../x'])->assertSessionHasErrors('slug');
        $this->put($this->gestione('/indirizzo'), ['slug' => 'erasmus', 'dominio' => 'https://Erasmus.Scuola-Esempio.it/'])->assertSessionHasNoErrors();
        $this->assertSame(self::DOMINIO, $this->erasmus->fresh()->dominio);
        $this->put($this->gestione('/indirizzo', $this->biblioteca), ['slug' => 'biblioteca', 'dominio' => self::DOMINIO])->assertSessionHasErrors('dominio');
        // Non verificato: non può diventare il principale.
        $this->put($this->gestione('/dominio-principale'), ['principale' => 1])->assertStatus(422);
    }

    public function test_verifica_dns_del_dominio(): void
    {
        config(['app.url' => 'https://registro.scuola-esempio.it']);
        $dns = new ArrayObject(['registro.scuola-esempio.it' => ['192.0.2.10'], self::DOMINIO => []]);
        $this->app->bind(Minisiti::class, function () use ($dns) {
            return new class($dns) extends Minisiti
            {
                public function __construct(private ArrayObject $dns) {}

                protected function risolvi(string $host): array
                {
                    return $this->dns[$host] ?? [];
                }
            };
        });
        $this->erasmus->update(['dominio' => self::DOMINIO]);
        $this->da('vicedirigente')->post($this->gestione('/verifica'))->assertSessionHasErrors();
        $dns[self::DOMINIO] = ['198.51.100.7'];
        $this->post($this->gestione('/verifica'))->assertSessionHasErrors();
        $dns[self::DOMINIO] = ['192.0.2.10'];
        $this->post($this->gestione('/verifica'))->assertSessionHasNoErrors();
        $this->assertNotNull($this->erasmus->fresh()->dominio_verificato_il);
        $this->put($this->gestione('/dominio-principale'), ['principale' => 1])->assertSessionHasNoErrors();
        // Se cambia il dominio, o il DNS non torna più, si riparte da capo.
        $dns[self::DOMINIO] = ['198.51.100.7'];
        $this->post($this->gestione('/verifica'))->assertSessionHasErrors();
        $this->assertFalse($this->erasmus->fresh()->dominio_principale);
    }
}
