<?php

namespace Tests\Feature;

use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\EventoPresenza;
use App\Models\Scrutinio;
use App\Models\ScrutinioEsito;
use App\Models\ScrutinioVoto;
use App\Services\GestoreScrutinio;
use Tests\TestCase;

class ScrutiniTest extends TestCase
{
    /** Scrutinio finale della terza con tutti i voti definitivi a 7 e comportamento 9. */
    private function preparato(int $anno = 3): Scrutinio
    {
        EventoPresenza::query()->delete();
        $classe = Classe::firstWhere('anno', $anno);
        $s = app(GestoreScrutinio::class)->apri($classe, anno_corrente()->periodi->firstWhere('finale', true));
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
        $this->put($url, ['comportamento' => 9, 'esito' => 'ammesso', 'credito' => 10])->assertSessionHasNoErrors();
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
        $this->get('/famiglia/13/documenti')->assertSee('Secondo quadrimestre (PDF)');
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
}
