<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\Aula;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Contratto;
use App\Models\Docente;
use App\Models\Materia;
use App\Models\Recuperi\Incaricato;
use App\Models\Recuperi\Prova;
use App\Models\Recuperi\Sessione;
use App\Models\Scrutinio;
use App\Models\ScrutinioEsito;
use App\Models\ScrutinioVoto;
use Tests\TestCase;

class RecuperiTest extends TestCase
{
    private const DATI = ['dal' => '2027-08-24', 'al' => '2027-08-31', 'ora_inizio' => '08:30', 'ora_fine' => '13:30', 'minuti_scritta' => 120, 'minuti_pratica' => 120, 'minuti_orale' => 20, 'docenti_minimi' => 2, 'riempimento' => 100];

    /** Scrutini finali chiusi nella classe terza, con insufficienze di matematica (scritta e orale) e scienze (orale). */
    private function sospesi(): Scrutinio
    {
        $c = Classe::firstWhere('anno', 3);
        $s = Scrutinio::create(['classe_id' => $c->id, 'periodo_id' => anno_corrente()->periodi->firstWhere('finale', true)->id, 'stato' => 'chiuso', 'chiuso_il' => now()]);
        $m = Materia::pluck('id', 'sigla');
        foreach ([[13, 'MAT', 'scritta_orale'], [14, 'MAT', 'scritta'], [13, 'SCI', 'orale']] as [$a, $sigla, $prova]) {
            ScrutinioVoto::create(['scrutinio_id' => $s->id, 'alunno_id' => $a, 'materia_id' => $m[$sigla], 'definitivo' => 4, 'recupero' => 'corso', 'prova' => $prova]);
            ScrutinioEsito::updateOrCreate(['scrutinio_id' => $s->id, 'alunno_id' => $a], ['esito' => 'sospeso', 'comportamento' => 8]);
        }

        return $s;
    }

    private function titolare(Scrutinio $s, string $sigla): Docente
    {
        return Cattedra::where('classe_id', $s->classe_id)->whereRelation('materia', 'sigla', $sigla)->first()->docente;
    }

    public function test_calcolo_senza_sovrapposizioni_e_con_due_docenti(): void
    {
        $s = $this->sospesi();
        $this->come('docente.arte');
        $this->post('/recuperi/calcola', self::DATI)->assertForbidden();
        $this->come('dirigente');
        $this->get('/recuperi')->assertOk()->assertSee('Mancano gli scrutini finali');
        $this->post('/recuperi/calcola', ['docenti_minimi' => 1] + self::DATI)->assertSessionHasErrors('docenti_minimi');
        $this->post('/recuperi/calcola', self::DATI)->assertSessionHasNoErrors();
        $prove = Prova::with(['studenti', 'docenti', 'aula'])->get();
        $this->assertSame([], Sessione::sole()->problemi);
        $this->assertSame(3, $prove->count()); // Matematica scritta e orale, scienze orale.
        $consiglio = Cattedra::where('classe_id', $s->classe_id)->pluck('docente_id');
        foreach ($prove as $p) {
            $this->assertGreaterThanOrEqual(2, $p->docenti->whereIn('docente_id', $consiglio)->count());
            $this->assertGreaterThanOrEqual($p->studenti->count(), $p->aula->posti);
            foreach ($prove->where('id', '>', $p->id) as $x) {
                if ($p->data == $x->data && $p->inizio < $x->fine && $x->inizio < $p->fine) {
                    $this->assertEmpty($p->studenti->pluck('alunno_id')->intersect($x->studenti->pluck('alunno_id')));
                    $this->assertEmpty($p->docenti->pluck('docente_id')->intersect($x->docenti->pluck('docente_id')));
                    $this->assertNotSame($p->aula_id, $x->aula_id);
                }
            }
        }
        [$scritta, $orale] = [$prove->firstWhere('tipo', 'scritta'), $prove->first(fn ($p) => $p->tipo === 'orale' && $p->materia_id === $prove->firstWhere('tipo', 'scritta')->materia_id)];
        $this->assertSame(2, $scritta->studenti->count());
        $this->assertTrue($scritta->data->format('Y-m-d').$scritta->fine <= $orale->data->format('Y-m-d').$orale->inizio);
        foreach (['calendario', 'elenchi'] as $d) {
            $this->get("/recuperi/stampa/$d")->assertOk()->assertHeader('content-type', 'application/pdf');
        }
    }

