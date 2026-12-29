<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Periodo;
use App\Models\Scrutinio;
use App\Models\ScrutinioEsito;
use App\Models\ScrutinioVoto;
use App\Services\Pagella;
use Tests\TestCase;

/** Valutazione nella scuola primaria: O.M. 3/2025 e art. 3 del D.Lgs. 62/2017. */
class PrimariaTest extends TestCase
{
    private function scrutinio(): Scrutinio
    {
        Classe::whereKey(1)->update(['ordine' => 'primaria', 'anno' => 4]);
        $s = Scrutinio::firstOrCreate(['classe_id' => 1, 'periodo_id' => Periodo::where('finale', true)->value('id')]);
        $s->update(['stato' => 'aperto']);

        return $s->fresh();
    }

    public function test_giudizi_con_descrizione_e_nessuna_media(): void
    {
        $s = $this->scrutinio();
        $m = $s->classe->materie()->firstWhere('sigla', 'MAT');
        ScrutinioVoto::updateOrCreate(['scrutinio_id' => $s->id, 'alunno_id' => 1, 'materia_id' => $m->id], ['definitivo' => 9]);
        $this->come('dirigente');
        $this->get("/scrutini/{$s->id}/alunni/1")->assertOk()->assertSee('Distinto')->assertDontSee('Media con comportamento')->assertDontSee('6*');
        $this->get("/scrutini/{$s->id}")->assertOk()->assertDontSee('>Media<', false);
        $this->get("/scrutini/{$s->id}/stampa/tabellone")->assertOk();

        $alunni = $s->classe->alunni()->whereKey(1)->get();
        $html = view('pdf.pagella', app(Pagella::class)->dati($s, $alunni))->render();
        $this->assertStringContainsString('Documento di valutazione', $html);
        $this->assertStringContainsString("Allegato A dell'O.M. 9 gennaio 2025, n. 3", $html);
        $this->assertStringContainsString('riuscendo ad affrontare anche situazioni complesse e non proposte in precedenza', $html);
        $this->assertStringContainsStringIgnoringCase('distinto', $html);
        $this->assertStringNotContainsString('/decimi', $html);
        $this->assertStringNotContainsString('CREDITO SCOLASTICO', $html);
    }

    public function test_la_non_ammissione_vuole_unanimita_e_motivazione(): void
    {
        $s = $this->scrutinio();
        $this->come('dirigente');
        $url = "/scrutini/{$s->id}/alunni/1";
        $this->put($url, ['esito' => 'non_ammesso', 'votazione' => 'maggioranza', 'giudizio' => 'Motivo'])->assertSessionHasErrors();
        $this->put($url, ['esito' => 'non_ammesso', 'votazione' => 'unanimita'])->assertSessionHasErrors();
        $this->assertNotSame('non_ammesso', ScrutinioEsito::where(['scrutinio_id' => $s->id, 'alunno_id' => 1])->value('esito'));
        $this->put($url, ['esito' => 'non_ammesso', 'votazione' => 'unanimita', 'giudizio' => 'Motivo'])->assertSessionHasNoErrors();
        $this->assertSame('non_ammesso', ScrutinioEsito::where(['scrutinio_id' => $s->id, 'alunno_id' => 1])->value('esito'));
    }
}
