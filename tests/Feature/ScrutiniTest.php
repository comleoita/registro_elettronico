<?php

namespace Tests\Feature;

use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\EventoPresenza;
use App\Models\Materia;
use App\Models\Riunione;
use App\Models\Scrutinio;
use App\Models\ScrutinioEsito;
use App\Models\ScrutinioVoto;
use App\Models\TipoRiunione;
use App\Services\GestoreScrutinio;
use App\Services\SeduteScrutinio;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ScrutiniTest extends TestCase
{
    /** Scrutinio finale della terza con tutti i voti definitivi a 7 e comportamento 9. */
    private function preparato(int $anno = 3): Scrutinio
    {
        EventoPresenza::query()->delete();
        $classe = Classe::firstWhere('anno', $anno);
        $s = app(GestoreScrutinio::class)->apri($classe, anno_corrente()->periodi->firstWhere('finale', true));
        $s->update(['civica_discussa' => true]);
        foreach (app(GestoreScrutinio::class)->alunni($s) as $a) {
            foreach ($classe->materie() as $m) {
                if ($m->tipo !== 'irc' || $a->irc) {
                    ScrutinioVoto::create(['scrutinio_id' => $s->id, 'alunno_id' => $a->id, 'materia_id' => $m->id, 'definitivo' => 7]);
                }
            }
            ScrutinioEsito::create(['scrutinio_id' => $s->id, 'alunno_id' => $a->id, 'comportamento' => 9, 'esito' => $anno === 5 ? 'ammesso_esame' : 'ammesso', 'credito' => $anno >= 3 ? 9 : null]);
        }

        return $s;
    }

    public function test_proposte_e_importazione_nel_tabellone(): void
    {
        $periodo = anno_corrente()->periodi[0];
        $c = Cattedra::whereHas('docente', fn ($q) => $q->where('cognome', 'Pace'))->whereHas('classe', fn ($q) => $q->where('anno', 3))->first();
        $this->come('docente.scienze');
        // Prima della convocazione lo scrutinio non è aperto e i docenti non possono aprirlo.
        $this->get("/scrutini/proposte/{$c->id}/{$periodo->id}")->assertRedirect('/scrutini');
        $this->post('/scrutini/apertura', ['periodo_id' => $periodo->id, 'classi' => [$c->classe_id]])->assertForbidden();
        $this->come('dirigente');
        $this->post('/scrutini/apertura', ['periodo_id' => $periodo->id, 'classi' => [$c->classe_id]])->assertSessionHasNoErrors();
        $this->come('docente.scienze');
        $this->get("/scrutini/proposte/{$c->id}/{$periodo->id}")->assertOk();
        $this->post("/scrutini/proposte/{$c->id}/{$periodo->id}", ['righe' => [13 => ['proposto' => 5, 'recupero' => 'studio', 'ore_assenza' => 4], 14 => ['proposto' => 8, 'recupero' => 'corso'], 1 => ['proposto' => 10]]])->assertSessionHasNoErrors();
        $this->assertSame(2, ScrutinioVoto::count());
        $this->assertNull(ScrutinioVoto::firstWhere('alunno_id', 14)->recupero, 'Il recupero vale solo per le insufficienze');
        $s = Scrutinio::first();
        $this->come('docente.arte');
        $this->post("/scrutini/{$s->id}/importa")->assertForbidden();
        $this->post("/scrutini/proposte/{$c->id}/{$periodo->id}", ['righe' => []])->assertForbidden();
        $this->come('docente.matematica');
        $this->post("/scrutini/{$s->id}/importa")->assertSessionHasNoErrors();
        $this->assertSame(5, ScrutinioVoto::firstWhere('alunno_id', 13)->definitivo);
        ScrutinioVoto::firstWhere('alunno_id', 13)->update(['definitivo' => 6]);
        $this->post("/scrutini/{$s->id}/importa");
        $this->assertSame(6, ScrutinioVoto::firstWhere('alunno_id', 13)->definitivo);
        $this->post("/scrutini/{$s->id}/importa", ['sovrascrivi' => 1]);
        $this->assertSame(5, ScrutinioVoto::firstWhere('alunno_id', 13)->definitivo);
    }

    public function test_regole_su_comportamento_e_credito(): void
    {
        $s = $this->preparato();
        $this->come('docente.matematica');
        $url = "/scrutini/{$s->id}/alunni/13";
        $this->put($url, ['comportamento' => 5, 'esito' => 'ammesso'])->assertSessionHasErrors();
        $this->put($url, ['comportamento' => 5, 'esito' => 'sospeso'])->assertSessionHasErrors();
        $this->put($url, ['comportamento' => 6, 'esito' => 'ammesso'])->assertSessionHasErrors();
        $this->put($url, ['comportamento' => 9, 'esito' => 'ammesso_esame'])->assertSessionHasErrors();
        // Media 7,2 circa: banda 9-10, il 10 richiede almeno 9 in comportamento.
        $this->put($url, ['comportamento' => 8, 'esito' => 'ammesso', 'credito' => 10])->assertSessionHasErrors();
        $this->assertNull(ScrutinioEsito::firstWhere('alunno_id', 13)->credito);
        // Il massimo della fascia va motivato con uno dei criteri della scuola; fuori dalla fascia non si va mai.
        $this->put($url, ['comportamento' => 9, 'esito' => 'ammesso', 'credito' => 10])->assertSessionHasErrors();
        $criteri = ['Rappresentante di classe, di istituto o in altri organi della scuola'];
        $this->put($url, ['comportamento' => 9, 'esito' => 'ammesso', 'credito' => 11, 'criteri' => $criteri])->assertSessionHasErrors();
        $this->put($url, ['comportamento' => 9, 'esito' => 'ammesso', 'credito' => 10, 'criteri' => ['Inventato']])->assertSessionHasErrors();
        $this->put($url, ['comportamento' => 9, 'esito' => 'ammesso', 'credito' => 10, 'criteri' => $criteri])->assertSessionHasNoErrors();
        $this->assertSame($criteri, ScrutinioEsito::firstWhere('alunno_id', 13)->criteri_credito);
        $this->assertSame(10, ScrutinioEsito::firstWhere('alunno_id', 13)->credito);
        $this->put($url, ['comportamento' => 6, 'esito' => 'sospeso', 'credito' => 9])->assertSessionHasNoErrors();
        $this->assertNull(ScrutinioEsito::firstWhere('alunno_id', 13)->credito);
        $this->get($url)->assertOk()->assertSee('sei decimi');
    }

    public function test_chiusura_pubblicazione_e_stampe(): void
    {
        $s = $this->preparato();
        $this->come('docente.matematica');
        $this->post("/scrutini/{$s->id}/chiudi")->assertSessionHasErrors();
        $this->put("/scrutini/{$s->id}/seduta", ['numero_verbale' => 4, 'data' => '2026-12-10', 'ora_inizio' => '15:00', 'ora_fine' => '16:00', 'presidente' => 'Livia Dirigente', 'segretario_id' => $s->classe->segretario_id, 'verbale' => 'Delibera.'])->assertSessionHasNoErrors();
        $this->get("/scrutini/{$s->id}/seduta")->assertOk()->assertSee('Rizzi Noemi');
        $this->post("/scrutini/{$s->id}/chiudi")->assertSessionHasNoErrors();
        $this->assertTrue($s->fresh()->chiuso());
        $this->put("/scrutini/{$s->id}/alunni/13", ['comportamento' => 10])->assertStatus(422);
        $this->post("/scrutini/{$s->id}/riapri")->assertForbidden();
        $this->get("/scrutini/{$s->id}")->assertOk();
        foreach (['tabellone', 'verbale', 'pagelle', 'recuperi'] as $d) {
            $this->get("/scrutini/{$s->id}/stampa/$d")->assertOk()->assertHeader('content-type', 'application/pdf');
        }
        $this->come('genitore13');
        $this->get("/scrutini/{$s->id}/pagella/13")->assertForbidden();
        $this->come('dirigente');
        $this->post("/scrutini/{$s->id}/pubblica");
        $this->come('genitore13');
        $this->get("/scrutini/{$s->id}/pagella/13")->assertOk();
        $this->get("/scrutini/{$s->id}/pagella/14")->assertForbidden();
        $this->get('/famiglia/13/scrutini')->assertSee('Pagella - Secondo quadrimestre');
    }

    public function test_scrutinio_integrativo(): void
    {
        $s = $this->preparato();
        $voto = ScrutinioVoto::where('alunno_id', 13)->whereRelation('materia', 'sigla', 'MAT')->first();
        $voto->update(['definitivo' => 5, 'recupero' => 'corso']);
        $e = ScrutinioEsito::firstWhere('alunno_id', 13);
        $e->update(['esito' => 'sospeso', 'comportamento' => 6, 'credito' => null]);
        $s->update(['stato' => 'chiuso', 'chiuso_il' => now()]);
        $this->come('docente.matematica');
        $url = "/scrutini/{$s->id}/integrativo";
        $this->get($url)->assertOk()->assertSee('Elaborato di cittadinanza');
        $dati = fn ($v, $el) => ['data_integrativo' => '2026-12-10', 'azione' => 'chiudi', 'voti' => [$voto->id => $v], 'esiti' => [$e->id => ['esito_integrativo' => 'ammesso', 'elaborato_superato' => $el]]];
        $this->put($url, $dati(5, 1))->assertSessionHasErrors();
        $this->put($url, $dati(6, 0))->assertSessionHasErrors();
        $this->assertNull($e->fresh()->esito_integrativo);
        $this->put($url, $dati(6, 1))->assertSessionHasNoErrors();
        $this->assertSame('ammesso', $e->fresh()->esito_integrativo);
        $this->assertNotNull($e->fresh()->credito);
        $this->assertNotNull($s->fresh()->integrativo_chiuso_il);
    }

    public function test_religione_con_giudizio_e_senza_debito(): void
    {
        $s = $this->preparato();
        $v = ScrutinioVoto::where('alunno_id', 13)->whereRelation('materia', 'tipo', 'irc')->first();
        $v->update(['definitivo' => 5]);
        $g = app(GestoreScrutinio::class);
        $voti = $s->voti()->with('materia')->where('alunno_id', 13)->get();
        $this->assertSame('ammesso', $g->suggerisci($s, $v->alunno, $voti, $s->esiti()->firstWhere('alunno_id', 13), ['percentuale' => 0])[0]);
        $this->assertCount(1, $g->problemi($s), 'Manca solo la seduta: nessun recupero per la religione');
        $this->come('docente.matematica');
        $this->get("/scrutini/{$s->id}")->assertSee('INS')->assertSee('DISC');
        $this->get("/scrutini/{$s->id}/alunni/13")->assertOk()->assertSee('Insufficiente');
        $c = Cattedra::where('materia_id', $v->materia_id)->where('classe_id', $s->classe_id)->first();
        $this->come('docente.religione');
        $this->get("/scrutini/proposte/{$c->id}/{$s->periodo_id}")->assertOk()->assertSee('Ottimo');
    }

    public function test_troppe_assenze_segnalate(): void
    {
        $s = $this->preparato();
        $g = app(GestoreScrutinio::class);
        $a = $g->alunni($s)->first();
        $freq = fn ($p) => ['percentuale' => $p];
        $esito = $s->esiti()->where('alunno_id', $a->id)->first();
        $this->assertSame('non_validato', $g->suggerisci($s, $a, collect(), $esito, $freq(25.1))[0]);
        $this->assertSame('ammesso', $g->suggerisci($s, $a, collect(), $esito, $freq(25.0))[0]);
        $esito->deroga_frequenza = true;
        $this->assertSame('ammesso', $g->suggerisci($s, $a, collect(), $esito, $freq(30))[0]);
    }

    public function test_la_convocazione_apre_lo_scrutinio_e_il_verbale_e_unico(): void
    {
        Storage::fake();
        $classe = Classe::firstWhere('anno', 3);
        $periodo = anno_corrente()->periodi[0];
        $tipo = TipoRiunione::where('scrutinio', true)->sole();
        $this->come('docente.matematica'); // Il coordinatore non convoca gli scrutini.
        $this->post('/riunioni', ['tipo_id' => $tipo->id, 'classi' => [$classe->id], 'data' => '2026-12-10', 'inizio' => '15:00', 'durata' => 60, 'periodo_id' => $periodo->id])->assertSessionHasErrors('tipo_id');
        $this->come('dirigente');
        $this->post('/riunioni', ['tipo_id' => $tipo->id, 'classi' => [$classe->id], 'data' => '2026-12-10', 'inizio' => '15:00', 'durata' => 60, 'periodo_id' => $periodo->id, 'odg' => 'Operazioni di scrutinio'])->assertSessionHasNoErrors();
        $r = Riunione::where('tipo_id', $tipo->id)->sole();
        $this->assertSame(0, Scrutinio::count());
        $this->post("/riunioni/{$r->id}/convoca", ['azione' => 'invia', 'convocazione' => 'Venite']);
        $s = Scrutinio::sole();
        $this->assertSame('15:00', $s->ora_inizio);
        $this->assertNotNull($s->presidente);
        // Annullare la convocazione di uno scrutinio vuoto lo richiude; una nuova lo riapre.
        $this->post("/riunioni/{$r->id}/annulla");
        $this->assertSame(0, Scrutinio::count());
        $r->update(['stato' => 'convocata']);
        app(SeduteScrutinio::class)->apri($r->fresh());
        $s = Scrutinio::sole();
        $a = app(GestoreScrutinio::class)->alunni($s)->first();
        foreach (app(GestoreScrutinio::class)->alunni($s) as $x) {
            foreach ($classe->materiePer($x) as $m) {
                ScrutinioVoto::create(['scrutinio_id' => $s->id, 'alunno_id' => $x->id, 'materia_id' => $m->id, 'definitivo' => 7]);
            }
            ScrutinioEsito::create(['scrutinio_id' => $s->id, 'alunno_id' => $x->id, 'comportamento' => 9]);
        }
        $m = Materia::firstWhere('sigla', 'MAT');
        $url = "/scrutini/{$s->id}/alunni/{$a->id}/voti/{$m->id}";
        $this->put($url, ['definitivo' => 7, 'aiuto' => 1]);
        $this->assertFalse(ScrutinioVoto::firstWhere(['alunno_id' => $a->id, 'materia_id' => $m->id])->aiuto);
        $this->put($url, ['definitivo' => 6, 'aiuto' => 1])->assertSessionHasNoErrors();
        $this->get("/scrutini/{$s->id}")->assertOk()->assertSee('6*');
        // Senza la riunione aperta non si chiude.
        $this->post("/scrutini/{$s->id}/chiudi")->assertSessionHasErrors();
        $this->post("/riunioni/{$r->id}/avvia")->assertSessionHasNoErrors();
        $this->post("/riunioni/{$r->id}/appello", ['presenze' => $r->partecipanti()->pluck('id')->mapWithKeys(fn ($id) => [$id => ['presenza' => 'presente']])->all()]);
        $this->assertTrue($s->presenze()->exists());
        $p = $r->punti()->first();
        $this->post("/riunioni/{$r->id}/discussione", ['testi' => [$p->id => '<p>Si approva il quadro.</p>']]);
        $this->assertStringContainsString('Si approva il quadro', $s->fresh()->verbale);
        $this->post("/riunioni/{$r->id}/verbale", ['azione' => 'chiudi', 'verbale' => '<p>x</p>'])->assertSessionHasErrors();
        $this->get("/scrutini/{$s->id}/seduta")->assertOk()->assertSee('riunione del Consiglio');
        $this->post("/scrutini/{$s->id}/chiudi")->assertSessionHasErrors();
        $this->put("/scrutini/{$s->id}/civica", ['discussa' => 1])->assertSessionHasNoErrors();
        $this->post("/scrutini/{$s->id}/chiudi")->assertSessionHasNoErrors()->assertRedirect("/riunioni/{$r->id}");
        $this->assertSame('Tabellone definitivo.pdf', $r->allegati()->sole()->nome);
        $this->assertSame(0, $s->protocolli()->where('tipo', 'verbale_scrutinio')->count());
        $this->get("/scrutini/{$s->id}")->assertOk()->assertSee('Verbale da chiudere')->assertDontSee('/protocollo/attese/verbale_scrutinio');
        $this->post("/riunioni/{$r->id}/verbale", ['azione' => 'componi']);
        $testo = $r->fresh()->verbale;
        // Finché mancano le firme il verbale non si protocolla: la pagina dice di chi sono.
        $r->update(['stato' => 'in_firma']);
        $r->partecipanti()->reorder()->where('ruolo', 'presidente')->update(['deve_firmare' => true]);
        $this->get("/scrutini/{$s->id}")->assertOk()->assertSee('Verbale da firmare')->assertSee('Manca la firma di')->assertSee($r->partecipanti()->where('ruolo', 'presidente')->value('nome'));
        $r->partecipanti()->reorder()->update(['deve_firmare' => false]);
        $r->update(['stato' => 'in_corso']);
        $this->assertStringContainsString('Esiti dello scrutinio', $testo);
        $this->assertStringContainsString('Il voto di educazione civica è proposto dal coordinatore', $testo);
        $this->assertStringContainsString($a->nominativo, $testo);
        $this->assertStringContainsString('Matematica', $testo);
        $this->get("/scrutini/{$s->id}/stampa/verbale")->assertRedirect("/riunioni/{$r->id}/pdf/verbale");
    }
}