    public function test_sostituto_da_confermare_poi_pubblicazione_ed_esiti(): void
    {
        $s = $this->sospesi();
        $mat = $this->titolare($s, 'MAT');
        $mat->update(['tempo_determinato' => true]);
        Contratto::where('docente_id', $mat->id)->delete();
        Contratto::create(['docente_id' => $mat->id, 'tipo' => 'annuale', 'dal' => '2026-09-01', 'al' => '2027-06-30', 'ore_settimanali' => 18]);
        $collega = Docente::where('attivo', true)->where('tempo_determinato', false)->whereNotIn('id', Cattedra::where('classe_id', $s->classe_id)->pluck('docente_id'))->first();
        $concorso = Cattedra::where(['classe_id' => $s->classe_id, 'materia_id' => Materia::firstWhere('sigla', 'MAT')->id])->value('classe_concorso_id') ?? $mat->classe_concorso_id;
        Docente::where('classe_concorso_id', $concorso)->update(['classe_concorso_id' => null]);
        $collega->update(['classe_concorso_id' => $concorso]);
        $mat->update(['classe_concorso_id' => $concorso]);
        $this->come('dirigente');
        $this->post('/recuperi/calcola', self::DATI)->assertSessionHasNoErrors();
        $n = Incaricato::where('ruolo', 'sostituto')->get();
        $this->assertSame(2, $n->count());
        $this->assertSame([$collega->id], $n->pluck('docente_id')->unique()->values()->all());
        $this->assertStringContainsString('Contratto scaduto', $n[0]->motivo);
        $this->assertSame(0, Incaricato::where('docente_id', $mat->id)->count());
        $this->get('/recuperi')->assertSee('Sostituti da confermare: 2');
        $this->post('/recuperi/pubblica')->assertSessionHasErrors();
        $this->come('segreteria');
        $this->post("/recuperi/prove/{$n[0]->prova_id}/docenti", ['incaricato' => $n[0]->id])->assertForbidden();
        $this->come('vicedirigente');
        foreach ($n as $x) {
            $this->get("/recuperi/prove/{$x->prova_id}")->assertOk()->assertSee('Conferma la nomina');
            $this->post("/recuperi/prove/{$x->prova_id}/docenti", ['incaricato' => $x->id])->assertSessionHas('ok');
        }
        $this->come('genitore13');
        $this->get('/famiglia/13/documenti')->assertOk()->assertDontSee('Prove di recupero');
        $this->come('dirigente');
        $this->post('/recuperi/pubblica')->assertSessionHas('ok');
        $this->assertDatabaseHas('avvisi', ['titolo' => 'Prove di recupero: i tuoi turni', 'user_id' => $collega->user_id]);
        $this->assertDatabaseHas('avvisi', ['titolo' => 'Prove di recupero di '.Alunno::find(13)->nome]);
        $this->come('genitore13');
        $this->get('/famiglia/13/documenti')->assertSee('Prove di recupero')->assertSee('Matematica');

        // Il voto è la media delle prove; lo assegna il Consiglio nello scrutinio differito.
        $prove = Prova::where('materia_id', Materia::firstWhere('sigla', 'MAT')->id)->with('studenti')->get();
        $this->come('docente.arte');
        $this->put("/recuperi/prove/{$prove[0]->id}/esiti", ['righe' => []])->assertForbidden();
        $this->come('dirigente');
        foreach ($prove as $p) {
            $this->put("/recuperi/prove/{$p->id}/esiti", ['righe' => $p->studenti->mapWithKeys(fn ($x) => [$x->id => ['voto' => $p->tipo === 'orale' ? 7 : 5]])->all()])->assertSessionHasNoErrors();
        }
        $this->get("/scrutini/{$s->id}/integrativo")->assertOk()->assertSee('Scritta: 5, Orale: 7');
        $this->post('/recuperi/calcola', self::DATI)->assertSessionHasErrors();
    }

    public function test_spostamento_segnala_i_conflitti_e_periodo_troppo_corto(): void
    {
        $this->sospesi();
        $this->come('dirigente');
        $this->post('/recuperi/calcola', self::DATI);
        [$a, $b] = Prova::whereHas('studenti', fn ($q) => $q->where('alunno_id', 13))->orderBy('id')->take(2)->get();
        $this->put("/recuperi/prove/{$b->id}", ['data' => $a->data->format('Y-m-d'), 'inizio' => $a->inizio, 'fine' => $a->fine, 'aula_id' => $a->aula_id])->assertSessionHasErrors();
        $this->get("/recuperi/prove/{$b->id}")->assertOk()->assertSee('già occupata');
        Aula::query()->update(['posti' => 1]);
        $this->post('/recuperi/calcola', ['al' => '2027-08-24', 'ora_fine' => '09:00'] + self::DATI)->assertSessionHasNoErrors();
        $this->assertNotEmpty(Sessione::sole()->problemi);
        $this->get('/recuperi')->assertSee('nessuno spazio');
    }
}
