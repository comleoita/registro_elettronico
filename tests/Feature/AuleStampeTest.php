<?php

namespace Tests\Feature;

use App\Models\Aula;
use App\Models\Aule\Edificio;
use App\Models\Classe;
use App\Services\Aule\Catasto;
use Illuminate\Support\Facades\View;
use Tests\SenzaDisegno;
use Tests\TestCase;

class AuleStampeTest extends TestCase
{
    use SenzaDisegno;

    protected function setUp(): void
    {
        parent::setUp();
        $this->togliDisegno();
    }

    /** Testo di una stampa, senza passare dal PDF. */
    private function testo(string $rotta, array $dati = []): string
    {
        $testo = '';
        View::composer('pdf.aule.*', function ($v) use (&$testo) {
            $testo = json_encode($v->getData()['pagine'] ?? null) ? implode('', collect($v->getData()['pagine'] ?? [])->map(fn ($p) => base64_decode(substr($p['immagine'], 26)))->all()) : '';
        });
        $this->get(route($rotta, $dati))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        return $testo;
    }

    public function test_le_piante_mostrano_le_classi_e_citano_la_fonte(): void
    {
        $c = Classe::correnti()->first();
        $aula = Aula::where('tipo', 'aula')->first();
        $c->update(['aula_id' => $aula->id]);
        $e = Edificio::create(['nome' => 'Prova', 'mappa' => ['file' => 'x', 'lato' => 100]]);
        foreach ([0, 1] as $l) {
            $e->piani()->create(['livello' => $l, 'nome' => "Livello $l"])->spazi()->create(['tipo' => 'aula', 'aula_id' => $l ? null : $aula->id, 'punti' => [[-5, -5], [3, -5], [3, 1], [-5, 1]]]);
        }
        $this->come('segreteria');
        $this->get(route('aule.stampe'))->assertOk()->assertSee('Livello 1')->assertSee('evacuazione');
        foreach (['a4', 'a3'] as $formato) {
            $svg = $this->testo('aule.stampe.piante', ['formato' => $formato]);
            $this->assertStringContainsString($c->nome, $svg);
            $this->assertStringContainsString($aula->nome, $svg);
            $this->assertStringNotContainsString('-5', $svg);
            // Il disegno riempie il foglio: il motore dei PDF non lo ingrandisce da solo.
            preg_match('/viewBox="0 0 (\S+) (\S+)" width="(\S+)" height="(\S+)"/', $svg, $m);
            $this->assertSame([$m[1], $m[2]], [$m[3], $m[4]]);
            $this->assertGreaterThan(500, (float) $m[1]);
            $this->get(route('aule.stampe.elenco', ['formato' => $formato]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
        $pagina = view('pdf.aule.piante', ['pagine' => [['piano' => $e->piani()->with('edificio')->first(), 'immagine' => '', 'w' => 1, 'h' => 1]]])->render();
        $this->assertStringContainsString('Non sostituisce le planimetrie di evacuazione', $pagina);
        $this->assertStringContainsString(Catasto::FONTE, $pagina);
        $this->assertStringContainsString($c->nome, view('pdf.aule.elenco', ['classi' => Classe::correnti()->get(), 'grande' => false, 'conPiano' => true])->render());
        $this->get(route('aule.stampe.piante', ['formato' => 'a0']))->assertSessionHasErrors();
    }

    public function test_senza_disegno_resta_l_elenco_e_le_stampe_sono_della_segreteria(): void
    {
        $this->come('segreteria');
        $this->get(route('aule.stampe'))->assertOk()->assertSee('disegno della scuola');
        $this->get(route('aule.stampe.piante'))->assertNotFound();
        $this->get(route('aule.stampe.elenco'))->assertOk();
        $this->come('docente.italiano');
        $this->get(route('aule.stampe.elenco'))->assertForbidden();
    }
}
