<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\Avviso;
use App\Models\Classe;
use App\Models\LetturaScrutinio;
use App\Models\Materia;
use App\Models\Pagellina;
use App\Models\Periodo;
use App\Models\Scrutinio;
use App\Models\Voto;
use Tests\TestCase;

/** Pagelline, comunicazioni dei recuperi e conferme di lettura di genitori e studenti. */
class PagellineTest extends TestCase
{
    private Classe $classe;

    private Alunno $alunno;

    protected function setUp(): void
    {
        parent::setUp();
        $this->alunno = Alunno::find(1);
        $this->classe = $this->alunno->classe;
    }

    private function scrutinio(bool $carenze = true): Scrutinio
    {
        $s = Scrutinio::updateOrCreate(['classe_id' => $this->classe->id, 'periodo_id' => Periodo::per('2026-12-10')->id], ['stato' => 'chiuso', 'data' => '2026-12-10', 'chiuso_il' => now(), 'pubblicato_il' => null]);
        $m = $this->classe->materie()->first(fn (Materia $m) => ! $m->aGiudizio() && $m->tipo !== 'civica');
        $s->voti()->updateOrCreate(['alunno_id' => 1, 'materia_id' => $m->id], ['definitivo' => $carenze ? 4 : 8, 'carenze' => 'Le frazioni', 'recupero' => 'studio']);

        return $s;
    }

    private function conferma(string $tipo, int $id, int $alunno = 1)
    {
        return $this->post("/famiglia/$alunno/scrutini/conferma", ['tipo' => $tipo, 'id' => $id]);
    }

    private function pubblicata(): Pagellina
    {
        $this->come('dirigente');
        $this->post('/pagelline', ['titolo' => 'Pagellina', 'al' => '2026-12-10', 'classi' => [$this->classe->id]])->assertSessionHasNoErrors()->assertRedirect();
        $p = Pagellina::latest('id')->first();
        $this->put("/pagelline/{$p->id}", ['titolo' => 'Pagellina', 'al' => '2026-12-10', 'testo' => 'Cari genitori', 'note' => [1 => 'Deve studiare di più'], 'azione' => 'pubblica'])->assertSessionHasNoErrors();

        return $p->fresh();
    }

    public function test_pagella_e_recuperi_compaiono_solo_dopo_la_pubblicazione_e_si_confermano_per_persona(): void
    {
        $s = $this->scrutinio();
        $this->come('genitore1');
        $this->get('/famiglia/1/scrutini')->assertOk()->assertSee('Nessun documento pubblicato');
        $this->get("/scrutini/{$s->id}/recuperi/1")->assertForbidden();
        $this->conferma('pagella', $s->id)->assertNotFound();

        $this->come('dirigente');
        $this->post("/scrutini/{$s->id}/pubblica")->assertSessionHasNoErrors();
        $this->assertTrue(Avviso::where('evento', 'scrutinio')->where('url', '/famiglia/1/scrutini')->exists());

        $this->come('genitore1');
        $this->get('/')->assertSee('da leggere e confermare');
        $this->get('/famiglia/1/scrutini')->assertSee('Comunicazione dei recuperi')->assertSee('Confermo di aver letto');
        $this->conferma('recuperi', $s->id)->assertSessionHasErrors('documento');
        $this->get("/scrutini/{$s->id}/recuperi/1")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get("/scrutini/{$s->id}/pagella/1")->assertOk();
        $this->conferma('recuperi', $s->id)->assertSessionHasNoErrors();
        $this->conferma('pagella', $s->id)->assertSessionHasNoErrors();
        $this->get('/famiglia/1/scrutini')->assertSee('Lettura confermata il')->assertDontSee('Confermo di aver letto');
        $this->get('/')->assertDontSee('da leggere e confermare');

        // La conferma del genitore non vale per lo studente.
        $this->come('studente1');
        $this->get('/famiglia/1/scrutini')->assertSee('Confermo di aver letto');
        $this->get("/scrutini/{$s->id}/recuperi/2")->assertForbidden();
        $this->assertSame(2, LetturaScrutinio::whereNotNull('confermata_il')->count());

        // La scuola vede chi ha letto e lo esporta; aprire il PDF da scuola non conta come lettura.
        $this->come('segreteria');
        $this->get("/scrutini/{$s->id}/recuperi/1")->assertOk();
        $this->get("/scrutini/{$s->id}/letture")->assertOk()->assertSee('hanno confermato la lettura')->assertSee('10/12/2026 10:00');
        $this->get("/scrutini/{$s->id}/letture/esporta/csv")->assertOk();
        $this->post("/scrutini/{$s->id}/letture/sollecita")->assertSessionHasNoErrors();
        $this->assertSame(2, LetturaScrutinio::count());
        $this->come('genitore1');
        $this->get("/scrutini/{$s->id}/letture")->assertForbidden();
    }

