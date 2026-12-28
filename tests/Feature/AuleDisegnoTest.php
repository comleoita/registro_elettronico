<?php

namespace Tests\Feature;

use App\Models\Aula;
use App\Models\Aule\Edificio;
use App\Models\Aule\Spazio;
use App\Services\Aule\Catasto;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\SenzaDisegno;
use Tests\TestCase;

class AuleDisegnoTest extends TestCase
{
    use SenzaDisegno;

    protected function setUp(): void
    {
        parent::setUp();
        $this->togliDisegno();
    }

    private const QUADRATO = [[0, 0], [8, 0], [8, 6], [0, 6]];

    private function edificio(int $piani = 2): Edificio
    {
        $this->come('segreteria');
        $this->post(route('aule.disegno.edificio.crea'), ['nome' => 'Edificio di prova', 'piani' => $piani])->assertSessionHasNoErrors()->assertRedirect();

        return Edificio::firstWhere('nome', 'Edificio di prova');
    }

    private function spazio(array $altro = []): array
    {
        return $altro + ['id' => null, 'tipo' => 'aula', 'nome' => '', 'aula' => null, 'punti' => self::QUADRATO, 'porte' => [['x' => 4, 'y' => 6, 'l' => 1.2, 'esodo' => true]]];
    }

    public function test_un_piano_si_disegna_e_si_salva_con_le_aule_collegate(): void
    {
        $e = $this->edificio();
        $p = $e->piani()->first();
        $this->assertSame('Piano terra', $p->nome);
        $this->get(route('aule.disegno'))->assertOk()->assertSee('Edificio di prova');
        $this->get(route('aule.disegno.piano', $p))->assertOk();
        $url = route('aule.disegno.salva', $p);

        $r = $this->putJson($url, ['versione' => $p->versione, 'spazi' => [$this->spazio(['tipo' => 'perimetro']), $this->spazio(['nome' => 'Aulanuova', 'aula' => 'nuova'])]])->assertOk()->json();
        $aula = Aula::firstWhere('nome', 'Aulanuova');
        $this->assertSame($aula->id, $r['spazi'][1]['aula']);
        $this->assertEquals(48, Spazio::find($r['spazi'][1]['id'])->area);
        $this->get(route('aule.disegno'))->assertSee('Aulanuova');

        // Chi ha aperto la versione di prima non cancella il lavoro appena salvato.
        $this->putJson($url, ['versione' => $p->versione, 'spazi' => []])->assertUnprocessable();
        $this->assertSame(2, $p->spazi()->count());

        // Due spazi si scambiano l'aula senza fermarsi sul vincolo di unicità.
        $altra = Aula::create(['nome' => 'Seconda di prova', 'tipo' => 'aula']);
        $r = $this->putJson($url, ['versione' => $r['versione'], 'spazi' => [$r['spazi'][1], $this->spazio(['aula' => $altra->id])]])->assertOk()->json();
        [$a, $b] = $r['spazi'];
        $r = $this->putJson($url, ['versione' => $r['versione'], 'spazi' => [['aula' => $b['aula']] + $a, ['aula' => $a['aula']] + $b]])->assertOk()->json();
        $this->assertSame([$altra->id, $aula->id], array_column($r['spazi'], 'aula'));

        // Un'aula sta in un posto solo.
        $sopra = $e->piani()->get()->last();
        $this->putJson(route('aule.disegno.salva', $sopra), ['versione' => $sopra->versione, 'spazi' => [$this->spazio(['aula' => $aula->id])]])->assertUnprocessable()->assertJsonFragment(['aula' => ["Aulanuova è già disegnata in Edificio di prova, {$p->nome}."]]);
        $this->getJson(route('aule.disegno.copia', $p))->assertOk()->assertJsonPath('0.aula', null)->assertJsonPath('0.id', null);
        $this->delete(route('aule.disegno.edificio.elimina', $e));
        $this->assertModelExists($aula);
        $this->assertSame(0, Spazio::whereIn('id', array_column($r['spazi'], 'id'))->count());
    }

