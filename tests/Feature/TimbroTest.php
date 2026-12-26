<?php

namespace Tests\Feature;

use App\Models\Impostazione;
use App\Services\Contrassegno;
use App\Services\Protocollo;
use App\Services\Segnatura;
use Barryvdh\DomPDF\Facade\Pdf;
use Tests\TestCase;

class TimbroTest extends TestCase
{
    private function registra(array $o = [])
    {
        return app(Protocollo::class)->registra('interno', 'Atto di prova', [['nome' => 'atto.pdf', 'contenuto' => Pdf::loadHTML('<p>Atto</p>')->output(), 'mime' => 'application/pdf']], $o);
    }

    public function test_scelte_del_timbro_e_prova(): void
    {
        $dati = ['posizione' => 'alto-destra', 'corpo' => '10', 'colore' => '#0000aa', 'distanza' => '6', 'pagine' => 'tutte', 'cornice' => '1', 'contrassegno' => '1'];
        $this->come('segreteria');
        $this->put('/protocollo/impostazioni/timbro', $dati)->assertForbidden();
        $this->come('dirigente');
        $this->get('/protocollo/impostazioni/timbro')->assertOk();
        $this->put('/protocollo/impostazioni/timbro', ['colore' => 'rosso'] + $dati)->assertSessionHasErrors('colore');
        $this->put('/protocollo/impostazioni/timbro', $dati)->assertSessionHasNoErrors();
        $this->assertSame('alto-destra', Segnatura::timbro()['posizione']);
        $this->assertStringStartsWith('%PDF', $this->post('/protocollo/impostazioni/timbro/prova', $dati)->assertOk()->getContent());
    }

    public function test_contrassegno_e_verifica_pubblica(): void
    {
        Impostazione::scrivi('protocollo_contrassegno', '1');
        $c = app(Contrassegno::class);
        $d = $this->registra()->documenti->first();
        $codici = $c->per($d)['codici'];
        $this->assertGreaterThan(3, count($codici));
        $this->assertSame($d->sha256, $c->leggi(implode("\n", array_reverse($codici)))['sha256']);
        $this->assertNull($c->leggi(implode("\n", array_slice($codici, 1))), 'Manca un codice');
        $this->assertNull($c->leggi(str_replace('.', '.A', implode("\n", $codici))), 'Codici alterati');
        $this->assertStringStartsWith('%PDF', app(Segnatura::class)->timbra($d));

        $codice = $c->codice($d);
        $this->get("/verifica/$codice")->assertOk()->assertSee('Atto di prova');
        $this->assertSame($d->contenuto(), $this->get("/verifica/$codice/originale")->assertOk()->getContent());
        $this->get('/verifica/'.$d->id.'-'.str_repeat('0', 20))->assertNotFound();
        $this->get("/verifica/$codice".'00')->assertNotFound();
    }

    public function test_un_atto_riservato_non_mostra_il_contenuto(): void
    {
        $codice = app(Contrassegno::class)->codice($this->registra(['riservata' => true])->documenti->first());
        $this->get("/verifica/$codice")->assertOk()->assertDontSee('Atto di prova')->assertSee('riservato');
        $this->get("/verifica/$codice/originale")->assertForbidden();
    }
}
