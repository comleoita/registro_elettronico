<?php

namespace Tests\Feature;

use App\Models\Avviso;
use App\Models\Classe;
use App\Models\Scrutinio;
use Illuminate\Support\Collection;
use Tests\TestCase;

/** Pubblicazione degli scrutini di più classi insieme. */
class PubblicazioneScrutiniTest extends TestCase
{
    private function scrutini(): Collection
    {
        $p = anno_corrente()->periodi[0];

        return Classe::correnti()->take(6)->get()->map(fn ($c) => Scrutinio::updateOrCreate(['classe_id' => $c->id, 'periodo_id' => $p->id], ['stato' => 'chiuso', 'chiuso_il' => now(), 'pubblicato_il' => null]));
    }

    public function test_solo_segreteria_e_dirigenza(): void
    {
        $s = $this->scrutini()->first();
        foreach (['docente.matematica', 'studente1', 'genitore1'] as $chi) {
            $this->come($chi);
            $this->get('/scrutini/pubblicazione')->assertForbidden();
            $this->post('/scrutini/pubblicazione', ['azione' => 'pubblica', 'scrutini' => [$s->id]])->assertForbidden();
            $this->post("/scrutini/{$s->id}/pubblica")->assertForbidden();
        }
        $this->assertNull($s->fresh()->pubblicato_il);
        foreach (['dirigente', 'segreteria'] as $chi) {
            $this->come($chi);
            $this->get('/scrutini')->assertOk()->assertSee('/scrutini/pubblicazione');
            $this->get('/scrutini/pubblicazione')->assertOk()->assertSee('Pubblica alle famiglie');
        }
        // La segreteria pubblica, ma non riapre.
        $this->post("/scrutini/{$s->id}/pubblica")->assertSessionHasNoErrors();
        $this->assertNotNull($s->fresh()->pubblicato_il);
        $this->post("/scrutini/{$s->id}/riapri")->assertForbidden();
    }

    public function test_filtra_pubblica_e_nasconde(): void
    {
        $tutti = $this->scrutini();
        $aperto = $tutti->pop();
        $aperto->update(['stato' => 'aperto', 'chiuso_il' => null]);
        $anno = $tutti->first()->classe->anno;
        [$suoi, $altri] = $tutti->partition(fn ($s) => $s->classe->anno === $anno);
        $casella = fn ($s) => 'name="scrutini[]" value="'.$s->id.'"';

        $this->come('segreteria');
        $r = $this->get("/scrutini/pubblicazione?periodo={$aperto->periodo_id}&anno=$anno")->assertOk();
        $suoi->each(fn ($s) => $r->assertSee($casella($s), false));
        $altri->push($aperto)->each(fn ($s) => $r->assertDontSee($casella($s), false));
        $this->get("/scrutini/pubblicazione?periodo={$aperto->periodo_id}&stato=aperti")->assertOk()->assertSee('Da chiudere prima di pubblicare')->assertDontSee('name="scrutini[]"', false);

        $this->post('/scrutini/pubblicazione', ['azione' => 'pubblica'])->assertSessionHasErrors('scrutini');
        $prima = Avviso::where('evento', 'scrutinio')->count();
        $invio = ['azione' => 'pubblica', 'scrutini' => [$suoi->first()->id, $aperto->id]];
        $this->post('/scrutini/pubblicazione', $invio)->assertSessionHas('ok', fn ($t) => str_contains($t, 'Classi pubblicate: 1.') && str_contains($t, 'Saltate: 1'));
        $this->assertNotNull($suoi->first()->fresh()->pubblicato_il);
        $this->assertNull($aperto->fresh()->pubblicato_il);
        $dopo = Avviso::where('evento', 'scrutinio')->count();
        $this->assertGreaterThan($prima, $dopo);

        // Ripetere l'invio non pubblica di nuovo e non manda altri avvisi.
        $this->post('/scrutini/pubblicazione', $invio);
        $this->assertSame($dopo, Avviso::where('evento', 'scrutinio')->count());

        $this->get("/scrutini/pubblicazione?periodo={$aperto->periodo_id}&stato=pubblicati")->assertSee($casella($suoi->first()), false)->assertSee('Nascondi alle famiglie');
        $this->post('/scrutini/pubblicazione', ['azione' => 'nascondi', 'scrutini' => [$suoi->first()->id]])->assertSessionHas('ok');
        $this->assertNull($suoi->first()->fresh()->pubblicato_il);
        $this->assertSame($dopo, Avviso::where('evento', 'scrutinio')->count());
    }
}