    public function test_senza_insufficienze_non_c_e_la_comunicazione_e_ripubblicando_si_conferma_di_nuovo(): void
    {
        $s = $this->scrutinio(false);
        $s->voti()->where('alunno_id', 1)->update(['definitivo' => 8]);
        $s->update(['pubblicato_il' => now()]);
        $this->come('genitore1');
        $this->get('/famiglia/1/scrutini')->assertSee('Pagella - ')->assertDontSee('Comunicazione dei recuperi');
        $this->get("/scrutini/{$s->id}/recuperi/1")->assertNotFound();
        $this->get("/scrutini/{$s->id}/pagella/1");
        $this->conferma('pagella', $s->id)->assertSessionHasNoErrors();
        $s->update(['pubblicato_il' => now()->addHour()]);
        $this->get('/famiglia/1/scrutini')->assertSee('Confermo di aver letto');
        $this->conferma('pagella', $s->id)->assertSessionHasErrors('documento');
    }

    public function test_pagellina_dalla_bozza_alla_conferma(): void
    {
        $p = $this->pubblicata();
        $this->assertNotNull($p->pubblicata_il);
        $riga = $p->studenti()->firstWhere('alunno_id', 1);
        $this->assertSame('Deve studiare di più', $riga->nota);
        $this->assertNotEmpty($riga->dati['materie']);
        // Un voto aggiunto dopo non cambia ciò che la famiglia ha ricevuto.
        $prima = $riga->dati;
        Voto::where('alunno_id', 1)->delete();
        $this->assertSame($prima, $riga->fresh()->dati);
        $this->get("/pagelline/{$p->id}")->assertOk()->assertSee('Chi ha letto');
        $this->get("/pagelline/{$p->id}/pdf")->assertOk();
        $this->put("/pagelline/{$p->id}", ['titolo' => 'Altro', 'al' => '2026-12-10'])->assertStatus(422);

        $this->come('genitore1');
        $this->get('/famiglia/1/scrutini')->assertSee('Pagellina - ')->assertDontSee('Deve studiare');
        $this->get("/pagelline/{$p->id}/studenti/1")->assertOk();
        $this->get("/pagelline/{$p->id}/studenti/2")->assertForbidden();
        $this->conferma('pagellina', $p->id)->assertSessionHasNoErrors();
        $this->conferma('pagellina', $p->id, 2)->assertForbidden();
        foreach (['/pagelline', "/pagelline/{$p->id}", "/pagelline/{$p->id}/pdf"] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->come('dirigente');
        $this->post("/pagelline/{$p->id}/ritira")->assertSessionHasNoErrors();
        $this->delete("/pagelline/{$p->id}")->assertStatus(422);
        $this->come('genitore1');
        $this->get("/pagelline/{$p->id}/studenti/1")->assertForbidden();
        $this->get('/famiglia/1/scrutini')->assertDontSee('Pagellina - ');
    }

    public function test_la_prepara_solo_il_coordinatore_della_classe_o_la_dirigenza(): void
    {
        $dati = ['titolo' => 'Pagellina', 'al' => '2026-12-10', 'classi' => [$this->classe->id]];
        foreach (['studente1', 'genitore1', 'segreteria', 'docente.scienze'] as $chi) {
            $this->come($chi);
            $this->get('/pagelline')->assertForbidden();
            $this->post('/pagelline', $dati)->assertForbidden();
        }
        $c = $this->classe->coordinatore ?? $this->classe->cattedre()->first()->docente;
        $this->classe->update(['coordinatore_id' => $c->id]);
        $this->come($c->user->username);
        $this->post('/pagelline', ['al' => '2026-12-11'] + $dati)->assertSessionHasErrors('al');
        $this->post('/pagelline', $dati)->assertSessionHasNoErrors();
        $p = Pagellina::sole();
        $this->get("/pagelline/{$p->id}")->assertOk()->assertSee('Salva e pubblica alle famiglie');
        $this->post('/pagelline/pubblica')->assertForbidden();
        $altra = Classe::correnti()->where('id', '!=', $this->classe->id)->where(fn ($q) => $q->whereNull('coordinatore_id')->orWhere('coordinatore_id', '!=', $c->id))->first();
        $this->post('/pagelline', ['classi' => [$altra->id]] + $dati)->assertForbidden();
        $this->come('dirigente');
        $this->post('/pagelline/pubblica')->assertSessionHasNoErrors();
        $this->assertNotNull($p->fresh()->pubblicata_il);
        $this->post("/pagelline/{$p->id}/sollecita")->assertSessionHasNoErrors();
        $this->post("/pagelline/{$p->id}/ritira");
        $this->delete("/pagelline/{$p->id}")->assertRedirect('/pagelline');
    }
}
