<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\Classe;
use App\Models\CreditoPrecedente;
use App\Models\EventoPresenza;
use App\Models\PeriodoEstero;
use App\Models\Scrutinio;
use App\Models\ScrutinioEsito;
use App\Services\CreditiTriennio;
use App\Services\Frequenza;
use App\Services\GestoreScrutinio;
use App\Services\Pagella;
use Tests\TestCase;

/** Credito degli anni passati e studenti che frequentano all'estero. */
class TriennioTest extends TestCase
{
    private function quinta(): Classe
    {
        return Classe::correnti()->where('ordine', 'secondo_grado')->where('anno', 5)->firstOrFail();
    }

    public function test_credito_dagli_scrutini_passati_e_a_mano(): void
    {
        $quinta = $this->quinta();
        [$a, $b] = $quinta->alunniIl()->take(2)->all();
        // Il terzo anno risulta da uno scrutinio chiuso in questa scuola, il quarto no.
        $vecchio = AnnoScolastico::create(['nome' => '2024/2025', 'inizio' => '2024-09-12', 'fine' => '2025-06-08', 'corrente' => false]);
        $periodo = $vecchio->periodi()->create(['nome' => 'Secondo', 'inizio' => '2025-02-01', 'fine' => '2025-06-08', 'finale' => true]);
        $terza = $quinta->replicate(['aula_id', 'precedente_id'])->fill(['anno' => 3, 'anno_scolastico_id' => $vecchio->id]);
        $terza->save();
        $s = Scrutinio::create(['classe_id' => $terza->id, 'periodo_id' => $periodo->id, 'stato' => 'chiuso']);
        ScrutinioEsito::create(['scrutinio_id' => $s->id, 'alunno_id' => $a->id, 'esito' => 'ammesso', 'credito' => 9]);

        $this->come('dirigente');
        $this->get("/studenti/{$a->id}")->assertOk()->assertSee('dallo scrutinio finale')->assertSee('Quarto anno');
        $this->put("/studenti/{$a->id}/crediti", ['credito' => [4 => 14]])->assertSessionHasErrors('credito.4');
        // Un anno già scrutinato non si riscrive.
        $this->put("/studenti/{$a->id}/crediti", ['credito' => [3 => 12, 4 => 10]])->assertSessionHasNoErrors();
        $this->assertSame([4 => 10], CreditoPrecedente::where('alunno_id', $a->id)->pluck('credito', 'anno_corso')->all());

        $finale = app(GestoreScrutinio::class)->apri($quinta, anno_corrente()->periodi->firstWhere('finale', true));
        foreach ([$a, $b] as $x) {
            ScrutinioEsito::create(['scrutinio_id' => $finale->id, 'alunno_id' => $x->id, 'comportamento' => 9, 'esito' => 'ammesso_esame', 'credito' => 12]);
        }
        $r = app(CreditiTriennio::class)->riepilogo($quinta, collect([$a, $b]), $finale->esiti->keyBy('alunno_id'));
        $this->assertSame('terzo anno 9, quarto anno 10, totale 31 su 40', CreditiTriennio::testo($r[$a->id]));
        $this->assertSame([[3, 4], null], [$r[$b->id]['mancano'], $r[$b->id]['totale']]);
        $this->get("/scrutini/{$finale->id}")->assertOk()->assertSee('Crediti degli anni passati da inserire')->assertSee('>31<', false);
        $this->get("/scrutini/{$finale->id}/alunni/{$a->id}")->assertOk()->assertSee('totale 31 su 40');
        $this->assertStringContainsString('totale 31 su 40', app(GestoreScrutinio::class)->crediti($finale)->join(' '));
        foreach (['tabellone', 'verbale'] as $d) {
            $this->get("/scrutini/{$finale->id}/stampa/$d")->assertOk();
        }
        $this->get("/scrutini/{$finale->id}/pagella/{$a->id}")->assertOk();
        $html = view('pdf.pagella', app(Pagella::class)->dati($finale->fresh(), collect([$a])))->render();
        $this->assertStringContainsString('Totale: <em>31</em>', $html);

        // Un docente qualsiasi non scrive i crediti e, a scrutinio chiuso, nemmeno la segreteria.
        $finale->update(['stato' => 'chiuso']);
        $this->come('segreteria');
        $this->put("/studenti/{$a->id}/crediti", ['credito' => [4 => 11]])->assertStatus(422);
        $this->come('docente.arte');
        $this->put("/studenti/{$a->id}/crediti", ['credito' => [4 => 11]])->assertForbidden();
    }

    public function test_chi_studia_all_estero_non_ha_assenze_ne_voti_da_dare(): void
    {
        $classe = Classe::correnti()->where('ordine', 'secondo_grado')->where('anno', 3)->firstOrFail();
        $a = $classe->alunniIl()->first();
        EventoPresenza::where('alunno_id', $a->id)->delete();
        EventoPresenza::create(['alunno_id' => $a->id, 'classe_id' => $classe->id, 'data' => '2026-12-09', 'tipo' => 'assenza', 'registrata_da' => 1]);
        $this->assertGreaterThan(0, app(Frequenza::class)->alunno($a, $classe)['ore']);
        $this->come('segreteria');
        $dati = ['dal' => '2026-09-14', 'al' => '2027-06-30', 'destinazione' => 'Irlanda'];
        $this->post("/studenti/{$a->id}/estero", $dati)->assertSessionHasNoErrors();
        $this->post("/studenti/{$a->id}/estero", $dati)->assertSessionHasErrors('dal');
        $this->get("/studenti/{$a->id}")->assertOk()->assertSee('Irlanda');
        $this->assertSame(0, app(Frequenza::class)->alunno($a, $classe)['ore']);

        $this->come('dirigente');
        $this->get("/registro/{$classe->id}")->assertOk()->assertSee('Studia all\'estero', false);
        $this->post("/registro/{$classe->id}/presenza", ['data' => '2026-12-10', 'alunni' => [$a->id], 'stato' => 'assente'])->assertSessionHasErrors();

        $g = app(GestoreScrutinio::class);
        $s = $g->apri($classe, anno_corrente()->periodi->firstWhere('finale', false));
        $this->assertStringNotContainsString($a->nominativo, implode("\n", $g->problemi($s)));
        $finale = $g->apri($classe, anno_corrente()->periodi->firstWhere('finale', true));
        $this->assertStringContainsString($a->nominativo.':', implode("\n", $g->problemi($finale)));
        $this->assertSame('estero', $g->suggerisci($finale, Alunno::find($a->id), collect(), null, ['percentuale' => 0])[0]);
        $this->get("/scrutini/{$finale->id}/alunni/{$a->id}")->assertOk()->assertSee('Irlanda');
        $this->put("/scrutini/{$finale->id}/alunni/{$a->id}", ['esito' => 'estero'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString($a->nominativo, implode("\n", $g->problemi($finale)));
        $this->get("/scrutini/{$finale->id}/pagella/{$a->id}")->assertOk();

        $this->come('docente.arte');
        $this->delete("/studenti/{$a->id}/estero/".PeriodoEstero::first()->id)->assertForbidden();
        $this->come('segreteria');
        $this->delete("/studenti/{$a->id}/estero/".PeriodoEstero::first()->id)->assertSessionHasNoErrors();
        $this->assertGreaterThan(0, app(Frequenza::class)->alunno($a, $classe)['ore']);
    }
}
