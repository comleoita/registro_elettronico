<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\EventoAgenda;
use App\Models\Incarico;
use App\Models\Lezione;
use App\Models\ScrutinioVoto;
use App\Models\User;
use App\Models\Voto;
use App\Services\ClasseVirtuale;
use App\Services\GestoreScrutinio;
use Tests\TestCase;

class EducazioneCivicaTest extends TestCase
{
    private function civica(Classe $c): Cattedra
    {
        return Cattedra::where('classe_id', $c->id)->whereRelation('materia', 'tipo', 'civica')->sole();
    }

    private function utente(string $u): User
    {
        return User::firstWhere('username', $u);
    }

    public function test_ogni_classe_ha_la_cattedra_che_segue_il_coordinatore(): void
    {
        foreach (Classe::correnti()->get() as $c) {
            $this->assertSame($c->coordinatore_id, $this->civica($c)->docente_id);
        }
        $classe = Classe::firstWhere('anno', 3);
        $pace = Docente::firstWhere('cognome', 'Pace');
        $classe->update(['coordinatore_id' => $pace->id]);
        $this->assertSame($pace->id, $this->civica($classe)->docente_id);
        $this->come('segreteria');
        $this->delete('/cattedre/'.$this->civica($classe)->id)->assertSessionHasErrors();
        $this->civica($classe);
        $this->get('/cattedre')->assertOk()->assertSee('Aperta a tutti i docenti della classe');
    }

    public function test_tutti_i_docenti_firmano_assegnano_e_danno_voti(): void
    {
        $classe = Classe::firstWhere('anno', 3);
        $k = $this->civica($classe);
        $this->come('docente.arte');
        $this->get('/')->assertOk()->assertSee('Educazione civica');
        $this->get("/registro/{$classe->id}")->assertOk()->assertSee('Educazione civica');
        $this->post("/registro/{$classe->id}/firma", ['data' => '2026-12-10', 'ora' => 6, 'ore' => 1, 'materia_id' => $k->materia_id, 'tipo' => 'compresenza', 'argomento' => 'La Costituzione'])->assertSessionHasNoErrors();
        $this->assertTrue(Lezione::firstWhere('argomento', 'La Costituzione')->educazione_civica);
        $this->post('/agenda', ['tipo' => 'compito', 'cattedra_id' => $k->id, 'data' => '2026-12-15', 'titolo' => 'Leggere gli articoli 1-12'])->assertSessionHasNoErrors();
        $this->assertSame($k->materia_id, EventoAgenda::firstWhere('titolo', 'Leggere gli articoli 1-12')->materia_id);
        $this->post("/voti/{$k->id}", ['data' => '2026-12-10', 'tipo' => 'orale', 'peso' => 100, 'voti' => [13 => '8']])->assertSessionHasNoErrors();
        $voto = Voto::where('materia_id', $k->materia_id)->sole();
        $this->assertSame('Donati', $voto->docente->cognome);
        // I colleghi lo vedono, ma lo corregge solo chi l'ha messo.
        $this->come('docente.scienze');
        $this->get("/voti/{$k->id}")->assertOk()->assertSee('Donati');
        $dati = ['data' => '2026-12-10', 'tipo' => 'orale', 'peso' => 100, 'voto' => '9'];
        $this->put("/voti/voce/{$voto->id}", $dati)->assertForbidden();
        $this->delete("/voti/voce/{$voto->id}")->assertForbidden();
        $this->come('docente.arte');
        $this->put("/voti/voce/{$voto->id}", $dati)->assertSessionHasNoErrors();
        $corso = app(ClasseVirtuale::class)->perCattedra($k);
        $this->assertTrue($corso->insegna($this->utente('docente.arte')));
        $this->assertGreaterThan(3, $corso->docenti()->count());
    }

    public function test_chi_insegna_religione_non_vede_ne_valuta_gli_altri_studenti(): void
    {
        $classe = Classe::firstWhere('anno', 3);
        $k = $this->civica($classe);
        $escluso = $classe->alunniIl()->first();
        $escluso->update(['irc' => false]);
        $u = $this->utente('docente.religione');
        $this->assertFalse($u->alunniVisibili($classe)->contains('id', $escluso->id));
        $this->assertFalse($u->vedeAlunno($escluso->fresh()));
        $this->come('docente.religione');
        $this->post("/voti/{$k->id}", ['data' => '2026-12-10', 'tipo' => 'orale', 'peso' => 100, 'voti' => [$escluso->id => '8']])->assertStatus(422);
        $this->assertSame(0, Voto::where('materia_id', $k->materia_id)->count());
    }

