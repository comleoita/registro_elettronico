<?php

namespace Tests\Feature;

use App\Models\Cattedra;
use App\Models\Nota;
use App\Models\User;
use App\Models\Voto;
use App\Support\Valutazione;
use Tests\TestCase;

class GrigliaVotiTest extends TestCase
{
    private function cattedra(): Cattedra
    {
        return User::firstWhere('username', 'docente.matematica')->cattedreAttive()->first(fn ($c) => $c->materia->conVoto());
    }

    public function test_voto_singolo_nella_casella_scelta(): void
    {
        $this->come('docente.matematica');
        $c = $this->cattedra();
        $a = $c->alunniIl()->first()->id;
        $this->get("/voti/{$c->id}")->assertOk()->assertSee('data-cella=', false)->assertSee('data-colonna=', false);
        $base = ['data' => '2026-12-09', 'tipo' => 'pratico', 'peso' => 100, 'colonna' => 2, 'alunno_id' => $a];
        $this->post("/voti/{$c->id}", $base)->assertSessionHasErrors('voto');
        $this->post("/voti/{$c->id}", $base + ['voto' => '7½', 'commento' => 'Bene', 'nota_interna' => 'Riservata ai docenti'])->assertSessionHasNoErrors();
        $v = Voto::latest('id')->first();
        $this->assertSame([2, 7.5, 'Bene', 'Riservata ai docenti'], [$v->colonna, $v->valore, $v->commento, $v->nota_interna]);

        // La casella è già piena: il voto nuovo va nella colonna libera, senza coprire l'altro.
        $this->post("/voti/{$c->id}", $base + ['senza_voto' => 1])->assertSessionHasNoErrors();
        $nuovo = Voto::latest('id')->first();
        $this->assertSame('NV', $nuovo->codice);
        $this->assertNotSame(2, $nuovo->colonna);

        // Un voto recuperato resta ma non fa media.
        $this->put("/voti/voce/{$v->id}", ['voto' => '4', 'data' => '2026-12-09', 'tipo' => 'pratico', 'peso' => 100, 'recuperato' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($v->refresh()->recuperato);
        $this->assertNull(Valutazione::media(collect([$v])));
    }

    public function test_voti_di_tutta_la_classe_nella_stessa_colonna(): void
    {
        $this->come('docente.matematica');
        $c = $this->cattedra();
        $ids = $c->alunniIl()->take(3)->pluck('id');
        $this->post("/voti/{$c->id}", ['data' => '2026-12-09', 'tipo' => 'pratico', 'peso' => 50, 'descrizione' => 'Prova', 'colonna' => 3, 'voti' => $ids->mapWithKeys(fn ($i) => [$i => '6'])->all()])->assertSessionHasNoErrors();
        $this->assertSame([3, 3, 3], Voto::where('descrizione', 'Prova')->pluck('colonna')->all());
        $this->get("/voti/{$c->id}")->assertOk()->assertSee('Prova');
    }

    public function test_la_nota_interna_non_arriva_alla_famiglia(): void
    {
        $v = Voto::whereHas('alunno.genitori')->first();
        $v->update(['nota_interna' => 'Solo per i docenti']);
        $this->actingAs($v->alunno->genitori->first()->user);
        foreach (['/', "/famiglia/{$v->alunno_id}/voti"] as $u) {
            $this->get($u)->assertDontSee('Solo per i docenti');
        }
    }

    public function test_nota_disciplinare_sotto_lo_studente(): void
    {
        $this->come('docente.matematica');
        $c = $this->cattedra();
        $a = $c->alunniIl()->first();
        $this->post("/registro/{$c->classe_id}/note", ['data' => '2026-12-10', 'tipo' => 'disciplinare', 'alunni' => [$a->id], 'testo' => 'Disturba la lezione']);
        $n = Nota::latest('id')->first();
        $this->assertSame('Disturba la lezione', $n->testo);
        $this->get("/registro/{$c->classe_id}")->assertOk()->assertSee('nota-studente', false)->assertSee('Elimina la nota')->assertSeeInOrder(['Presenze', 'Lezioni e firme', 'Da giustificare', 'Agenda']);

        $collega = Cattedra::where('classe_id', $c->classe_id)->where('docente_id', '!=', $c->docente_id)->with('docente.user')->get()->first(fn ($x) => $x->docente->user && ! $x->docente->user->dirigenza() && ! $x->sostegno() && ! $x->gruppo_id);
        $this->actingAs($collega->docente->user)->get("/registro/{$c->classe_id}")->assertOk()->assertSee('nota-studente', false)->assertDontSee('Elimina la nota');
        $this->post("/registro/note/{$n->id}/annulla")->assertStatus(403);
        $this->come('dirigente');
        $this->get("/registro/{$c->classe_id}")->assertSee('Elimina la nota');
    }

    public function test_esporta_i_voti_in_ogni_formato(): void
    {
        $this->come('docente.matematica');
        $c = Cattedra::whereHas('docente.user', fn ($q) => $q->where('username', 'docente.matematica'))->firstOrFail();
        foreach (['pdf', 'xlsx', 'csv'] as $f) {
            $this->get("/voti/{$c->id}/esporta/$f")->assertOk();
        }
        $this->assertStringContainsString($c->alunniIl()->first()->nominativo, $this->get("/voti/{$c->id}/esporta/csv")->streamedContent());
    }
}
