<?php

namespace Tests\Feature;

use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Materia;
use App\Models\Recuperi\InCorso;
use App\Models\Scrutinio;
use App\Models\ScrutinioVoto;
use Tests\TestCase;

/** Recuperi del primo periodo inseriti dal docente senza calendario. */
class RecuperiInCorsoTest extends TestCase
{
    private Classe $classe;

    private Materia $materia;

    private Scrutinio $s;

    private ScrutinioVoto $voto;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->classe = Classe::firstWhere('anno', 3);
        $this->materia = Materia::firstWhere('sigla', 'MAT');
        $this->s = Scrutinio::updateOrCreate(['classe_id' => $this->classe->id, 'periodo_id' => anno_corrente()->periodi->firstWhere('finale', false)->id], ['stato' => 'chiuso', 'chiuso_il' => now()]);
        $this->voto = ScrutinioVoto::updateOrCreate(['scrutinio_id' => $this->s->id, 'alunno_id' => 13, 'materia_id' => $this->materia->id], ['definitivo' => 4, 'recupero' => 'itinere', 'carenze' => 'Le disequazioni']);
        ScrutinioVoto::updateOrCreate(['scrutinio_id' => $this->s->id, 'alunno_id' => 14, 'materia_id' => $this->materia->id], ['definitivo' => 7]);
        $this->url = "/recuperi/in-corso/{$this->s->id}/{$this->materia->id}";
    }

    private function docente(string $sigla = 'MAT'): self
    {
        $d = Cattedra::where('classe_id', $this->classe->id)->whereRelation('materia', 'sigla', $sigla)->first()->docente;

        return $this->actingAs($d->user);
    }

    private function riga(array $dati): array
    {
        return ['righe' => [$this->voto->id => $dati]];
    }

    public function test_il_docente_inserisce_corregge_e_toglie(): void
    {
        $this->docente()->get('/recuperi/in-corso')->assertOk()->assertSee($this->url)->assertSee('0 su 1');
        $this->get($this->url)->assertOk()->assertSee('Le disequazioni')->assertSee('Recupero in itinere')->assertSee('Salva i recuperi');
        $this->put($this->url, $this->riga(['data' => today()->addDay()->format('Y-m-d'), 'voto' => 6]))->assertSessionHasErrors();
        $this->put($this->url, $this->riga(['nota' => 'Senza voto']))->assertSessionHasErrors();
        $this->put($this->url, $this->riga(['voto' => 11]))->assertSessionHasErrors();
        $this->assertSame(0, InCorso::count());

        $this->put($this->url, $this->riga(['voto' => 7, 'prova' => 'orale', 'nota' => 'Bene']))->assertSessionHasNoErrors();
        $r = InCorso::sole();
        $this->assertTrue($r->data->isToday() && $r->recuperata());
        $this->get($this->url)->assertSee('Recuperata');
        $this->put($this->url, $this->riga(['voto' => 5, 'data' => $r->data->format('Y-m-d')]))->assertSessionHasNoErrors();
        $this->assertFalse(InCorso::sole()->recuperata());
        // Il voto di scrutinio non cambia.
        $this->assertSame(4, $this->voto->fresh()->definitivo);
        $this->put($this->url, $this->riga(['voto' => '', 'data' => '', 'nota' => '']))->assertSessionHasNoErrors();
        $this->assertSame(0, InCorso::count());
    }

    public function test_chi_vede_e_chi_scrive(): void
    {
        $dati = $this->riga(['voto' => 6]);
        $altra = Cattedra::where('classe_id', $this->classe->id)->whereNotIn('docente_id', Cattedra::where(['classe_id' => $this->classe->id, 'materia_id' => $this->materia->id])->select('docente_id'))
            ->when($this->classe->coordinatore_id, fn ($q, $id) => $q->where('docente_id', '!=', $id))->first()->docente;
        $this->actingAs($altra->user)->get('/recuperi/in-corso')->assertOk()->assertDontSee($this->url);
        $this->get($this->url)->assertForbidden();
        $this->put($this->url, $dati)->assertForbidden();
        foreach (['studente1', 'genitore13'] as $chi) {
            $this->come($chi);
            $this->get('/recuperi/in-corso')->assertForbidden();
            $this->put($this->url, $dati)->assertForbidden();
        }
        $this->come('segreteria');
        $this->get('/recuperi/in-corso')->assertOk()->assertSee($this->url);
        $this->get($this->url)->assertOk()->assertDontSee('Salva i recuperi');
        $this->put($this->url, $dati)->assertForbidden();
        $this->assertSame(0, InCorso::count());
        $this->come('vicedirigente');
        $this->get($this->url)->assertOk();
        $this->put($this->url, $dati)->assertSessionHasNoErrors();
        $this->assertSame(1, InCorso::count());
    }

    public function test_solo_insufficienze_di_scrutini_chiusi_e_mai_dopo_il_finale(): void
    {
        $altro = ScrutinioVoto::firstWhere(['scrutinio_id' => $this->s->id, 'alunno_id' => 14, 'materia_id' => $this->materia->id]);
        $this->docente()->put($this->url, ['righe' => [$altro->id => ['voto' => 9]]])->assertSessionHasNoErrors();
        $this->assertSame(0, InCorso::count());
        $this->s->update(['stato' => 'aperto', 'chiuso_il' => null]);
        $this->get($this->url)->assertForbidden();
        $this->s->update(['stato' => 'chiuso', 'chiuso_il' => now()]);
        Scrutinio::updateOrCreate(['classe_id' => $this->classe->id, 'periodo_id' => anno_corrente()->periodi->firstWhere('finale', true)->id], ['stato' => 'chiuso', 'chiuso_il' => now()]);
        $this->get($this->url)->assertOk()->assertSee('non si possono modificare');
        $this->put($this->url, $this->riga(['voto' => 6]))->assertStatus(422);
    }

    public function test_la_famiglia_vede_l_esito_solo_a_scrutinio_pubblicato(): void
    {
        InCorso::create(['scrutinio_voto_id' => $this->voto->id, 'data' => today(), 'prova' => 'orale', 'voto' => 7, 'nota' => 'Appunto riservato']);
        $this->s->update(['pubblicato_il' => null]);
        $this->come('genitore13');
        $this->get('/famiglia/13/scrutini')->assertOk()->assertDontSee('Recuperi in corso d');
        $this->s->update(['pubblicato_il' => now()]);
        $this->get('/famiglia/13/scrutini')->assertOk()->assertSee('Recuperi in corso d')->assertSee('Recuperata')->assertDontSee('Appunto riservato');
        $this->get('/famiglia/14/scrutini')->assertForbidden();
        InCorso::query()->delete();
        $this->get('/famiglia/13/scrutini')->assertSee('Da verificare');
        // Chi non ha insufficienze non trova il riquadro.
        $this->voto->update(['definitivo' => 7]);
        $this->get('/famiglia/13/scrutini')->assertOk()->assertDontSee('Recuperi in corso d');
    }
}
