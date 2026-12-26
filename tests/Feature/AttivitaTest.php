<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\Attestato;
use App\Models\Attivita;
use App\Models\Aula;
use App\Models\Docente;
use App\Models\Incontro;
use App\Models\Iscrizione;
use App\Models\Modello;
use App\Support\Segnaposto;
use Illuminate\Support\HtmlString;
use Tests\TestCase;

class AttivitaTest extends TestCase
{
    private function teatro(): Attivita
    {
        return Attivita::firstWhere('titolo', 'Laboratorio di teatro');
    }

    public function test_creazione_iscrizioni_e_gruppi(): void
    {
        $this->come('segreteria');
        $arte = Docente::firstWhere('cognome', 'Donati');
        $this->post('/attivita', ['titolo' => 'Coro', 'referente_id' => $arte->id, 'dal' => '2026-10-01', 'al' => '2027-05-31', 'soglia' => 70])->assertSessionHasNoErrors();
        $a = Attivita::firstWhere('titolo', 'Coro');
        $this->come('docente.matematica');
        $this->get("/attivita/{$a->id}")->assertForbidden();
        $this->post('/attivita', ['titolo' => 'X'])->assertForbidden();
        $this->come('docente.arte');
        $this->post("/attivita/{$a->id}/gruppi", ['nome' => 'Soprani'])->assertSessionHasNoErrors();
        $g = $a->gruppi()->first();
        // Uno studente la cui iscrizione è chiusa non è più di una classe della scuola.
        Iscrizione::where('alunno_id', 5)->update(['al' => '2026-11-01']);
        $this->post("/attivita/{$a->id}/studenti", ['alunni' => [4, 5]])->assertSessionHasErrors();
        $this->assertSame(0, $a->alunni()->count());
        $this->post("/attivita/{$a->id}/studenti", ['alunni' => [4, 20], 'gruppo_id' => $g->id])->assertSessionHasNoErrors();
        $this->assertSame(2, $a->alunni()->count());
        $this->get("/attivita/{$a->id}")->assertOk()->assertSee('Soprani');
        // Il gruppo di un'altra attività non è accettato.
        $this->put("/attivita/{$a->id}/studenti/4", ['gruppo_id' => $this->teatro()->gruppi()->first()->id])->assertSessionHasErrors();
        // Il referente non cambia il referente.
        $this->put("/attivita/{$a->id}", ['titolo' => 'Coro 2', 'referente_id' => 1, 'dal' => '2026-10-01', 'al' => '2027-05-31', 'soglia' => 70])->assertSessionHasNoErrors();
        $this->assertSame($arte->id, $a->fresh()->referente_id);
        $this->delete("/attivita/{$this->teatro()->id}")->assertForbidden();
    }

    public function test_incontri_aule_e_presenze(): void
    {
        $a = $this->teatro();
        $palestra = Aula::firstWhere('tipo', 'palestra');
        $this->come('docente.motoria');
        $dati = ['data' => '2026-12-10', 'inizio' => '15:00', 'fine' => '17:00', 'aula_id' => $palestra->id];
        $this->post("/attivita/{$a->id}/incontri", $dati)->assertSessionHasNoErrors();
        $this->post("/attivita/{$a->id}/incontri", $dati)->assertSessionHasNoErrors();
        // La palestra ospita due gruppi insieme, non tre.
        $this->post("/attivita/{$a->id}/incontri", $dati)->assertSessionHasErrors();
        // In orario di lezione l'aula della classe è occupata.
        $this->post("/attivita/{$a->id}/incontri", ['inizio' => '08:00', 'fine' => '09:00', 'aula_id' => 1] + $dati)->assertSessionHasErrors();
        $this->post("/attivita/{$a->id}/incontri", ['data' => '2027-07-01'] + $dati)->assertSessionHasErrors('data');
        $i = Incontro::where('aula_id', $palestra->id)->first();
        $this->get("/attivita/incontri/{$i->id}")->assertOk();
        $this->put("/attivita/incontri/{$i->id}", ['argomento' => 'Movimento', 'presenti' => [1 => 1, 2 => 1], 'minuti' => [2 => 60]])->assertSessionHasNoErrors();
        $this->assertSame([120, 60, 0], $i->presenze()->whereIn('alunno_id', [1, 2, 3])->orderBy('alunno_id')->pluck('minuti')->map(fn ($m) => (int) $m)->all());
        $this->put("/attivita/incontri/{$i->id}", ['argomento' => 'x', 'presenti' => [1 => 1], 'minuti' => [1 => 500]])->assertSessionHasErrors();
        $this->delete("/attivita/incontri/{$i->id}")->assertSessionHasErrors();
        $futuro = $a->incontri()->where('data', '>', '2026-12-10')->first();
        $this->put("/attivita/incontri/{$futuro->id}", ['argomento' => 'x'])->assertSessionHasErrors();
        $this->get("/attivita/{$a->id}/presenze/csv")->assertOk();
        $this->get("/orari?tipo=aula&id={$palestra->id}")->assertSee('Laboratorio di teatro');
        $this->come('docente.matematica');
        $this->put("/attivita/incontri/{$i->id}", ['argomento' => 'x'])->assertForbidden();
        $this->come('genitore1');
        $this->get('/attivita')->assertOk()->assertSee('Laboratorio di teatro')->assertSee('Presente');
        $this->get("/orari?tipo=aula&id={$palestra->id}")->assertDontSee('Laboratorio di teatro');
    }

