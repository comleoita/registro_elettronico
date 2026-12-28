<?php

namespace Tests\Feature;

use App\Models\Aula;
use App\Models\Aule\Edificio;
use App\Services\Aule\Capienza;
use Tests\SenzaDisegno;
use Tests\TestCase;

class AuleCapienzaTest extends TestCase
{
    use SenzaDisegno;

    protected function setUp(): void
    {
        parent::setUp();
        $this->togliDisegno();
    }

    private function disegna(Aula $a, float $w, float $h, int $livello = 0, array $porte = [], array $altri = []): Aula
    {
        $piano = Edificio::firstOrCreate(['nome' => 'Prova'])->piani()->firstOrCreate(['livello' => $livello], ['nome' => "Piano $livello"]);
        $piano->spazi()->create(['tipo' => $a->tipo, 'aula_id' => $a->id, 'punti' => [[0, 0], [$w, 0], [$w, $h], [0, $h]], 'porte' => $porte]);
        foreach ($altri as $tipo) {
            $piano->spazi()->create(['tipo' => $tipo, 'punti' => [[0, 0], [2, 0], [2, 2], [0, 2]]]);
        }

        return $a->fresh();
    }

    private function aula(string $tipo = 'aula'): Aula
    {
        return Aula::create(['nome' => uniqid('Prova '), 'tipo' => $tipo]);
    }

    public function test_la_proposta_segue_superficie_persone_e_porte(): void
    {
        $c = app(Capienza::class);
        Capienza::salvaRegole(['mq' => 1.96] + Capienza::regole());
        $this->assertNull($c->proposta($this->aula()));
        $this->assertSame(20, $c->proposta($this->disegna($this->aula(), 8, 5))['posti']); // 40 / 1,96
        $this->assertSame(25, $c->proposta($this->disegna($this->aula(), 10, 8))['posti']); // 26 persone con il docente
        $verso = fn (bool $esodo) => [['x' => 0, 'y' => 0, 'l' => 1.2, 'esodo' => $esodo]];
        $this->assertSame(24, $c->proposta($this->disegna($this->aula(), 10, 8, 0, $verso(false)))['posti']);
        $this->assertSame(25, $c->proposta($this->disegna($this->aula(), 10, 8, 0, $verso(true)))['posti']);
        $this->assertSame(80, $c->proposta($this->disegna($this->aula('palestra'), 20, 10))['posti']);
        $this->assertNull($c->proposta($this->disegna($this->aula('altro'), 20, 10)));
    }

    public function test_oltre_26_persone_serve_la_dichiarazione(): void
    {
        $this->come('dirigente');
        $dati = ['mq' => 1.8, 'persone' => 30, 'adulti' => 1];
        $this->put(route('aule.capienza.regole'), $dati)->assertSessionHasErrors('persone');
        $this->put(route('aule.capienza.regole'), $dati + ['dichiarazione' => 1])->assertSessionHasNoErrors();
        $this->assertSame(29, app(Capienza::class)->proposta($this->disegna($this->aula(), 10, 8))['posti']);
        $this->come('segreteria');
        $this->put(route('aule.capienza.regole'), $dati)->assertForbidden();
    }

    public function test_la_scuola_conferma_la_capienza(): void
    {
        $a = $this->disegna($this->aula(), 8, 5);
        $b = $this->aula();
        $this->come('segreteria');
        $this->get(route('aule.capienza'))->assertOk()->assertSee($a->nome)->assertSee('40 m²');
        $this->put(route('aule.capienza.salva'), ['posti' => [$a->id => 22, $b->id => ''], 'accessibile' => [$a->id => '', $b->id => '0']])->assertSessionHasNoErrors();
        $this->assertSame(22, $a->fresh()->posti);
        $this->assertSame('2026-12-10', $a->fresh()->capienza_confermata_il->format('Y-m-d'));
        $this->assertNull($b->fresh()->capienza_confermata_il);
        $this->assertFalse($b->fresh()->accessibile);
        $this->put(route('aule.capienza.salva'), ['posti' => [$a->id => 0]])->assertSessionHasErrors();
        $this->post(route('aule.capienza.crea'), ['nome' => 'Aula in più', 'tipo' => 'aula'])->assertSessionHasNoErrors();
        $this->come('docente.italiano');
        $this->get(route('aule.capienza'))->assertForbidden();
    }

    public function test_l_accesso_senza_scale_si_ricava_dal_disegno(): void
    {
        $this->assertNull($this->aula()->raggiungibile());
        $this->assertTrue($this->disegna($this->aula(), 5, 5, 0)->raggiungibile());
        $sopra = $this->disegna($this->aula(), 5, 5, 1);
        $this->assertFalse($sopra->raggiungibile());
        $sopra->spazio->piano->spazi()->create(['tipo' => 'ascensore', 'punti' => [[0, 0], [2, 0], [2, 2]]]);
        $this->assertTrue($sopra->fresh()->raggiungibile());
        $sopra->update(['accessibile' => false]);
        $this->assertFalse($sopra->fresh()->raggiungibile());
    }
}