    public function test_il_coordinatore_propone_e_il_consiglio_discute(): void
    {
        $classe = Classe::firstWhere('anno', 3);
        $k = $this->civica($classe);
        $periodo = anno_corrente()->periodi[0];
        $s = app(GestoreScrutinio::class)->apri($classe, $periodo);
        Voto::create(['alunno_id' => 13, 'classe_id' => $classe->id, 'materia_id' => $k->materia_id, 'docente_id' => Docente::firstWhere('cognome', 'Donati')->id, 'data' => '2026-12-09', 'tipo' => 'orale', 'valore' => 8, 'peso' => 100]);
        $url = "/scrutini/proposte/{$k->id}/{$periodo->id}";
        $this->come('docente.arte');
        $this->get($url)->assertForbidden();
        $this->post($url, ['righe' => [13 => ['proposto' => 10]]])->assertForbidden();
        $this->put("/scrutini/{$s->id}/alunni/13/voti/{$k->materia_id}", ['proposto' => 10])->assertForbidden();
        $this->get('/scrutini')->assertOk()->assertDontSee($url);
        $this->come('docente.matematica');
        $this->get('/scrutini')->assertOk()->assertSee($url);
        $this->get($url)->assertOk()->assertSee('Donati 8');
        $this->post($url, ['righe' => [13 => ['proposto' => 8]]])->assertSessionHasNoErrors();
        $this->assertSame(8, ScrutinioVoto::where('materia_id', $k->materia_id)->sole()->proposto);
        $this->get("/scrutini/{$s->id}")->assertOk()->assertSee('CIV')->assertSee('Voto discusso dal Consiglio');
        $manca = fn () => collect(app(GestoreScrutinio::class)->problemi($s->fresh()))->contains(fn ($p) => str_starts_with($p, 'Educazione civica'));
        $this->assertTrue($manca());
        $this->put("/scrutini/{$s->id}/civica", ['discussa' => 1])->assertSessionHasNoErrors();
        $this->assertFalse($manca());
        $this->assertStringContainsString('delibera collegialmente', app(GestoreScrutinio::class)->dichiarazioneCivica($s->fresh()));
        $this->get("/scrutini/{$s->id}/stampa/verbale")->assertOk();
        $this->come('docente.arte');
        $this->put("/scrutini/{$s->id}/civica", ['discussa' => 0])->assertForbidden();
    }

    public function test_uno_scrutinio_gia_chiuso_senza_civica_resta_com_era(): void
    {
        $classe = Classe::firstWhere('anno', 3);
        $s = app(GestoreScrutinio::class)->apri($classe, anno_corrente()->periodi[0]);
        $this->assertTrue($s->materie()->contains('tipo', 'civica'));
        $s->update(['stato' => 'chiuso', 'chiuso_il' => now()]);
        $this->assertFalse($s->materie()->contains('tipo', 'civica'));
    }

    public function test_il_credito_compare_solo_nello_scrutinio_finale_con_i_criteri_della_scuola(): void
    {
        $classe = Classe::firstWhere('anno', 3);
        [$primo, $finale] = [anno_corrente()->periodi[0], anno_corrente()->periodi->firstWhere('finale', true)];
        $scrutini = array_map(function ($p) use ($classe) {
            $s = app(GestoreScrutinio::class)->apri($classe, $p);
            foreach ($classe->materie() as $m) {
                $s->voti()->create(['alunno_id' => 13, 'materia_id' => $m->id, 'definitivo' => 7]);
            }
            $s->esiti()->create(['alunno_id' => 13, 'comportamento' => 9]);

            return $s;
        }, [$primo, $finale]);
        $this->come('docente.matematica');
        $this->get("/scrutini/{$scrutini[0]->id}/alunni/13")->assertOk()->assertDontSee('Fascia del credito')->assertDontSee('Credito scolastico');
        $this->get("/scrutini/{$scrutini[1]->id}/alunni/13")->assertOk()->assertSee('Fascia del credito')->assertDontSee('risulta dal registro');
        Incarico::create(['tipo' => 'rappresentante_studenti', 'user_id' => Alunno::find(13)->user_id, 'classe_id' => $classe->id, 'anno_scolastico_id' => anno_corrente()->id, 'dal' => '2026-10-20']);
        $this->get("/scrutini/{$scrutini[1]->id}/alunni/13")->assertOk()->assertSee('risulta dal registro');
        $this->get('/scrutini/credito')->assertForbidden();
        $this->put('/scrutini/credito', [])->assertForbidden();
        $this->come('dirigente');
        $this->get('/scrutini/credito')->assertOk();
        $this->put('/scrutini/credito', ['attivi' => ['decimale'], 'assenze' => 10, 'altri' => '', 'minimo' => 2])->assertSessionHasErrors('minimo');
        $this->put('/scrutini/credito', ['attivi' => ['decimale'], 'assenze' => 10, 'altri' => "Certificazione linguistica\n\nVolontariato", 'minimo' => 2])->assertSessionHasNoErrors();
        $url = "/scrutini/{$scrutini[1]->id}/alunni/13";
        $this->get($url)->assertOk()->assertSee('Volontariato')->assertDontSee('Rappresentante di classe, di istituto');
        $dati = ['comportamento' => 9, 'esito' => 'ammesso', 'credito' => 10];
        $this->put($url, $dati + ['criteri' => ['Volontariato']])->assertSessionHasErrors();
        $this->put($url, $dati + ['criteri' => ['Volontariato', 'Certificazione linguistica']])->assertSessionHasNoErrors();
        $this->assertSame(10, $scrutini[1]->esiti()->sole()->credito);
        $this->assertStringContainsString('Volontariato', app(GestoreScrutinio::class)->crediti($scrutini[1])->first());
    }
}