    public function test_attestati_visibili_solo_a_chi_ne_ha_diritto(): void
    {
        $a = $this->teatro();
        $this->come('docente.arte');
        $this->post("/attivita/{$a->id}/attestati", ['alunni' => [1]])->assertSessionHasErrors();
        $this->post("/attivita/{$a->id}/concludi")->assertSessionHasNoErrors();
        // Lo studente 26 non ha mai frequentato.
        $this->post("/attivita/{$a->id}/attestati", ['alunni' => [1, 26]])->assertSessionHasErrors();
        $x = Attestato::sole();
        $this->assertSame([1, 1], [$x->alunno_id, $x->numero]);
        $this->assertStringContainsString(Alunno::find(1)->nominativo, $x->testo);
        $this->assertStringNotContainsString('[', $x->testo);
        // Un secondo invio non crea doppioni.
        $this->post("/attivita/{$a->id}/attestati", ['alunni' => [1]]);
        $this->assertSame(1, Attestato::count());
        // La 1ª A è coordinata dalla docente di italiano; matematica coordina la 3ª.
        foreach (['dirigente', 'docente.arte', 'docente.motoria', 'docente.italiano', 'studente1', 'genitore1'] as $u) {
            $this->come($u);
            $this->assertStringStartsWith('%PDF', $this->get("/attivita/attestati/{$x->id}")->assertOk()->getContent());
        }
        foreach (['docente.matematica', 'docente.inglese', 'studente2', 'genitore2', 'segreteria', 'vicedirigente'] as $u) {
            $this->come($u);
            $this->get("/attivita/attestati/{$x->id}")->assertForbidden();
        }
        $this->come('docente.italiano');
        $this->get('/attivita')->assertOk()->assertSee($x->alunno->nominativo);
        $this->come('docente.matematica');
        $this->get('/attivita')->assertOk()->assertDontSee($x->alunno->nominativo);
        $this->come('docente.arte');
        $this->post("/attivita/attestati/{$x->id}/annulla")->assertSessionHasNoErrors();
        $this->come('genitore1');
        $this->get("/attivita/attestati/{$x->id}")->assertForbidden();
        $this->come('dirigente');
        $this->post("/attivita/{$a->id}/attestati", ['alunni' => [1]]);
        $this->assertSame(2, Attestato::latest('id')->first()->numero);
    }

