<?php

namespace Tests\Feature;

use App\Models\Adozione;
use App\Models\ElencoLibri;
use App\Models\Impostazione;
use App\Models\Indirizzo;
use App\Models\Libro;
use App\Models\Materia;
use App\Models\Riunione;
use App\Services\Copertine;
use App\Services\LibriDiTesto;
use App\Services\ScaricaImmagine;
use App\Services\Sito;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class LibriTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        Http::preventStrayRequests();
        Impostazione::scrivi('libri_copertine', '0');
        app(LibriDiTesto::class)->prepara(2026);
    }

    private function elenco(): ElencoLibri
    {
        return ElencoLibri::where(['anno_inizio' => 2026, 'ordine' => 'secondo_grado', 'anno' => 1, 'sezione' => 'A'])->firstOrFail();
    }

    private function dati(array $altro = []): array
    {
        return $altro + ['titolo' => 'Prova di lettura', 'isbn' => '978-88-04-66823-7', 'prezzo' => '30.50', 'editore' => 'Editore', 'versione' => 'mista', 'materia_id' => Materia::firstWhere('nome', 'Matematica')->id, 'da_acquistare' => '1'];
    }

    private function riempi(ElencoLibri $e, float $prezzo, string $versione = 'carta'): Adozione
    {
        $l = Libro::create(['titolo' => "Libro da $prezzo", 'prezzo' => $prezzo, 'versione' => $versione]);

        return $e->adozioni()->create(['libro_id' => $l->id, 'disciplina' => 'Matematica', 'materia_id' => Materia::firstWhere('nome', 'Matematica')->id, 'prezzo' => $prezzo]);
    }

    public function test_isbn(): void
    {
        $this->assertSame('9788804668237', Libro::isbn('978-88-04-66823-7'));
        $this->assertSame('9788804668237', Libro::isbn('8804668237'));
        $this->assertNull(Libro::isbn('9788804668238'));
        $this->assertNull(Libro::isbn('ciao'));
    }

    public function test_il_docente_propone_solo_per_le_sue_materie(): void
    {
        $e = $this->elenco();
        $this->come('docente.matematica');
        $this->get('/libri')->assertOk()->assertSee('1ª A');
        $this->get("/libri/elenchi/{$e->id}")->assertOk()->assertSee('Aggiungi un libro');
        $this->post("/libri/elenchi/{$e->id}", $this->dati())->assertSessionHasNoErrors();
        $a = $e->adozioni()->firstOrFail();
        $this->assertSame([30.5, '9788804668237', 'Matematica'], [$a->prezzo, $a->libro->isbn, $a->disciplina]);
        $this->post("/libri/elenchi/{$e->id}", $this->dati())->assertSessionHasErrors('isbn');
        $this->post("/libri/elenchi/{$e->id}", $this->dati(['isbn' => '9788804668238']))->assertSessionHasErrors('isbn');
        $this->post("/libri/elenchi/{$e->id}", $this->dati(['isbn' => null, 'nuova' => '1']))->assertSessionHasErrors('relazione');
        $this->post("/libri/elenchi/{$e->id}", $this->dati(['isbn' => null, 'materia_id' => Materia::firstWhere('nome', 'Lingua e letteratura italiana')->id]))->assertForbidden();
        // Un altro docente non tocca la proposta, il coordinatore sì.
        $this->come('docente.scienze');
        $this->delete("/libri/adozioni/{$a->id}")->assertForbidden();
        $this->put("/libri/catalogo/{$a->libro_id}", ['titolo' => 'Altro'])->assertForbidden();
        $this->post('/libri/delibera')->assertForbidden();
        $this->come('docente.italiano');
        $this->put("/libri/adozioni/{$a->id}", ['materia_id' => $a->materia_id, 'consigliato' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue($a->fresh()->consigliato);
        $this->come('genitore1');
        $this->get("/libri/elenchi/{$e->id}")->assertForbidden();
        $this->get("/libri/elenchi/{$e->id}/pdf")->assertForbidden();
    }

    public function test_spesa_riduzione_e_tetto(): void
    {
        $s = app(LibriDiTesto::class);
        $e = $this->elenco();
        $base = $e->conti()[0]->base;
        $this->assertSame((float) config('libri.tetti')[$s->percorso($e->indirizzoStudio, 'secondo_grado')][1][0], (float) $base);
        $a = $this->riempi($e, 100, 'mista');
        $c = $e->fresh()->conti()[0];
        $this->assertSame([100.0, 10, round($base * .9, 2), round($base * .9 * 1.2, 2), 'entro'], [$c->spesa, $c->riduzione, $c->tetto, $c->massimo, $c->esito]);
        // Un solo libro di tipo a: niente riduzione. Consigliati e già posseduti non contano nella spesa.
        $this->riempi($e, 50)->update(['consigliato' => true]);
        $this->riempi($e, 70, 'carta')->update(['da_acquistare' => false]);
        $c = $e->fresh()->conti()[0];
        $this->assertSame([100.0, 0], [$c->spesa, $c->riduzione]);
        $a->libro->update(['prezzo' => $base + 1]);
        $this->assertSame('motivare', $e->fresh()->conti()[0]->esito);
        $a->libro->update(['prezzo' => round($base * 1.2, 2) + 1]);
        $this->assertSame('oltre', $e->fresh()->conti()[0]->esito);
        // Ogni indirizzo del registro ha il suo percorso nella tabella.
        foreach (Indirizzo::where('ordine', 'secondo_grado')->where('personalizzato', false)->get() as $i) {
            $this->assertNotNull($s->percorso($i, 'secondo_grado'), $i->nome);
        }
        $nomi = ['Liceo scientifico - opzione scienze applicate' => 'applicate', 'Liceo delle scienze umane - opzione economico-sociale' => 'economico_sociale', 'Liceo del made in Italy' => 'made_in_italy', 'Arti ausiliarie delle professioni sanitarie: ottico' => 'ottico', 'Industria e artigianato per il made in Italy' => 'industria'];
        foreach ($nomi as $nome => $k) {
            $this->assertSame($k, $s->percorso(Indirizzo::firstWhere('nome', $nome), 'secondo_grado'));
        }
    }

    public function test_tetti_modificati_dalla_dirigenza(): void
    {
        $this->come('segreteria');
        $this->get('/libri/tetti')->assertOk();
        $importi = array_map(fn ($t) => array_combine(range(1, count($t[1])), $t[1]), config('libri.tetti'));
        $importi['classico'][1] = '400.50';
        $dati = ['anno' => 2027, 'incremento' => 15, 'importi' => $importi];
        $this->put('/libri/tetti', $dati)->assertForbidden();
        $this->come('dirigente');
        $this->put('/libri/tetti', $dati)->assertSessionHasNoErrors();
        $this->assertSame(400.5, app(LibriDiTesto::class)->tetti(2027)['importi']['classico'][1]);
        $this->assertSame(346, app(LibriDiTesto::class)->tetti(2026)['importi']['classico'][1]);
        $this->assertSame(15.0, app(LibriDiTesto::class)->incremento());
    }

    public function test_verbale_del_consiglio_delibera_e_pubblicazione(): void
    {
        $e = $this->elenco();
        $a = $this->riempi($e, 120, 'mista');
        $a->update(['nuova' => true, 'relazione' => 'Testo più chiaro']);
        $r = Riunione::where('stato', 'convocata')->firstOrFail();
        $e->update(['consiglio_id' => $r->classe_id]);
        $this->come('docente.italiano');
        $this->post("/riunioni/{$r->id}/avvia")->assertSessionHasNoErrors();
        $this->post("/riunioni/{$r->id}/appello", ['presenze' => $r->partecipanti->mapWithKeys(fn ($p) => [$p->id => ['presenza' => 'presente']])->all()])->assertSessionHasNoErrors();
        // Senza un punto sui libri il verbale non cambia.
        $this->post("/riunioni/{$r->id}/verbale", ['azione' => 'componi']);
        $this->assertStringNotContainsString('Libro da 120', $r->fresh()->verbale);
        $r->punti()->create(['ordine' => 9, 'titolo' => 'Adozione dei libri di testo']);
        $this->get("/riunioni/{$r->id}")->assertOk()->assertSee("/libri/elenchi/{$e->id}", false);
        $this->post("/riunioni/{$r->id}/verbale", ['azione' => 'componi']);
        $testo = $r->fresh()->verbale;
        foreach (['<table', 'Libro da 120', '120,00', 'Testo più chiaro', 'ridotto del 10%'] as $t) {
            $this->assertStringContainsString($t, html_entity_decode($testo));
        }
        $this->post("/riunioni/{$r->id}/verbale", ['azione' => 'chiudi', 'verbale' => $testo, 'chiusa_alle' => '17:00'])->assertSessionHasNoErrors();
        $this->assertSame(['parere', $r->id], [$e->fresh()->stato, $e->fresh()->riunione_id]);
        $this->delete("/libri/adozioni/{$a->id}")->assertForbidden();

        // Finché manca la delibera famiglie e sito non vedono nulla.
        app(Sito::class)->attiva(true);
        auth()->logout();
        $this->get('/didattica/libri-di-testo')->assertOk()->assertDontSee('Libro da 120');
        $this->get("/didattica/libri-di-testo/{$e->id}/pdf")->assertNotFound();
        $this->come('dirigente');
        $this->post('/libri/delibera', ['elenchi' => [$e->id], 'deliberato_il' => '2026-12-10', 'delibera' => '12'])->assertSessionHasNoErrors();
        $this->come('genitore1');
        $this->get('/libri/della-classe')->assertOk()->assertSee('Libro da 120')->assertDontSee('Testo più chiaro');
        auth()->logout();
        $this->get('/didattica/libri-di-testo')->assertOk()->assertSee('Libro da 120')->assertDontSee('Testo più chiaro');
        $this->get("/didattica/libri-di-testo/{$e->id}/pdf")->assertOk();
        app(Sito::class)->imposta('libri', false);
        $this->get('/didattica/libri-di-testo')->assertNotFound();
        $this->get('/sito')->assertOk()->assertDontSee('didattica/libri-di-testo');
    }

    public function test_sforamento_motivato_e_approvato(): void
    {
        $e = $this->elenco();
        $base = $e->conti()[0]->base;
        $this->riempi($e, $base + 10);
        $this->come('dirigente');
        $dati = ['elenchi' => [$e->id], 'deliberato_il' => '2026-12-10'];
        $this->post('/libri/delibera', $dati)->assertSessionHasErrors('elenchi');
        $this->put("/libri/elenchi/{$e->id}", ['motivazione' => 'Testo di indirizzo indispensabile'])->assertSessionHasNoErrors();
        $this->post('/libri/delibera', $dati)->assertSessionHasNoErrors();
        $this->assertFalse($e->fresh()->pubblico());
        $this->get('/libri')->assertOk()->assertSee('Manca il consiglio di istituto');
        $this->post('/libri/approva', ['elenchi' => [$e->id], 'approvato_il' => '2026-12-11'])->assertSessionHasNoErrors();
        $this->assertTrue($e->fresh()->pubblico());
        $this->post("/libri/elenchi/{$e->id}/riapri")->assertSessionHasNoErrors();
        $this->assertSame('proposta', $e->fresh()->stato);
        $this->riempi($e, $base);
        $this->post('/libri/delibera', $dati)->assertSessionHasErrors('elenchi');
    }

    public function test_conferma_dell_anno_prima(): void
    {
        $e = $this->elenco();
        $a = $this->riempi($e, 20);
        $a->libro->update(['prezzo' => 22]);
        app(LibriDiTesto::class)->prepara(2027);
        $n = ElencoLibri::where(['anno_inizio' => 2027, 'ordine' => $e->ordine, 'anno' => 1, 'sezione' => 'A'])->firstOrFail();
        $this->assertSame([22.0, false], [$n->adozioni[0]->prezzo, $n->adozioni[0]->nuova]);
        $this->assertSame(0, app(LibriDiTesto::class)->prepara(2027));
    }

    public function test_importazione_dai_dati_del_ministero(): void
    {
        $csv = "CODICESCUOLA,ANNOCORSO,SEZIONEANNO,TIPOGRADOSCUOLA,COMBINAZIONE,DISCIPLINA,CODICEISBN,AUTORI,TITOLO,SOTTOTITOLO,VOLUME,EDITORE,PREZZO,NUOVAADOZ,DAACQUIST,CONSIGLIATO\n"
            .'AAPS01000A,1,A,NO,LICEO SCIENTIFICO,MATEMATICA,9788804668237,"ROSSI MARIO  ",NUMERI E FORME,ND,1,EDITORE UNO,"30,10",Si,Si,No'."\n"
            .'AAPS01000A,1,A,NO,LICEO SCIENTIFICO,LATINO GRAMMATICA,9788808220653,BIANCHI ANNA,LATINO SUBITO,ND,U,EDITORE DUE,"12,00",No,No,Mo'."\n"
            .'AAPS01000A,1,Z,NO,LICEO SCIENTIFICO,MATEMATICA,9788804668237,ROSSI,NUMERI E FORME,ND,1,EDITORE UNO,"30,10",No,Si,No'."\n"
            .'BBPS01000B,1,A,NO,LICEO SCIENTIFICO,FISICA,9788858407769,VERDI,FISICA,ND,1,EDITORE TRE,"9,00",No,Si,No'."\n";
        Http::fake(['dati.istruzione.it/opendata/opendata/*' => Http::response('<a href="/opendata/ALTVENETO000020250909.csv"></a><a href="/opendata/ALTVENETO000020260909.csv"></a>'), 'dati.istruzione.it/opendata/ALTVENETO000020260909.csv' => Http::response($csv)]);
        $this->come('docente.matematica');
        $this->get('/libri/importa')->assertForbidden();
        $this->come('segreteria');
        $this->get('/libri/importa')->assertOk();
        $this->post('/libri/importa', ['regione' => 'DS0720ALTVENETO', 'codici' => 'aaps01000a', 'anno' => 2026])->assertSessionHasNoErrors()->assertSessionHas('ok', fn ($t) => str_contains($t, 'ricerca: 3') && str_contains($t, '1ª Z'));
        $e = $this->elenco()->load('adozioni.libro');
        $this->assertSame(['deliberata', 'ministero', 2], [$e->stato, $e->origine, $e->adozioni->count()]);
        $m = $e->adozioni->firstWhere('disciplina', 'Matematica');
        $this->assertSame([30.1, true, true, false, 'Rossi Mario'], [$m->prezzo, $m->nuova, $m->da_acquistare, $m->consigliato, $m->libro->autori]);
        $this->assertTrue($e->adozioni->firstWhere('disciplina', 'Latino grammatica')->consigliato);
        // La ricerca trova i libri delle altre scuole; quelli della scuola vengono dal catalogo.
        $this->come('docente.matematica');
        $this->getJson('/libri/cerca?q=fisica')->assertOk()->assertJsonPath('0.isbn', '9788858407769')->assertJsonPath('0.da', 'repertorio');
        $this->getJson('/libri/cerca?q=numeri+forme')->assertJsonCount(1)->assertJsonPath('0.da', 'catalogo');
        $this->come('segreteria');
        $this->post('/libri/importa', ['file' => UploadedFile::fake()->createWithContent('altro.csv', "a,b\n1,2\n"), 'anno' => 2026])->assertSessionHasErrors('regione');
        $this->assertSame(3, DB::table('libri_repertorio')->count());
    }

    public function test_copertine_scaricate_controllate_e_riservate(): void
    {
        $i = imagecreatetruecolor(120, 180);
        ob_start();
        imagejpeg($i);
        $jpg = ob_get_clean();
        $this->mock(ScaricaImmagine::class)->shouldReceive('scarica')->andReturnUsing(fn ($url) => match (true) {
            str_contains($url, '9788804668237') => $jpg.'<?php echo 1;', str_contains($url, '9788808220653') => '<?php echo 1;', default => throw new RuntimeException('manca')
        });
        Impostazione::scrivi('libri_copertine', '1');
        $si = Libro::create(['titolo' => 'Con copertina', 'isbn' => '9788804668237', 'prezzo' => 1]);
        $falsa = Libro::create(['titolo' => 'Falsa', 'isbn' => '9788808220653']);
        $this->come('segreteria');
        $this->post('/libri/copertine')->assertSessionHas('ok', fn ($t) => str_contains($t, 'cercate: 2, trovate: 1'));
        $this->assertStringNotContainsString('<?php', Storage::get($si->fresh()->copertina));
        $this->assertNull($falsa->fresh()->copertina);
        $this->get("/copertine/{$si->id}")->assertOk();
        $this->get('/libri/catalogo')->assertOk()->assertSee("/copertine/{$si->id}", false);
        // Dal sito si vede solo quella di un libro in un elenco pubblicato.
        app(Sito::class)->attiva(true);
        auth()->logout();
        $this->get("/copertine/{$si->id}")->assertNotFound();
        $e = $this->elenco();
        $e->adozioni()->create(['libro_id' => $si->id, 'disciplina' => 'Matematica', 'prezzo' => 1]);
        $e->update(['stato' => 'deliberata']);
        $this->get("/copertine/{$si->id}")->assertOk();
        // Sostituzione a mano e file non valido.
        $this->come('segreteria');
        $campi = ['titolo' => 'Con copertina', 'isbn' => '9788804668237'];
        $this->put("/libri/catalogo/{$si->id}", $campi + ['immagine' => UploadedFile::fake()->createWithContent('x.jpg', '<?php')])->assertSessionHasErrors('immagine');
        $vecchia = $si->fresh()->copertina;
        $this->put("/libri/catalogo/{$si->id}", $campi + ['immagine' => UploadedFile::fake()->image('x.png', 60, 90)])->assertSessionHasNoErrors();
        $this->assertSame('scuola', $si->fresh()->copertina_fonte);
        Storage::assertMissing($vecchia);
        $this->delete("/libri/catalogo/{$si->id}")->assertSessionHasErrors();
        $this->delete("/libri/catalogo/{$falsa->id}")->assertSessionHasNoErrors();
    }

    public function test_stampe(): void
    {
        $e = $this->elenco();
        $this->riempi($e, 25);
        $this->come('segreteria');
        foreach (['esporta', 'riepilogo'] as $x) {
            foreach (['csv', 'xlsx', 'pdf'] as $f) {
                $this->get("/libri/$x/$f?anno=2026")->assertOk();
            }
        }
        $this->get("/libri/elenchi/{$e->id}/pdf")->assertOk();
    }

    public function test_dati_dal_catalogo_nazionale_se_il_libro_manca(): void
    {
        $sbn = ['briefRecords' => [
            ['isbn' => '978-88-04-66823-7', 'livello' => 'Monografia', 'autorePrincipale' => 'Orwell, George <1903-1950>', 'titolo' => '1984 : <b>romanzo</b> / di George Orwell ; traduzione di Stefano Manferlotti', 'pubblicazione' => '[Milano] : Mondadori : Oscar, 2019'],
            ['isbn' => '978-88-04-66823-7', 'livello' => 'Monografia', 'titolo' => '1984', 'pubblicazione' => 'Milano : Mondadori, 2016'],
            ['isbn' => '978-88-494-3144-5', 'livello' => 'Monografia', 'titolo' => 'Vol. 3 : Tutti i colori : base / Leonardo Sasso', 'pubblicazione' => 'Novara : Petrini, 2026'],
            ['isbn' => '978-88-494-1917-7', 'titolo' => '1 / Leonardo Sasso'], ['livello' => 'Monografia', 'titolo' => 'Senza codice'], ['isbn' => 5, 'titolo' => []],
        ]];
        Http::fake(['opac.sbn.it/*' => fn ($r) => Http::response(str_contains($r->url(), '9788849419177') ? ['briefRecords' => [$sbn['briefRecords'][3]]] : (str_contains($r->url(), 'nulla') || str_contains($r->url(), '9788808220653') ? ['briefRecords' => []] : $sbn)),
            'openlibrary.org/api/*9788849419177*' => Http::response([]),
            'openlibrary.org/api/*' => Http::response(['ISBN:9788808220653' => ['title' => 'Un <b>titolo</b>', 'authors' => [['name' => 'Autore']], 'publishers' => [['name' => 'Editore']]]]),
            'openlibrary.org/search.json*' => Http::response(['docs' => [['title' => 'Altro', 'isbn' => ['9780000000002', '9788858407769'], 'publisher' => ['A', 'B'], 'author_name' => ['Verdi']]]])]);
        $this->come('docente.matematica');
        // Ricerca in rete spenta.
        $this->getJson('/libri/cerca?q=orwell')->assertOk()->assertJsonCount(0);
        Http::assertNothingSent();
        Impostazione::scrivi('libri_copertine', '1');
        $atteso = ['isbn' => '9788804668237', 'titolo' => '1984', 'sottotitolo' => 'romanzo', 'autori' => 'George Orwell', 'editore' => 'Mondadori, Oscar', 'uscita' => '2019', 'da' => 'sbn'];
        $this->getJson('/libri/cerca?q=orwell')->assertJsonCount(2)->assertJson([$atteso, ['titolo' => 'Tutti i colori', 'sottotitolo' => 'base', 'volume' => '3']]);
        $this->getJson('/libri/cerca?q=8804668237')->assertJsonPath('0.titolo', '1984');
        Http::assertSentCount(2);
        $this->getJson('/libri/cerca?q=orwell');
        $this->getJson('/libri/cerca?q=97888046682');
        Http::assertSentCount(2);
        $this->getJson('/libri/cerca?q=9788849419177')->assertJsonPath('0.titolo', '')->assertJsonPath('0.volume', '1')->assertJsonPath('0.autori', 'Leonardo Sasso');
        // Se manca anche lì si prova Open Library.
        $this->getJson('/libri/cerca?q=9788808220653')->assertJsonPath('0.titolo', 'Un titolo')->assertJsonPath('0.da', 'openlibrary');
        $this->getJson('/libri/cerca?q=nulla')->assertJsonPath('0.isbn', '9788858407769')->assertJsonPath('0.editore', null);
        // Un libro della scuola basta; si cerca fuori solo su richiesta.
        Libro::create(['titolo' => 'Orwell a scuola', 'isbn' => '9788857790978']);
        $this->getJson('/libri/cerca?q=orwell')->assertJsonCount(1)->assertJsonPath('0.da', 'catalogo');
        $this->getJson('/libri/cerca?q=orwell&ovunque=1')->assertJsonCount(2)->assertJsonPath('0.da', 'sbn');
    }

    public function test_copertina_mancante_o_presa_dal_secondo_servizio(): void
    {
        $disegna = function (int $l, int $a) {
            ob_start();
            imagejpeg(imagecreatetruecolor($l, $a));

            return ob_get_clean();
        };
        $chieste = [];
        $this->mock(ScaricaImmagine::class)->shouldReceive('scarica')->andReturnUsing(function ($url) use ($disegna, &$chieste) {
            $chieste[] = $url;

            return $disegna(...(str_contains($url, 'biblioteche') || str_contains($url, '9788858407769') ? [1, 1] : [100, 150]));
        });
        $a = Libro::create(['titolo' => 'A', 'isbn' => '9788804668237']);
        $b = Libro::create(['titolo' => 'B', 'isbn' => '9788858407769']);
        $this->assertSame(['cercate' => 2, 'trovate' => 1], app(Copertine::class)->cercaMancanti());
        $this->assertSame(['openlibrary', null], [$a->fresh()->copertina_fonte, $b->fresh()->copertina]);
        $this->assertCount(4, $chieste);
        $this->assertSame(0, app(Copertine::class)->mancanti()->count());
    }
}
