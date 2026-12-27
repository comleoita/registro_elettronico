<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\CertificazioneCompetenze;
use App\Models\Classe;
use App\Models\Periodo;
use App\Models\Scrutinio;
use App\Models\ScrutinioVoto;
use App\Services\Competenze;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CompetenzeTest extends TestCase
{
    private function scrutinio(string $ordine = 'secondo_grado', int $anno = 2): Scrutinio
    {
        Classe::whereKey(1)->update(['ordine' => $ordine, 'anno' => $anno]);
        $this->come('docente.italiano');
        $this->get('/competenze/1')->assertRedirect('/competenze'); // Finché lo scrutinio finale non è aperto.
        Scrutinio::create(['classe_id' => 1, 'periodo_id' => Periodo::where('finale', true)->value('id')]);
        $this->get('/competenze/1')->assertRedirect();

        return Scrutinio::where('classe_id', 1)->where('periodo_id', Periodo::where('finale', true)->value('id'))->firstOrFail();
    }

    private function completi(string $modello): array
    {
        $righe = Competenze::righe($modello);

        return ['livelli' => array_fill_keys(array_keys($righe), 'B'), 'lingue' => array_map(fn () => 'Inglese', array_filter($righe, fn ($r) => isset($r['lingua'])))];
    }

    /** @return array<string, array{string, int, ?string}> */
    public static function classi(): array
    {
        return ['quinta primaria' => ['primaria', 5, 'primaria'], 'quarta primaria' => ['primaria', 4, null], 'terza media' => ['primo_grado', 3, 'primo_ciclo'], 'seconda media' => ['primo_grado', 2, null], 'biennio' => ['secondo_grado', 2, 'obbligo'], 'prima superiore a richiesta' => ['secondo_grado', 1, 'obbligo'], 'terza superiore' => ['secondo_grado', 3, null], 'infanzia' => ['infanzia', 3, null]];
    }

    #[DataProvider('classi')]
    public function test_modello_per_classe(string $ordine, int $anno, ?string $atteso): void
    {
        $c = Classe::find(1)->forceFill(['ordine' => $ordine, 'anno' => $anno]);
        $this->assertSame($atteso, Competenze::modello($c));
    }

    public function test_dalla_proposta_al_rilascio(): void
    {
        $s = $this->scrutinio();
        $materie = $s->classe->materie()->keyBy('sigla');
        foreach (['ITA' => 9, 'MAT' => 6, 'ING' => 5] as $sigla => $voto) {
            ScrutinioVoto::updateOrCreate(['scrutinio_id' => $s->id, 'alunno_id' => 1, 'materia_id' => $materie[$sigla]->id], ['proposto' => $voto]);
        }
        $this->get("/scrutini/{$s->id}")->assertSee('Certificazione delle competenze');
        $this->get("/scrutini/{$s->id}/competenze/1")->assertOk()->assertSee('Proposta dai voti: A');
        $this->assertSame(0, CertificazioneCompetenze::count(), 'aprire la pagina non decide nulla');
        CertificazioneCompetenze::create(['scrutinio_id' => $s->id, 'alunno_id' => 1, 'modello' => 'obbligo', 'livelli' => ['alfabetica' => 'C'], 'lingue' => ['lingua1' => 'Inglese']]);
        $this->post("/scrutini/{$s->id}/competenze/proponi")->assertSessionHasNoErrors();
        $c = CertificazioneCompetenze::firstWhere('alunno_id', 1);
        $this->assertSame('C', $c->livelli['alfabetica'], 'la scelta del consiglio non cambia');
        $this->assertSame('D', $c->livelli['lingua1']);

        $this->put("/scrutini/{$s->id}/competenze/1", ['livelli' => ['alfabetica' => 'Z']])->assertSessionHasErrors();
        $this->put("/scrutini/{$s->id}/competenze/1", ['livelli' => ['inventata' => 'A']])->assertSessionHasErrors();
        $this->put("/scrutini/{$s->id}/competenze/1", $this->completi('obbligo') + ['nota' => 'Riferita al PEI'])->assertSessionHasNoErrors();
        $this->assertSame([], app(Competenze::class)->mancanti($c->fresh()));
        $this->put("/scrutini/{$s->id}/competenze/13", $this->completi('obbligo'))->assertNotFound();
        $this->get("/scrutini/{$s->id}/competenze")->assertOk()->assertSee('completa');

        // Un docente della classe legge ma non scrive; la segreteria e la famiglia non scrivono.
        $this->come('docente.scienze');
        $this->get("/scrutini/{$s->id}/competenze")->assertOk();
        foreach (['docente.arte', 'segreteria', 'genitore1'] as $u) {
            $this->come($u);
            $this->put("/scrutini/{$s->id}/competenze/1", $this->completi('obbligo'))->assertForbidden();
            $this->post("/scrutini/{$s->id}/competenze/proponi")->assertForbidden();
        }

        $this->come('genitore1');
        $this->get("/scrutini/{$s->id}/competenze/1/pdf")->assertForbidden();
        $s->update(['stato' => 'chiuso', 'chiuso_il' => now(), 'data' => today()]);
        $this->come('docente.italiano');
        $this->put("/scrutini/{$s->id}/competenze/1", $this->completi('obbligo'))->assertForbidden();
        $this->come('dirigente');
        $this->put("/scrutini/{$s->id}/competenze/1", $this->completi('obbligo'))->assertSessionHasNoErrors();
        $this->come('genitore1');
        $this->get("/scrutini/{$s->id}/competenze/1/pdf")->assertForbidden();
        $s->update(['pubblicato_il' => now()]);
        $this->get("/scrutini/{$s->id}/competenze/1/pdf")->assertOk();
        $this->get('/famiglia/1/documenti')->assertSee('Certificazione delle competenze in assolvimento');
        $this->get("/scrutini/{$s->id}/competenze/2/pdf")->assertForbidden();
        $this->get("/scrutini/{$s->id}/competenze")->assertForbidden();
        $this->come('studente1');
        $this->get("/scrutini/{$s->id}/competenze/1/pdf")->assertOk();
        // Chi non ha una certificazione completa non ne vede una a metà.
        $this->come('studente2');
        $this->get("/scrutini/{$s->id}/competenze/2/pdf")->assertForbidden();
        $this->come('dirigente');
        $this->put("/scrutini/{$s->id}/competenze/1", $this->completi('obbligo'))->assertStatus(422);
    }

    public function test_primo_ciclo_solo_dopo_l_esame(): void
    {
        $s = $this->scrutinio('primo_grado', 3);
        $this->put("/scrutini/{$s->id}/competenze/1", $this->completi('primo_ciclo'))->assertSessionHasNoErrors();
        $this->post("/scrutini/{$s->id}/competenze/rilascio", ['alunni' => [1]])->assertForbidden();
        $s->update(['stato' => 'chiuso', 'chiuso_il' => now(), 'pubblicato_il' => now()]);
        $this->come('genitore1');
        $this->get("/scrutini/{$s->id}/competenze/1/pdf")->assertForbidden();
        $this->come('docente.italiano');
        $this->post("/scrutini/{$s->id}/competenze/rilascio", ['alunni' => [1]])->assertSessionHasNoErrors();
        $this->come('genitore1');
        $this->get("/scrutini/{$s->id}/competenze/1/pdf")->assertOk();
    }

    public function test_modelli_completi_e_stampa_della_classe(): void
    {
        foreach (['primaria' => 8, 'primo_ciclo' => 9, 'obbligo' => 10] as $m => $n) {
            $this->assertCount($n, Competenze::righe($m));
        }
        $s = $this->scrutinio('primaria', 5);
        $this->get("/scrutini/{$s->id}/competenze/stampa")->assertOk();
        $this->get("/scrutini/{$s->id}/competenze/1/pdf")->assertOk();
        // Nessuna certificazione nel primo quadrimestre o in una classe che non la prevede.
        $altro = Scrutinio::firstOrCreate(['classe_id' => 1, 'periodo_id' => Periodo::where('finale', false)->value('id')]);
        $this->get("/scrutini/{$altro->id}/competenze")->assertNotFound();
        Classe::whereKey(1)->update(['ordine' => 'primaria', 'anno' => 4]);
        $this->get('/competenze/1')->assertNotFound();
        $this->assertNotNull(Alunno::find(1));
    }
}