    public function test_i_dati_sbagliati_non_si_salvano(): void
    {
        $p = $this->edificio()->piani()->first();
        foreach ([['punti' => [[0, 0], [1, 1]]], ['punti' => [[0, 0], [1, 'x'], [2, 2]]], ['tipo' => 'segreto'], ['punti' => [[0, 0], [99999, 0], [2, 2]]], ['aula' => 'boh'], ['aula' => 999999], ['aula' => 'nuova', 'nome' => ' ']] as $male) {
            $this->putJson(route('aule.disegno.salva', $p), ['versione' => $p->versione, 'spazi' => [$this->spazio($male)]])->assertUnprocessable();
        }
        $this->assertSame(0, $p->spazi()->count());
    }

    public function test_solo_segreteria_e_dirigenza_disegnano(): void
    {
        $p = $this->edificio()->piani()->first();
        foreach (['docente.italiano', 'genitore1', 'studente1'] as $chi) {
            $this->come($chi);
            $this->get(route('aule.disegno'))->assertForbidden();
            $this->putJson(route('aule.disegno.salva', $p), [])->assertForbidden();
            $this->get(route('aule.disegno.catasto'))->assertForbidden();
        }
    }

    public function test_lo_sfondo_viene_solo_dal_catasto_e_si_scarica_una_volta(): void
    {
        Storage::fake();
        Http::preventStrayRequests();
        Http::fake(['wms.cartografia.agenziaentrate.gov.it/*' => function ($r) {
            ob_start();
            imagepng(imagecreatetruecolor((int) $r['WIDTH'], (int) $r['HEIGHT']));

            return Http::response(ob_get_clean(), 200, ['Content-Type' => 'image/png']);
        }]);
        $e = $this->edificio();
        $this->get(route('aule.disegno.mappa', [$e, 'dove' => '41,9028 12,4964']))->assertOk()->assertSee(Catasto::FONTE)->assertSee('292335');
        $this->get(route('aule.disegno.mappa', [$e, 'dove' => 'via Roma']))->assertOk()->assertSee('Non riconosco');
        Http::assertNothingSent();

        $zona = ['fuso' => 33, 'est' => 292335, 'nord' => 4642015, 'lato' => 200];
        $this->get(route('aule.disegno.catasto', $zona))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('aule.disegno.catasto', $zona));
        Http::assertSentCount(1);
        $this->post(route('aule.disegno.mappa.salva', $e), $zona)->assertSessionHasNoErrors();
        Http::assertSentCount(2);
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://wms.cartografia.agenziaentrate.gov.it/inspire/wms/ows01.php?'));
        $this->get(route('aule.disegno.sfondo', $e))->assertOk();
        $this->get(route('aule.disegno.piano', $e->piani()->first()))->assertOk()->assertSee(Catasto::FONTE);
        Http::assertSentCount(2);
        $this->get(route('aule.disegno.catasto', ['fuso' => 40] + $zona))->assertStatus(422);

        $this->delete(route('aule.disegno.mappa.togli', $e));
        $this->assertNull($e->fresh()->mappa);
        $this->assertSame([], Storage::allFiles());
    }

    public function test_se_il_catasto_non_risponde_si_disegna_lo_stesso(): void
    {
        Http::fake(['*' => Http::response('<ServiceException>no</ServiceException>', 200, ['Content-Type' => 'text/xml'])]);
        $e = $this->edificio();
        $zona = ['fuso' => 33, 'est' => 292335, 'nord' => 4642015, 'lato' => 200];
        $this->get(route('aule.disegno.catasto', $zona))->assertStatus(503);
        $this->from(route('aule.disegno'))->post(route('aule.disegno.mappa.salva', $e), $zona)->assertSessionHasErrors();
        $this->assertNull($e->fresh()->mappa);
        $this->get(route('aule.disegno.piano', $e->piani()->first()))->assertOk();
    }
}
