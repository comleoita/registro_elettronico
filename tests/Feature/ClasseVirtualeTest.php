<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\Attivita;
use App\Models\Avviso;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Corsi\Commento;
use App\Models\Corsi\Consegna;
use App\Models\Corsi\Corso;
use App\Models\Corsi\Domanda;
use App\Models\Corsi\Elemento;
use App\Models\Corsi\Griglia;
use App\Models\Docente;
use App\Models\EventoAgenda;
use App\Models\Materiale;
use App\Models\Periodo;
use App\Models\Scrutinio;
use App\Models\User;
use App\Models\Voto;
use App\Services\ClasseVirtuale;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class ClasseVirtualeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
    }

    private function corso(): Corso
    {
        return Corso::findOrFail(1); // italiano in 1ª A, dai dati dimostrativi
    }

    private function compito(array $altro = []): Elemento
    {
        $e = $this->corso()->elementi()->create($altro + ['tipo' => 'compito', 'titolo' => 'Analisi del testo', 'autore_id' => User::firstWhere('username', 'docente.italiano')->id, 'pubblicato_il' => now()->subDay(), 'annunciato_il' => now(), 'scadenza' => now()->addDay()]);

        return $e->fresh();
    }

    private function dati(array $altro = []): array
    {
        return $altro + ['tipo' => 'compito', 'titolo' => 'Tema', 'testo' => '<p>Traccia</p>', 'scadenza' => '2026-12-15T18:00', 'agenda' => 'compito', 'pubblica' => 'ora', 'destinatari' => 'tutti', 'da_consegnare' => 1, 'ritardi' => 1];
    }

    public function test_i_corsi_nascono_dalle_cattedre(): void
    {
        $servizio = app(ClasseVirtuale::class);
        $u = $this->come('docente.matematica');
        $corsi = $servizio->delDocente($u);
        $attesi = $u->cattedreAttive()->map(fn ($c) => Corso::chiaveDi($c))->unique()->sort()->values()->all();
        $this->assertSame($attesi, $corsi->pluck('chiave')->sort()->values()->all());
        $prima = Corso::count();
        $this->get('/corsi')->assertOk()->assertSee('3ª A');
        $this->assertSame($prima, Corso::count(), 'Aprire la pagina non crea doppioni');

        // Lo studente trova tutte le materie della sua classe, senza il sostegno.
        $a = Alunno::find(1);
        $suoi = $servizio->dellAlunno($a);
        $materie = Cattedra::where('classe_id', $a->classe->id)->valideIl()->get()->filter(fn ($c) => $c->riguarda($a, $a->classe) && ! $c->sostegno())->pluck('materia_id')->unique();
        $this->assertEqualsCanonicalizing($materie->all(), $suoi->pluck('materia_id')->unique()->all());
        $this->come('studente1');
        $this->get('/corsi')->assertOk()->assertSee($suoi->first()->nome);
    }

    public function test_gruppi_religione_supplente_e_sostegno(): void
    {
        $servizio = app(ClasseVirtuale::class);
        $classe = Classe::find(4);
        $corsi = $servizio->dellaClasse(4);
        $diGruppo = $corsi->first(fn ($c) => $c->gruppo_id !== null);
        $this->assertNotNull($diGruppo);
        $dentro = $classe->alunniIl()->first(fn ($a) => $classe->gruppoDi($a)?->id === $diGruppo->gruppo_id && $diGruppo->riguarda($a, $classe));
        $fuori = $classe->alunniIl()->first(fn ($a) => $classe->gruppoDi($a)?->id !== $diGruppo->gruppo_id);
        $this->actingAs($dentro->user)->get("/corsi/$diGruppo->id")->assertOk();
        $this->actingAs($fuori->user)->get("/corsi/$diGruppo->id")->assertForbidden();

        // Chi segue l'attività alternativa non entra nel corso di religione, e viceversa.
        $irc = $corsi->first(fn ($c) => $c->materia->tipo === 'irc');
        $alternativa = $corsi->first(fn ($c) => $c->materia->tipo === 'alternativa');
        $scelta = Alunno::find(38);
        $altro = Alunno::find(39);
        $this->actingAs($scelta->user);
        $this->get("/corsi/$irc->id")->assertForbidden();
        $this->get("/corsi/$alternativa->id")->assertOk();
        $this->assertFalse($irc->fresh()->alunni()->contains('id', 38));
        $this->actingAs($altro->user)->get("/corsi/$irc->id")->assertOk();

        // La supplente entra solo nelle date della sostituzione.
        $inglese = $servizio->dellaClasse(2)->first(fn ($c) => $c->docenti()->contains(fn ($d) => $d->supplente));
        $this->come('docente.supplente');
        $this->get("/corsi/$inglese->id")->assertOk()->assertSee('Aggiungi');
        DB::table('sostituzioni')->update(['al' => '2026-12-09']);
        $this->get("/corsi/$inglese->id")->assertForbidden();

        // Il sostegno lavora in tutti i corsi della classe, ma le famiglie non lo vedono.
        $u = $this->come('docente.sostegno');
        $comune = $corsi->first(fn ($c) => $c->gruppo_id === null && $c->materia->tipo === 'ordinaria');
        $this->get("/corsi/$comune->id/persone")->assertOk()->assertSee($u->nominativo)->assertSee('sostegno');
        $this->assertNull($comune->cattedraVoti($u));
        $this->actingAs($altro->user)->get("/corsi/$comune->id/persone")->assertOk()->assertDontSee($u->nominativo);
    }

    public function test_chi_non_c_entra_resta_fuori(): void
    {
        $id = $this->corso()->id;
        foreach (['docente.scienze' => 403, 'studente13' => 403, 'genitore13' => 403, 'segreteria' => 403, 'dirigente' => 200, 'vicedirigente' => 200, 'studente1' => 200, 'genitore1' => 200] as $chi => $stato) {
            $this->come($chi);
            if ($chi === 'docente.scienze' && $this->corso()->insegna(auth()->user())) {
                continue;
            }
            foreach (['', '/lezioni', '/compiti', '/persone', '/valutazioni'] as $p) {
                $this->assertSame($stato, $this->get("/corsi/$id$p")->status(), "$chi $p");
            }
        }
        // Dirigente e vicedirigenti fanno tutto, con il loro nome.
        $bozza = $this->compito(['pubblicato_il' => null, 'titolo' => 'Ancora in bozza']);
        foreach (['dirigente', 'vicedirigente'] as $chi) {
            $u = $this->come($chi);
            $this->assertTrue($this->corso()->gestisce($u));
            $this->get("/corsi/$id/compiti")->assertOk()->assertSee('Ancora in bozza');
            $this->get("/corsi/elementi/$bozza->id")->assertOk();
            $this->post("/corsi/$id/annunci", ['testo' => "Annuncio di $chi", 'commenti' => 1])->assertSessionHasNoErrors();
            $this->post("/corsi/$id/elementi", ['titolo' => "Verifica di $chi"] + $this->dati())->assertSessionHasNoErrors();
            $this->assertSame($u->id, Elemento::firstWhere('titolo', "Verifica di $chi")->autore_id);
            $this->get('/corsi')->assertOk()->assertSee('Da correggere');
            foreach (['/corsi/da-correggere', '/corsi/domande', '/corsi/griglie', "/corsi/$id/riusa", "/corsi/$id/aggiungi/quiz"] as $p) {
                $this->assertSame(200, $this->get($p)->status(), "$chi $p");
            }
            $this->come('studente1');
            $this->get("/corsi/$id")->assertSee("Annuncio di $chi")->assertSee($u->nominativo);
            $this->get("/corsi/$id/persone")->assertSee($u->nominativo);
        }
        $c = Consegna::first();
        $this->come('dirigente');
        $this->put("/corsi/elementi/$c->elemento_id/consegne/$c->alunno_id", ['azione' => 'salva', 'voto' => '7'])->assertSessionHasNoErrors();
        $this->assertNotNull($c->refresh()->voto);
        // I lavori assegnati dai docenti restano nell'elenco dei docenti; quelli suoi arrivano a lui.
        $servizio = app(ClasseVirtuale::class);
        $suo = Elemento::firstWhere('titolo', 'Verifica di dirigente');
        $suo->update(['pubblicato_il' => now()->subHour()]);
        $suo->consegne()->create(['alunno_id' => 1, 'stato' => 'consegnata', 'consegnata_il' => now()]);
        $this->assertSame([$suo->id], $servizio->daCorreggere(auth()->user()->fresh())->pluck('id')->all());
        $this->come('studente1');
        $this->get("/corsi/elementi/$bozza->id")->assertForbidden();
        $this->get("/corsi/$id/aggiungi/compito")->assertForbidden();
        $this->post("/corsi/$id/elementi", $this->dati())->assertForbidden();
    }

    public function test_bacheca_e_commenti(): void
    {
        $id = $this->corso()->id;
        $this->come('docente.italiano');
        $this->post("/corsi/$id/annunci", ['testo' => '<p>Portate il libro</p><script>x</script>', 'commenti' => 1, 'allegati' => [UploadedFile::fake()->create('scheda.pdf', 20, 'application/pdf')]])->assertSessionHasNoErrors();
        $a = $this->corso()->annunci()->latest('id')->first();
        $this->assertStringNotContainsString('script', $a->testo);
        $file = $a->allegati->first();
        $this->assertSame(1, Avviso::where('user_id', Alunno::find(2)->user_id)->where('evento', 'corso')->count());
        $this->post("/corsi/$id/annunci", ['testo' => '<p> </p>'])->assertSessionHasErrors();
        $this->post("/corsi/$id/annunci", ['testo' => 'x', 'allegati' => [UploadedFile::fake()->create('virus.exe', 5)]])->assertSessionHasErrors('allegati.0');

        $this->come('studente2');
        $this->post("/corsi/annunci/$a->id/commenti", ['testo' => 'Quale libro? <b>ciao</b>'])->assertRedirect();
        $m = $a->messaggi()->first();
        $this->get("/corsi/$id")->assertSee('Quale libro? &lt;b&gt;', false);
        $this->get("/allegati/$file->id")->assertOk();
        $this->get("/corsi/allegati/$file->id/apri")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->put("/corsi/commenti/$m->id")->assertForbidden();

        // I genitori leggono gli annunci, mai i commenti dei compagni.
        $this->come('genitore1');
        $this->get("/corsi/$id")->assertOk()->assertSee('Portate il libro')->assertDontSee('Quale libro')->assertDontSee('Grazie professoressa');
        $this->post("/corsi/annunci/$a->id/commenti", ['testo' => 'x'])->assertForbidden();

        $this->come('studente1');
        $this->delete("/corsi/commenti/$m->id")->assertForbidden();
        $this->come('docente.italiano');
        $this->put("/corsi/commenti/$m->id")->assertSessionHas('ok');
        $this->come('studente1');
        $this->get("/corsi/$id")->assertDontSee('Quale libro');
        $this->come('studente2');
        $this->delete("/corsi/commenti/$m->id")->assertForbidden();

        $this->come('docente.italiano');
        $this->put("/corsi/annunci/$a->id", ['testo' => 'Portate il quaderno'])->assertSessionHasNoErrors();
        $this->come('studente2');
        $this->post("/corsi/annunci/$a->id/commenti", ['testo' => 'x'])->assertForbidden();
        $this->come('studente13');
        $this->get("/allegati/$file->id")->assertForbidden();
        $this->get("/corsi/allegati/$file->id/apri")->assertForbidden();
        $this->come('docente.italiano');
        $this->delete("/corsi/annunci/$a->id");
        Storage::assertMissing($file->percorso);
        $this->assertDatabaseMissing('corso_commenti', ['id' => $m->id]);
    }

    public function test_risposte_annidate_e_persone_nominate(): void
    {
        $corso = $this->corso();
        $a = $corso->annunci()->create(['testo' => '<p>Gita</p>', 'commenti' => true, 'autore_id' => User::firstWhere('username', 'docente.italiano')->id]);
        $scrivi = function (string $t, ?Commento $padre = null) use ($a) {
            $this->post("/corsi/annunci/$a->id/commenti", ['testo' => $t, 'risposta_a' => $padre?->id])->assertSessionHasNoErrors();

            return Commento::latest('id')->first();
        };
        $due = Alunno::find(2);
        $tre = Alunno::find(3);
        $avvisi = fn (?int $u) => Avviso::where('user_id', $u)->where('evento', 'corso')->count();

        $this->come('studente1');
        $this->get("/corsi/$corso->id")->assertOk()->assertSee('<option value="'.e($due->nominativo).'">', false);
        $prima = $avvisi($due->user_id);
        $uno = $scrivi("Ciao @{$due->nominativo}, vieni? <i>x</i> @Nessuno");
        $this->assertSame([$due->nominativo], $uno->menzioni);
        $this->assertSame($prima + 1, $avvisi($due->user_id));
        $this->get("/corsi/$corso->id")->assertSee('<span class="menzione">@'.e($due->nominativo).'</span>', false)->assertSee('&lt;i&gt;x&lt;/i&gt;', false)->assertDontSee('<span class="menzione">@Nessuno', false);

        $this->come('studente2');
        $risposta = $scrivi('Sì', $uno);
        $this->come('studente3');
        $sotto = $scrivi('Anche io', $risposta);
        $this->assertSame(2, $avvisi($due->user_id) - $prima);
        $this->get("/corsi/$corso->id")->assertSeeInOrder(['Ciao', 'livello-1', 'Sì', 'livello-2', 'Anche io']);

        // Eliminato, il primo commento lascia il posto; sparisce con l'ultima risposta.
        $this->come('studente1');
        $this->delete("/corsi/commenti/$uno->id")->assertSessionHas('ok');
        $this->get("/corsi/$corso->id")->assertSee('Commento eliminato')->assertSee('Anche io')->assertDontSee('vieni?');
        $this->post("/corsi/annunci/$a->id/commenti", ['testo' => 'x', 'risposta_a' => $uno->id])->assertSessionHasErrors();
        $this->delete("/corsi/commenti/$uno->id")->assertNotFound();

        // Nascosto un commento, agli studenti spariscono anche le risposte sotto.
        $this->come('docente.italiano');
        $this->put("/corsi/commenti/$risposta->id")->assertSessionHas('ok');
        $this->get("/corsi/$corso->id")->assertSee('Anche io');
        $this->come('studente3');
        $this->get("/corsi/$corso->id")->assertDontSee('Anche io');
        $this->post("/corsi/annunci/$a->id/commenti", ['testo' => 'x', 'risposta_a' => $risposta->id])->assertSessionHasErrors();
        $altro = $corso->annunci()->create(['testo' => 'Altro', 'commenti' => true]);
        $this->post("/corsi/annunci/$altro->id/commenti", ['testo' => 'x', 'risposta_a' => $sotto->id])->assertSessionHasErrors();

        $this->come('docente.italiano');
        $this->delete("/corsi/commenti/$sotto->id");
        $this->delete("/corsi/commenti/$risposta->id");
        $this->assertSame(0, $a->messaggi()->count());
        // Lo studente non può nominare il sostegno né sé stesso.
        $this->assertNotContains($tre->nominativo, $corso->nominabili($tre->user)->pluck('nome'));
        $sostegno = $corso->docenti()->where('sostegno', true)->pluck('user.nominativo');
        $this->assertEmpty($corso->nominabili($tre->user)->pluck('nome')->intersect($sostegno));
    }

    public function test_domande_da_json(): void
    {
        $e = $this->corso()->elementi()->create(['tipo' => 'quiz', 'titolo' => 'Quiz', 'autore_id' => User::firstWhere('username', 'docente.italiano')->id]);
        $this->come('studente1');
        $this->get('/corsi/domande/esempio.json')->assertForbidden();
        $this->post("/corsi/elementi/$e->id/domande/importa", ['json' => '[]'])->assertForbidden();
        $this->come('docente.italiano');
        $this->get("/corsi/elementi/$e->id/domande")->assertOk()->assertSee('Scarica il file di esempio');
        $esempio = $this->get('/corsi/domande/esempio.json')->assertOk()->assertDownload('esempio-domande.json')->getContent();
        $this->assertSame(array_keys(Domanda::TIPI), array_column(json_decode($esempio, true)['domande'], 'tipo'));

        // Il file di esempio si importa così com'è, anche come lo restituisce uno strumento di intelligenza artificiale.
        $this->post("/corsi/elementi/$e->id/domande/importa", ['file' => UploadedFile::fake()->createWithContent('domande.json', $esempio), 'in_archivio' => 1])->assertSessionHasNoErrors();
        $d = $e->domande()->get()->keyBy('tipo');
        $this->assertCount(7, $d);
        $this->assertSame(['Roma', 'v', 9.81, 0.05, 4.0], [collect($d['scelta']->dati['opzioni'])->firstWhere('id', $d['scelta']->dati['giuste'][0])['testo'], $d['vf']->dati['giusta'], $d['numerica']->dati['valore'], $d['numerica']->dati['tolleranza'], $d['aperta']->punti]);
        $this->assertSame(7, Domanda::whereNull('elemento_id')->where('user_id', auth()->id())->where('materia_id', $this->corso()->materia_id)->count());
        $this->post('/corsi/domande/importa', ['json' => "Ecco le domande:\n```json\n$esempio\n```\nBuon lavoro"])->assertSessionHasNoErrors();
        $this->get('/corsi/domande')->assertOk()->assertSee('capitale');

        // Un errore ferma tutto e dice quale domanda correggere; il testo resta testo.
        $n = $e->domande()->count();
        $giusta = ['tipo' => 'vf', 'testo' => 'Se a < b <script>x</script>', 'risposta' => 'falso'];
        foreach ([[$giusta, ['tipo' => 'scelta', 'testo' => 'x', 'opzioni' => [['testo' => 'solo', 'giusta' => true]]]], [$giusta, ['tipo' => 'boh', 'testo' => 'x']], [$giusta, 'x'], [$giusta, ['tipo' => 'numerica', 'testo' => 'x', 'risposta' => ['a']]], [$giusta, ['tipo' => 'aperta', 'testo' => 'x', 'punti' => ['a']]]] as $righe) {
            $this->post("/corsi/elementi/$e->id/domande/importa", ['json' => json_encode(['domande' => $righe])])->assertSessionHasErrors('json');
            $this->assertStringContainsString('Domanda 2', session('errors')->first('json'));
        }
        foreach (['', '{', '[]', '{"domande": 3}', json_encode(array_fill(0, 201, $giusta))] as $errato) {
            $this->post("/corsi/elementi/$e->id/domande/importa", ['json' => $errato])->assertSessionHasErrors('json');
        }
        $this->assertSame($n, $e->domande()->count());
        $this->post("/corsi/elementi/$e->id/domande/importa", ['json' => json_encode([$giusta])])->assertSessionHasNoErrors();
        $ultima = $e->domande()->get()->last();
        $this->assertSame('f', $ultima->dati['giusta']);
        $this->assertStringContainsString('a &lt; b &lt;script&gt;', $ultima->testo);
        $this->come('docente.matematica');
        $this->post("/corsi/elementi/$e->id/domande/importa", ['json' => $esempio])->assertForbidden();
    }

    public function test_il_compito_segue_l_agenda(): void
    {
        $id = $this->corso()->id;
        $this->come('docente.italiano');
        $this->post("/corsi/$id/elementi", $this->dati(['nuovo_argomento' => 'Scrittura']))->assertSessionHasNoErrors();
        $e = Elemento::latest('id')->first();
        $evento = EventoAgenda::firstWhere('elemento_id', $e->id);
        $this->assertSame(['compito', '2026-12-15', 'Tema', $e->corso->materia_id], [$evento->tipo, $evento->data->format('Y-m-d'), $evento->titolo, $evento->materia_id]);
        $this->assertSame('Scrittura', $e->argomento->titolo);
        // L'avviso lo manda l'agenda: non ne parte un secondo.
        $this->assertSame(0, Avviso::where('evento', 'corso')->count());

        $this->put("/corsi/elementi/$e->id", $this->dati(['titolo' => 'Tema lungo', 'scadenza' => '2026-12-18']))->assertSessionHasNoErrors();
        $this->assertSame(['Tema lungo', '2026-12-18'], [$evento->fresh()->titolo, $evento->fresh()->data->format('Y-m-d')]);
        $this->assertSame('23:59', $e->fresh()->scadenza->format('H:i'));
        // Dall'agenda non si tocca, ma si arriva al compito.
        $this->put("/agenda/$evento->id", ['data' => '2026-12-20', 'titolo' => 'x'])->assertStatus(422);
        $this->delete("/agenda/$evento->id")->assertStatus(422);
        $this->get('/agenda')->assertOk()->assertSee(route('corsi.elementi.show', $e), false);
        $this->get('/registro/1?data=2026-12-18')->assertOk()->assertSee('Classe virtuale di');
        $this->come('studente1');
        $this->get('/famiglia/1/agenda')->assertSee(route('corsi.elementi.show', [$e, 'alunno' => 1]), false);

        // Per alcuni soltanto: sparisce dall'agenda, che leggono tutti.
        $this->come('docente.italiano');
        $this->put("/corsi/elementi/$e->id", $this->dati(['destinatari' => 'scelti', 'alunni' => [2]]))->assertSessionHasNoErrors();
        $this->assertModelMissing($evento);
        $this->come('studente1');
        $this->get("/corsi/elementi/$e->id")->assertForbidden();
        $this->come('studente2');
        $this->get("/corsi/elementi/$e->id")->assertOk();
        $this->come('docente.italiano');
        $this->put("/corsi/elementi/$e->id", $this->dati(['destinatari' => 'scelti']))->assertSessionHasErrors('alunni');
        $this->put("/corsi/elementi/$e->id", $this->dati(['destinatari' => 'scelti', 'alunni' => [13]]))->assertStatus(422);
        $this->put("/corsi/elementi/$e->id", $this->dati());
        $this->assertSame(1, EventoAgenda::where('elemento_id', $e->id)->count());
        $this->post("/corsi/elementi/$e->id/pubblica", ['quando' => 'bozza'])->assertSessionHasNoErrors();
        $this->assertSame(0, EventoAgenda::where('elemento_id', $e->id)->count());
        $this->post("/corsi/elementi/$e->id/pubblica", ['quando' => 'ora']);
        $this->delete("/corsi/elementi/$e->id")->assertRedirect();
        $this->assertSame(0, EventoAgenda::where('titolo', 'Tema')->count());
    }

    public function test_pubblicazione_programmata(): void
    {
        $id = $this->corso()->id;
        $this->come('docente.italiano');
        $this->post("/corsi/$id/elementi", $this->dati(['pubblica' => 'data']))->assertSessionHasErrors('pubblica_il');
        $this->post("/corsi/$id/elementi", $this->dati(['pubblica' => 'data', 'pubblica_il' => '2026-12-11T08:00']))->assertSessionHasNoErrors();
        $e = Elemento::latest('id')->first();
        $this->assertSame(0, EventoAgenda::where('elemento_id', $e->id)->count());
        $this->come('studente1');
        $this->get("/corsi/elementi/$e->id")->assertForbidden();
        $this->artisan('registro:corsi')->assertSuccessful();
        $this->assertNull($e->fresh()->annunciato_il);
        Carbon::setTestNow('2026-12-11 08:01:00');
        $this->artisan('registro:corsi')->assertSuccessful();
        $this->assertNotNull($e->fresh()->annunciato_il);
        $this->assertSame(1, EventoAgenda::where('elemento_id', $e->id)->count());
        $this->get("/corsi/elementi/$e->id")->assertOk();
    }

    public function test_materiali_del_registro_gruppi_e_argomenti(): void
    {
        $id = $this->corso()->id;
        $u = $this->come('docente.italiano');
        $this->post('/materiali', ['cattedra_id' => $this->corso()->cattedraVoti($u)->id, 'titolo' => 'Dispensa', 'allegati' => [UploadedFile::fake()->create('dispensa.pdf', 10, 'application/pdf')]])->assertSessionHasNoErrors();
        $m = Materiale::latest('id')->first();
        $this->post("/corsi/$id/gruppi", ['nome' => 'Recupero', 'alunni' => [1, 13]])->assertStatus(422);
        $this->post("/corsi/$id/gruppi", ['nome' => 'Recupero', 'alunni' => [1, 2]])->assertSessionHasNoErrors();
        $g = $this->corso()->gruppi()->first();
        $dati = ['tipo' => 'materiale', 'titolo' => 'Leggi la dispensa', 'pubblica' => 'ora', 'destinatari' => 'scelti', 'gruppi' => [$g->id], 'materiale_id' => $m->id];
        $this->post("/corsi/$id/elementi", $dati)->assertSessionHasNoErrors();
        $e = Elemento::latest('id')->first();
        $file = $m->allegati->first();
        $this->assertSame(1, Avviso::where('user_id', Alunno::find(1)->user_id)->where('evento', 'corso')->count());
        $this->assertSame(0, Avviso::where('user_id', Alunno::find(3)->user_id)->where('evento', 'corso')->count());
        $this->delete("/corsi/gruppi/$g->id")->assertSessionHasErrors();
        $this->come('studente1');
        $this->get("/corsi/elementi/$e->id")->assertOk()->assertSee('dispensa.pdf')->assertDontSee('Recupero');
        $this->get("/corsi/elementi/$e->id/materiale/$file->id")->assertOk();
        $this->get("/corsi/$id/persone")->assertDontSee('Recupero');
        $this->come('studente3');
        $this->get("/corsi/$id/lezioni")->assertOk()->assertDontSee('Leggi la dispensa');
        $this->get("/corsi/elementi/$e->id/materiale/$file->id")->assertForbidden();
        // Dal materiale collegato non si arriva ad altri file.
        $altro = Elemento::find(1);
        $this->get("/corsi/elementi/$altro->id/materiale/$file->id")->assertForbidden();
        $u = $this->come('docente.matematica');
        $this->post('/materiali', ['cattedra_id' => $u->cattedreAttive()->first()->id, 'titolo' => 'Di altri']);
        $this->come('docente.italiano');
        $this->post("/corsi/$id/elementi", ['materiale_id' => Materiale::latest('id')->first()->id] + $dati)->assertSessionHasErrors('materiale_id');

        $this->post("/corsi/$id/argomenti", ['titolo' => 'Poesia'])->assertRedirect();
        [$primo, $secondo] = $this->corso()->argomenti()->get()->all();
        $this->post("/corsi/argomenti/$secondo->id/sposta", ['verso' => 'su']);
        $this->assertSame(['Poesia', $primo->titolo], $this->corso()->argomenti()->pluck('titolo')->all());
        $this->post('/corsi/elementi/3/sposta', ['verso' => 'su']);
        $this->assertSame([1, 3, 2], Elemento::where('argomento_id', $primo->id)->orderBy('ordine')->pluck('id')->all());
        $this->delete("/corsi/argomenti/$primo->id");
        $this->assertNull(Elemento::find(1)->argomento_id);
        $this->get("/corsi/$id/lezioni")->assertOk()->assertSee('Senza argomento')->assertSee('<span class="corso-sposta">', false);
    }

    public function test_consegna_ritiro_e_ritardo(): void
    {
        $e = $this->compito();
        $this->come('studente1');
        $url = "/corsi/elementi/$e->id";
        $this->put("$url/consegna", ['azione' => 'consegna'])->assertSessionHasErrors('consegna');
        $this->put("$url/consegna", ['azione' => 'bozza', 'testo' => 'Prima stesura'])->assertSessionHasNoErrors();
        $c = Consegna::firstWhere(['elemento_id' => $e->id, 'alunno_id' => 1]);

        // Finché è una bozza la vedono solo lo studente e i suoi genitori.
        $this->come('docente.italiano');
        $this->get("$url/consegne/1")->assertOk()->assertSee('Non ha ancora consegnato')->assertDontSee('Prima stesura');
        $this->come('studente1');
        $this->put("$url/consegna", ['azione' => 'consegna', 'testo' => 'Finito', 'allegati' => [UploadedFile::fake()->image('foto.jpg')]])->assertSessionHasNoErrors();
        $this->assertSame('consegnata', $c->fresh()->stato);
        $f = $c->allegati()->first();
        $this->put("$url/consegna", ['azione' => 'consegna', 'testo' => 'Cambio'])->assertSessionHasErrors('consegna');
        $this->get("/allegati/$f->id")->assertOk();
        foreach (['studente2' => 403, 'genitore2' => 403, 'segreteria' => 403, 'genitore1' => 200, 'dirigente' => 200, 'docente.italiano' => 200, 'docente.supplente' => 403] as $chi => $stato) {
            $this->come($chi);
            $this->assertSame($stato, $this->get("/allegati/$f->id")->baseResponse->getStatusCode(), $chi);
            $this->assertSame($stato, $this->get("/corsi/allegati/$f->id/apri")->baseResponse->getStatusCode(), $chi);
        }
        $this->come('genitore1');
        $this->get($url)->assertOk()->assertSee('foto.jpg')->assertDontSee('Ritira la consegna');
        $this->put("$url/consegna", ['azione' => 'consegna', 'testo' => 'Dal genitore'])->assertForbidden();
        $this->post("$url/ritira")->assertForbidden();
        $this->come('studente2');
        $this->get("$url/consegne/1")->assertForbidden();

        $this->come('studente1');
        $this->post("$url/ritira")->assertSessionHasNoErrors();
        $this->assertSame(['bozza', null], [$c->fresh()->stato, $c->fresh()->consegnata_il]);
        $this->come('docente.italiano');
        $this->get("/allegati/$f->id")->assertForbidden();
        Carbon::setTestNow('2026-12-12 09:00:00');
        $this->come('studente1');
        $this->put("$url/consegna", ['azione' => 'consegna', 'testo' => 'Tardi', 'togli' => [$f->id]])->assertSessionHasNoErrors();
        Storage::assertMissing($f->percorso);
        $this->assertTrue($c->fresh()->in_ritardo);
        $this->get('/corsi/da-fare')->assertOk()->assertSee('Consegnato in ritardo');
        // Se il docente sposta la scadenza non è più in ritardo.
        $e->update(['scadenza' => '2026-12-13 10:00:00']);
        $this->assertSame('consegnata', Consegna::situazione($e, $c->fresh()));
        $e->update(['scadenza' => '2026-12-11 10:00:00', 'ritardi' => false]);
        $this->post("$url/ritira")->assertSessionHasErrors();
        $this->come('studente2');
        $this->put("$url/consegna", ['azione' => 'consegna', 'testo' => 'x'])->assertSessionHasErrors('consegna');
        $this->get('/corsi/da-fare')->assertSee('In ritardo')->assertSee('Analisi del testo');
        $this->come('studente13');
        $this->put("$url/consegna", ['azione' => 'consegna', 'testo' => 'x'])->assertForbidden();
    }

    public function test_correzione_restituzione_e_nuova_consegna(): void
    {
        $u = $this->come('docente.italiano');
        $griglia = Griglia::where('user_id', $u->id)->first();
        $this->post('/corsi/1/elementi', $this->dati(['griglia_id' => (string) $griglia->id]))->assertSessionHasNoErrors();
        $e = Elemento::latest('id')->first();
        $griglia->delete();
        $this->assertCount(2, $e->griglia['criteri']);
        $url = "/corsi/elementi/$e->id";
        foreach ([1, 2] as $n) {
            $this->come("studente$n");
            $this->put("$url/consegna", ['azione' => 'consegna', 'testo' => "Lavoro $n"]);
        }
        $this->come('docente.italiano');
        $this->get('/corsi/da-correggere')->assertSee('2 da correggere');
        $this->get('/')->assertOk()->assertSee('Da correggere');
        $this->put("$url/consegne/1", ['azione' => 'salva', 'voto' => '12'])->assertSessionHasErrors('voto');
        $this->put("$url/consegne/1", ['azione' => 'restituisci'])->assertSessionHasErrors('voto');
        $this->put("$url/consegne/1", ['azione' => 'salva', 'voto' => '7+', 'giudizio' => 'Buon lavoro', 'livelli' => [0 => 3, 1 => 2]])->assertSessionHasNoErrors();
        $this->get("$url/consegne/1")->assertSee('data-proposta="9-"', false); // 7 punti su 8
        $this->come('studente1');
        $this->get($url)->assertDontSee('Buon lavoro')->assertDontSee('7+');
        $this->post("$url/ritira")->assertSessionHasErrors();
        $this->get('/corsi/1/valutazioni')->assertOk()->assertDontSee('7+');

        $this->come('docente.italiano');
        $this->put("$url/consegne/1", ['azione' => 'restituisci', 'voto' => '7+', 'giudizio' => 'Buon lavoro', 'livelli' => [0 => 3, 1 => 2], 'prossimo' => 1])->assertRedirect("$url/consegne/2");
        $this->come('studente1');
        $this->get($url)->assertSee('Buon lavoro')->assertSee('7+')->assertSee('Avanzato');
        $this->put("$url/consegna", ['azione' => 'consegna', 'testo' => 'x'])->assertSessionHasErrors('consegna');
        $this->come('genitore1');
        $this->get($url)->assertSee('Buon lavoro');
        $this->get('/corsi/1/valutazioni')->assertSee('7+');
        $this->come('studente2');
        $this->get('/corsi/1/valutazioni')->assertDontSee('7+');

        // Da rifare: lo studente consegna di nuovo, senza risultare in ritardo.
        $this->come('docente.italiano');
        $this->put("$url/consegne/2", ['azione' => 'restituisci', 'giudizio' => 'Rivedi la conclusione', 'rifare' => 1])->assertSessionHasNoErrors();
        Carbon::setTestNow('2026-12-17 09:00:00');
        $this->come('studente2');
        $this->get('/corsi/da-fare')->assertSee('Da rifare');
        $this->put("$url/consegna", ['azione' => 'bozza', 'testo' => 'x'])->assertSessionHasErrors('consegna');
        $this->put("$url/consegna", ['azione' => 'consegna', 'testo' => 'Rivisto'])->assertSessionHasNoErrors();
        $c = Consegna::firstWhere(['elemento_id' => $e->id, 'alunno_id' => 2]);
        $this->assertSame(['consegnata', 2, false], [$c->stato, $c->invii, $c->in_ritardo]);

        // Chi non ha consegnato si può valutare: la sua bozza resta privata.
        $this->come('studente3');
        $this->put("$url/consegna", ['azione' => 'bozza', 'testo' => 'Bozza privata']);
        $this->come('docente.italiano');
        $this->put("$url/consegne/3", ['azione' => 'restituisci', 'voto' => 'NC'])->assertSessionHasNoErrors();
        $this->get("$url/consegne/3")->assertDontSee('Bozza privata');
        $this->put("$url/consegne/13", ['azione' => 'salva', 'voto' => '7'])->assertForbidden();
        $this->get('/corsi/1/valutazioni')->assertOk()->assertSee('Non classificato');
    }

    public function test_messaggi_privati_e_zip(): void
    {
        $e = Elemento::find(2);
        $c = Consegna::where('elemento_id', 2)->first();
        $alunno = $c->alunno;
        $url = "/corsi/elementi/2/consegne/$alunno->id/messaggi";
        $this->actingAs($alunno->user)->post($url, ['testo' => 'Domanda segreta'])->assertSessionHasNoErrors();
        $this->assertSame(1, Avviso::where('user_id', User::firstWhere('username', 'docente.italiano')->id)->where('evento', 'corso')->count());
        $this->get('/corsi/elementi/2')->assertSee('Domanda segreta');
        $this->come('studente1');
        $this->post($url, ['testo' => 'x'])->assertForbidden();
        $this->actingAs($alunno->genitori()->first()->user)->get("/corsi/elementi/2?alunno=$alunno->id")->assertOk()->assertDontSee('Domanda segreta');
        $this->post($url, ['testo' => 'x'])->assertForbidden();
        $d = $this->come('dirigente');
        $this->post($url, ['testo' => 'Rispondo io'])->assertSessionHasNoErrors();
        $this->actingAs($alunno->user)->get('/corsi/elementi/2')->assertSee('Rispondo io')->assertSee($d->nominativo);
        $this->come('docente.italiano');
        $this->get("/corsi/elementi/2/consegne/$alunno->id")->assertSee('Domanda segreta');

        $c->allegati()->create(['nome' => '../../tema: finale.pdf', 'percorso' => 'allegati/2026/x.pdf', 'mime' => 'application/pdf', 'dimensione' => 3]);
        Storage::put('allegati/2026/x.pdf', 'abc');
        $r = $this->get('/corsi/elementi/2/zip')->assertOk();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($r->baseResponse->getFile()->getPathname()));
        $nomi = array_map($zip->getNameIndex(...), range(0, $zip->numFiles - 1));
        $this->assertCount(3, $nomi); // due testi e un file
        $this->assertContains("$alunno->nominativo/1 ____tema_ finale.pdf", $nomi);
        $this->assertStringNotContainsString('..', implode($nomi));
        $zip->close();
        foreach (['studente1', 'segreteria', 'docente.supplente'] as $chi) {
            $this->come($chi);
            $this->get('/corsi/elementi/2/zip')->assertForbidden();
        }
        $this->assertSame('compito', $e->tipo);
    }

    public function test_voti_nel_registro(): void
    {
        $e = $this->compito(['scadenza' => now()->subDay()]);
        foreach ([1 => '7+', 2 => '5', 3 => 'NC'] as $a => $v) {
            $e->consegne()->create(['alunno_id' => $a, 'stato' => $a === 3 ? 'consegnata' : 'restituita', 'consegnata_il' => now(), 'voto' => $v, 'giudizio' => "Giudizio $a"]);
        }
        $url = "/corsi/elementi/$e->id/registro";
        $dati = ['tipo' => 'scritto', 'data' => '2026-12-09', 'peso' => 50, 'commento' => 1];
        foreach (['studente1', 'segreteria', 'dirigente', 'docente.matematica'] as $chi) {
            $this->come($chi);
            $this->post($url, $dati)->assertForbidden();
        }
        $prima = Voto::count();
        $this->come('docente.italiano');
        $this->post($url, ['data' => '2027-01-20'] + $dati)->assertSessionHasErrors('data');
        $this->post($url, ['peso' => 300] + $dati)->assertSessionHasErrors('peso');
        $this->assertSame($prima, Voto::count());
        $this->post($url, $dati)->assertSessionHasNoErrors();
        // Solo i lavori restituiti.
        $this->assertSame($prima + 2, Voto::count());
        $c = $e->consegne()->where('alunno_id', 1)->first();
        $v = $c->votoRegistro;
        $this->assertSame([7.25, 'scritto', 50, 'Analisi del testo', 'Giudizio 1', '2026-12-09'], [(float) $v->valore, $v->tipo, $v->peso, $v->descrizione, $v->commento, $v->data->format('Y-m-d')]);
        $this->post($url, $dati)->assertSessionHasErrors();
        $this->assertSame($prima + 2, Voto::count(), 'Non si riporta due volte');
        $this->delete("/corsi/elementi/$e->id")->assertSessionHasErrors();

        $this->put("/corsi/elementi/$e->id/consegne/1", ['azione' => 'restituisci', 'voto' => '8', 'giudizio' => 'Rivisto']);
        $this->assertTrue($c->fresh()->votoDiverso());
        $this->post($url, $dati)->assertSessionHasNoErrors();
        $this->assertSame([8.0, 50, 'Rivisto'], [(float) $v->fresh()->valore, $v->fresh()->peso, $v->fresh()->commento]);

        // Passati i giorni di modifica vale la regola del registro.
        $this->put("/corsi/elementi/$e->id/consegne/1", ['azione' => 'restituisci', 'voto' => '9']);
        Carbon::setTestNow('2027-01-10 10:00:00');
        $this->post($url, $dati)->assertSessionHasErrors();
        $this->assertSame(8.0, (float) $v->fresh()->valore);
        // Tolto dal registro, il collegamento si scioglie da solo.
        $v->delete();
        $this->assertNull($c->fresh()->voto_id);
    }

    public function test_scrutinio_chiuso_blocca_il_riporto(): void
    {
        $e = $this->compito();
        $e->consegne()->create(['alunno_id' => 1, 'stato' => 'restituita', 'voto' => '7']);
        $periodo = Periodo::per('2026-12-09');
        Scrutinio::updateOrCreate(['classe_id' => 1, 'periodo_id' => $periodo->id], ['stato' => 'chiuso']);
        $this->come('docente.italiano');
        $this->post("/corsi/elementi/$e->id/registro", ['tipo' => 'scritto', 'data' => '2026-12-09', 'peso' => 100])->assertSessionHasErrors('data');
        $this->assertNull($e->consegne()->first()->voto_id);
    }

    public function test_corsi_liberi(): void
    {
        $u = $this->come('docente.italiano');
        $classi = $u->cattedreAttive()->pluck('classe_id')->unique();
        $estranea = Classe::correnti()->whereNotIn('id', $classi)->first();
        if ($estranea) {
            $this->post('/corsi', ['titolo' => 'X', 'classi' => [$estranea->id]])->assertForbidden();
        }
        $this->post('/corsi', ['titolo' => 'Giornalino', 'classi' => [1]])->assertRedirect();
        $c = Corso::firstWhere('titolo', 'Giornalino');
        $this->come('studente1');
        $this->get("/corsi/$c->id")->assertOk();
        $this->get('/corsi')->assertSee('Giornalino');
        $this->post('/corsi', ['titolo' => 'Mio'])->assertForbidden();
        $this->come('studente13');
        $this->get("/corsi/$c->id")->assertForbidden();

        $collega = User::firstWhere('username', 'docente.scienze');
        $this->actingAs($collega)->get("/corsi/$c->id")->assertForbidden();
        $this->come('docente.italiano');
        $this->post("/corsi/$c->id/persone", ['user_id' => $collega->id, 'ruolo' => 'docente'])->assertSessionHasNoErrors();
        $this->post("/corsi/$c->id/persone", ['user_id' => User::firstWhere('username', 'studente13')->id, 'ruolo' => 'docente'])->assertStatus(422);
        $this->post("/corsi/$c->id/persone", ['studente' => 'zzz'])->assertSessionHasErrors('studente');
        $this->actingAs($collega)->post("/corsi/$c->id/elementi", $this->dati(['titolo' => 'Articolo']))->assertSessionHasNoErrors();
        $e = Elemento::latest('id')->first();
        $this->assertSame([1], EventoAgenda::where('elemento_id', $e->id)->pluck('classe_id')->all());
        // Senza cattedra non si mettono voti nel registro.
        $this->post("/corsi/elementi/$e->id/registro", ['tipo' => 'scritto', 'data' => '2026-12-09', 'peso' => 100])->assertForbidden();
        $this->come('docente.italiano');
        $this->post("/corsi/$c->id/persone", ['user_id' => $collega->id, 'ruolo' => 'partecipante']);
        $this->actingAs($collega)->get("/corsi/$c->id")->assertOk();
        $this->post("/corsi/$c->id/annunci", ['testo' => 'x'])->assertForbidden();
        $this->come('docente.italiano');
        $mia = $c->persone()->where('user_id', $u->id)->first();
        $this->delete("/corsi/$c->id/persone", ['persona' => $mia->id])->assertSessionHasErrors();
        $this->post("/corsi/$c->id/archivia")->assertSessionHas('ok');
        $this->post("/corsi/$c->id/annunci", ['testo' => 'x'])->assertForbidden();
        $this->get("/corsi/$c->id")->assertOk()->assertSee('archiviato');
        $this->post("/corsi/$c->id/archivia");
        $this->delete("/corsi/$c->id")->assertRedirect('/corsi');
        $this->assertModelMissing($c);
        $this->assertSame(0, EventoAgenda::where('titolo', 'Articolo')->count());
        // Un corso di cattedra non si elimina.
        $this->delete('/corsi/1')->assertForbidden();
    }

    public function test_corso_di_un_attivita(): void
    {
        $a = Attivita::whereNotNull('referente_id')->first();
        $docente = Docente::find($a->referente_id)->user;
        $this->actingAs($docente)->post('/corsi', ['titolo' => 'Spazio teatro', 'attivita_id' => $a->id])->assertRedirect();
        $c = Corso::firstWhere('titolo', 'Spazio teatro');
        $iscritto = $a->alunni()->wherePivotNull('ritirato_il')->first();
        $this->assertTrue($c->alunni()->contains('id', $iscritto->id));
        $this->actingAs($iscritto->user)->get("/corsi/$c->id")->assertOk();
        DB::table('attivita_alunno')->where('alunno_id', $iscritto->id)->update(['ritirato_il' => '2026-12-01']);
        $this->get("/corsi/$c->id")->assertForbidden();
    }

    public function test_riuso_in_un_altro_corso(): void
    {
        $u = $this->come('docente.italiano');
        $verso = app(ClasseVirtuale::class)->delDocente($u)->first(fn ($c) => $c->id !== 1);
        Elemento::find(1)->allegati()->create(['nome' => 'scheda.pdf', 'percorso' => 'allegati/2026/s.pdf', 'mime' => 'application/pdf', 'dimensione' => 3]);
        Storage::put('allegati/2026/s.pdf', 'abc');
        $this->get("/corsi/$verso->id/riusa?da=1")->assertOk()->assertSee('Scrivi un breve racconto');
        $this->post("/corsi/$verso->id/riusa", ['elementi' => [1, 2, 3]])->assertSessionHasNoErrors();
        $copie = $verso->elementi()->get();
        $this->assertCount(3, $copie);
        $this->assertTrue($copie->every(fn ($e) => $e->pubblicato_il === null && $e->scadenza === null && $e->argomento->titolo === 'Il testo narrativo'));
        $this->assertSame(3, $copie->firstWhere('tipo', 'quiz')->domande()->count());
        $this->assertNotNull($copie->firstWhere('tipo', 'compito')->griglia);
        $file = $copie->firstWhere('tipo', 'materiale')->allegati->first();
        $this->assertNotSame('allegati/2026/s.pdf', $file->percorso);
        Storage::assertExists($file->percorso);
        $this->come('docente.matematica');
        $mio = app(ClasseVirtuale::class)->delDocente(auth()->user())->first();
        $this->post("/corsi/$mio->id/riusa", ['elementi' => [2]])->assertForbidden();
    }

    public function test_anno_passato_in_sola_lettura(): void
    {
        $vecchio = anno_corrente();
        $nuovo = AnnoScolastico::create(['nome' => '2027/2028', 'inizio' => '2027-09-01', 'fine' => '2028-06-30', 'corrente' => false]);
        DB::table('iscrizioni')->whereNull('al')->update(['al' => '2027-08-31']);
        $vecchio->update(['corrente' => false]);
        $nuovo->update(['corrente' => true]);
        Carbon::setTestNow('2027-09-20 10:00:00');
        Cattedra::query()->update(['al' => null]);
        DB::table('contratti')->update(['al' => '2028-08-31']);
        cache()->flush();
        $this->come('docente.italiano');
        $this->get("/corsi?anno=$vecchio->id")->assertOk()->assertSee('1ª A');
        $this->get('/corsi/1')->assertOk()->assertSee('si può solo consultare')->assertDontSee('Scrivi un annuncio');
        $this->get('/corsi/elementi/2')->assertOk()->assertSee('Lavori degli studenti');
        $this->post('/corsi/1/annunci', ['testo' => 'x'])->assertForbidden();
        $this->put('/corsi/elementi/2', $this->dati())->assertForbidden();
        $this->come('studente1');
        $this->get('/corsi/1')->assertOk();
        $this->put('/corsi/elementi/2/consegna', ['azione' => 'consegna', 'testo' => 'x'])->assertSessionHasErrors('consegna');
        $this->get('/corsi/da-fare')->assertDontSee('Scrivi un breve racconto');
        $this->come('studente13');
        $this->get('/corsi/1')->assertForbidden();
    }

    public function test_da_fare_e_home(): void
    {
        $this->come('studente1');
        $this->get('/')->assertOk()->assertSee('Scrivi un breve racconto')->assertSee('/corsi/da-fare', false);
        $this->get('/corsi/da-fare')->assertSee('In scadenza')->assertSee('Scrivi un breve racconto');
        $this->come('genitore1');
        $this->get('/')->assertOk()->assertSee('Da fare per');
        $this->get('/corsi/da-fare?alunno=13')->assertOk()->assertDontSee('Scrivi un breve racconto');
        $this->get('/corsi?alunno=13')->assertOk()->assertSee('3ª A');
        // L'indirizzo con il numero di un altro studente non mostra i suoi compiti.
        $this->get('/corsi/da-fare?alunno=2')->assertOk()->assertDontSee(Alunno::find(2)->nome.'<', false);
        $this->come('docente.italiano');
        $this->getJson('/cerca?q=ital')->assertOk()->assertJsonFragment(['tipo' => 'Corso']);
    }

    public function test_il_gruppo_di_classe_con_contenuti_non_si_elimina(): void
    {
        $corso = app(ClasseVirtuale::class)->dellaClasse(4)->first(fn ($c) => $c->gruppo_id !== null);
        $corso->argomenti()->create(['titolo' => 'x']);
        $this->assertTrue(Corso::whereKey($corso->id)->conContenuti()->exists());
        $this->come('segreteria');
        $rotta = collect(app('router')->getRoutes()->getRoutesByName())->keys()->first(fn ($n) => $n === 'gruppi.destroy');
        $this->assertNotNull($rotta);
        $this->delete(route($rotta, $corso->gruppo_id))->assertSessionHasErrors();
        $this->assertDatabaseHas('gruppi_classe', ['id' => $corso->gruppo_id]);
    }
}