    public function test_modelli_generali_e_dell_attivita_con_copie_di_riserva(): void
    {
        $a = $this->teatro();
        $generale = Modello::predefinito('attestato');
        $originale = $generale->originale;
        foreach (['vicedirigente', 'segreteria', 'docente.arte'] as $u) {
            $this->come($u);
            $this->get('/modelli')->assertForbidden();
            $this->put("/modelli/{$generale->id}", ['nome' => 'x', 'testo' => 'x'])->assertForbidden();
        }
        // Il referente personalizza solo il modello della sua attività.
        $this->come('docente.arte');
        $this->post("/attivita/{$a->id}/modello", ['personalizza' => 1])->assertRedirect();
        $proprio = Modello::firstWhere('attivita_id', $a->id);
        $this->get("/modelli/{$proprio->id}")->assertOk();
        $this->put("/modelli/{$proprio->id}", ['nome' => 'Teatro', 'testo' => '<p>Bravo [alunno]<script>alert(1)</script></p>'])->assertSessionHasNoErrors();
        $this->assertSame('<p>Bravo [alunno]</p>', $proprio->fresh()->testo);
        $this->assertSame($originale, $generale->fresh()->testo);
        $this->assertSame($originale, $proprio->versioni()->first()->testo);
        $this->get("/attivita/{$a->id}/anteprima")->assertOk();
        $this->come('docente.motoria');
        $this->put("/modelli/{$proprio->id}", ['nome' => 'x', 'testo' => 'x'])->assertForbidden();
        // Il dirigente modifica il generale e può sempre tornare indietro.
        $this->come('dirigente');
        $this->get('/modelli')->assertOk();
        foreach (['Primo', 'Secondo'] as $t) {
            $this->put("/modelli/{$generale->id}", ['nome' => 'Attestato', 'testo' => "<p>$t</p>"])->assertSessionHasNoErrors();
        }
        $primo = $generale->versioni()->get()->firstWhere('testo', '<p>Primo</p>');
        $this->post("/modelli/{$generale->id}/ripristina", ['versione' => $primo->id])->assertSessionHasNoErrors();
        $this->assertSame('<p>Primo</p>', $generale->fresh()->testo);
        $this->post("/modelli/{$generale->id}/ripristina")->assertSessionHasNoErrors();
        $this->assertSame($originale, $generale->fresh()->testo);
        $this->assertSame(4, $generale->versioni()->count());
        // La copia di un altro modello non si può usare.
        $this->post("/modelli/{$generale->id}/ripristina", ['versione' => $proprio->versioni()->first()->id])->assertSessionHasErrors();
        $this->delete("/modelli/{$generale->id}")->assertSessionHasErrors();
        $this->post("/modelli/{$generale->id}/duplica")->assertRedirect();
        $this->assertSame(2, Modello::generali('attestato')->count());
    }

    public function test_segnaposto(): void
    {
        $html = Segnaposto::applica('<p>Ciao [alunno] [boh]</p><p style="text-align: center">[odg]</p>', ['alunno' => '<b>A</b>', 'odg' => new HtmlString('<ol><li>Uno</li></ol>')]);
        $this->assertSame('<p>Ciao &lt;b&gt;A&lt;/b&gt; [boh]</p><ol><li>Uno</li></ol>', $html);
    }

    public function test_incontri_precedenti_alla_creazione(): void
    {
        $this->come('segreteria');
        $arte = Docente::firstWhere('cognome', 'Donati');
        $this->post('/attivita', ['titolo' => 'Scacchi', 'referente_id' => $arte->id, 'dal' => '2026-12-10', 'al' => '2027-05-31', 'soglia' => 70])->assertSessionHasNoErrors();
        $a = Attivita::firstWhere('titolo', 'Scacchi');
        $this->post("/attivita/{$a->id}/studenti", ['alunni' => [1, 2]])->assertSessionHasNoErrors();
        $this->come('docente.arte');
        $dati = ['inizio' => '14:30', 'fine' => '16:30', 'aula_id' => 1];
        $this->post("/attivita/{$a->id}/incontri", $dati + ['data' => '2026-11-05']);
        $i = $a->incontri()->first();
        $this->assertSame('2026-11-05', $i->data->format('Y-m-d'));
        $this->assertSame('2026-11-05', $a->fresh()->dal->format('Y-m-d'));
        $this->put("/attivita/incontri/{$i->id}", ['argomento' => 'Aperture', 'presenti' => [1 => 1]])->assertSessionHasNoErrors();
        $this->assertSame([100.0, 0.0], [(float) $a->fresh()->frequenze()[1]['percentuale'], (float) $a->fresh()->frequenze()[2]['percentuale']]);
        // Più settimane a cavallo di oggi, senza cambiare di nuovo l'inizio.
        $this->post("/attivita/{$a->id}/incontri", ['aula_id' => null, 'data' => '2026-12-01', 'ripeti' => 3] + $dati)->assertSessionHasNoErrors();
        $this->assertSame(4, $a->incontri()->count());
        $this->assertSame('2026-11-05', $a->fresh()->dal->format('Y-m-d'));
        // Fuori dall'anno scolastico no, e il futuro segue le regole di prima.
        $this->post("/attivita/{$a->id}/incontri", $dati + ['data' => '2026-08-20'])->assertSessionHasErrors('data');
        $this->post("/attivita/{$a->id}/incontri", ['inizio' => '08:00', 'fine' => '09:00', 'data' => '2026-12-11'] + $dati)->assertSessionHasErrors();
        $this->come('docente.matematica');
        $this->post("/attivita/{$a->id}/incontri", $dati + ['data' => '2026-11-12'])->assertForbidden();
    }
}
