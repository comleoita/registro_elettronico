<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\AttivitaSostegno;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\DisponibilitaColloquio;
use App\Models\Docente;
use App\Models\Lezione;
use App\Models\LogAttivita;
use App\Models\Materia;
use App\Models\ScrutinioVoto;
use App\Services\GestoreScrutinio;
use App\Services\Orario\Generatore;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Demo: Dora Fiore segue lo studente 39 della 3ª C (docente.sostegno). */
class SostegnoTest extends TestCase
{
    private function cattedra(): Cattedra
    {
        return Cattedra::firstWhere('tipo', 'sostegno');
    }

    public function test_assegnazione_degli_alunni(): void
    {
        $c = $this->cattedra();
        $this->come('docente.sostegno');
        $this->put("/cattedre/{$c->id}/studenti", ['alunni' => [37]])->assertForbidden();
        $this->come('segreteria');
        $this->get("/cattedre/{$c->id}/studenti")->assertOk();
        // Gli studenti di altre classi si ignorano.
        $this->put("/cattedre/{$c->id}/studenti", ['alunni' => [39, 40, 1]])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([39, 40], $c->alunniSeguiti()->pluck('alunni.id')->all());
        $this->put('/cattedre/1/studenti', ['alunni' => [1]])->assertNotFound();
    }

    public function test_firma_insieme_al_docente_della_materia_con_attivita_riservata(): void
    {
        Lezione::where('data', '2026-12-10')->delete();
        $c = $this->cattedra();
        $url = "/registro/{$c->classe_id}";
        $mat = Cattedra::where('classe_id', $c->classe_id)->whereRelation('materia', 'sigla', 'MAT')->first();
        $this->come('docente.fisica');
        $this->post("$url/firma", ['data' => '2026-12-10', 'ora' => 3, 'ore' => 1, 'materia_id' => $mat->materia_id, 'tipo' => 'ordinaria', 'argomento' => 'Parabola'])->assertSessionHasNoErrors();
        $this->post("$url/firma", ['data' => '2026-12-10', 'ora' => 3, 'ore' => 1, 'materia_id' => $mat->materia_id, 'tipo' => 'sostegno'])->assertSessionHasErrors('tipo');
        $this->come('docente.sostegno');
        $this->post("$url/firma", ['data' => '2026-12-10', 'ora' => 3, 'ore' => 1, 'materia_id' => $c->materia_id, 'tipo' => 'ordinaria', 'attivita' => [39 => 'Grafico guidato', 37 => 'Non seguito']])->assertSessionHasNoErrors();
        $this->assertSame(['ordinaria', 'sostegno'], Lezione::where('data', '2026-12-10')->where('ora', 3)->orderBy('id')->pluck('tipo')->all());
        $this->assertFalse(AttivitaSostegno::where('alunno_id', 37)->exists());
        // Il testo è cifrato nel database e non passa dal registro delle attività.
        $this->assertStringNotContainsString('Grafico', DB::table('attivita_sostegno')->latest('id')->value('testo'));
        $this->assertFalse(LogAttivita::where('dati', 'like', '%Grafico%')->exists());
        foreach (['docente.fisica' => true, 'docente.scienze' => true, 'dirigente' => true, 'segreteria' => false, 'docente.biologia' => false] as $utente => $vede) {
            $this->come($utente);
            $r = $this->get("$url?data=2026-12-10")->assertOk();
            $vede ? $r->assertSee('Grafico guidato') : $r->assertDontSee('Grafico guidato');
        }
    }

    public function test_diario_e_voti_dell_alunno_seguito(): void
    {
        $this->come('docente.sostegno');
        $this->get('/sostegno')->assertOk()->assertSee(Alunno::find(39)->nominativo);
        $this->get('/sostegno/39')->assertOk()->assertSee('Schema con parole chiave')->assertSee('Fisica');
        $this->get('/sostegno/40')->assertForbidden();
        $this->post('/sostegno/39', ['data' => '2026-12-09', 'ora' => 2, 'testo' => 'Lettura', 'visibile_famiglia' => 1])->assertSessionHasNoErrors();
        $this->post('/sostegno/39', ['data' => '2026-12-20', 'testo' => 'Futuro'])->assertSessionHasErrors('data');
        $this->post('/sostegno/40', ['data' => '2026-12-09', 'testo' => 'No'])->assertForbidden();
        $this->get('/sostegno/39/stampa')->assertOk()->assertHeader('content-type', 'application/pdf');
        $x = AttivitaSostegno::latest('id')->first();
        // Il collega della classe legge il diario senza i voti delle altre materie e non lo modifica.
        $this->come('docente.fisica');
        $this->assertNull($this->get('/sostegno/39')->assertOk()->viewData('periodi'));
        $this->put("/sostegno/attivita/{$x->id}", ['data' => '2026-12-09', 'testo' => 'Altro'])->assertForbidden();
        $this->delete("/sostegno/attivita/{$x->id}")->assertForbidden();
        $this->post('/sostegno/39', ['data' => '2026-12-09', 'testo' => 'No'])->assertForbidden();
        $this->get('/sostegno')->assertForbidden();
        foreach (['docente.matematica', 'docente.biologia', 'segreteria', 'genitore39', 'studente39'] as $u) {
            $this->come($u);
            $this->get('/sostegno/39')->assertForbidden();
        }
        $this->come('docente.sostegno');
        $this->delete("/sostegno/attivita/{$x->id}")->assertSessionHasNoErrors();
    }

    public function test_le_altre_famiglie_non_deducono_chi_e_seguito(): void
    {
        $classe = $this->cattedra()->classe_id;
        DisponibilitaColloquio::create(['docente_id' => $this->cattedra()->docente_id, 'data' => '2026-12-16', 'inizio' => '15:00', 'fine' => '16:00', 'posti' => 4, 'luogo' => 'Aula 5']);
        foreach (['genitore37' => 37, 'studente37' => 37, 'genitore1' => 1] as $u => $id) {
            $this->come($u);
            foreach (['', "famiglia/$id/voti", "famiglia/$id/lezioni", "famiglia/$id/agenda", "famiglia/$id/materiali", "famiglia/$id/colloqui", "famiglia/$id/documenti", "famiglia/$id/assenze", "orari?tipo=classe&id=$classe", 'orari?tipo=docente'] as $p) {
                $html = $this->get("/$p")->assertOk()->getContent();
                $this->assertStringNotContainsString('Fiore', $html, "$u /$p");
                $this->assertStringNotContainsString('Sostegno', $html, "$u /$p");
                $this->assertStringNotContainsString('sostegno', $html, "$u /$p");
            }
        }
        $fiore = Docente::firstWhere('cognome', 'Fiore')->id;
        $this->assertStringNotContainsString('Fiore', $this->get("/orari?tipo=docente&id=$fiore")->getContent());
        auth()->logout();
        $this->assertStringNotContainsString('Fiore', $this->get("/orari?tipo=classe&id=$classe")->getContent());
        // Il personale invece vede l'orario completo.
        $this->come('docente.fisica');
        $this->get("/orari?tipo=classe&id=$classe")->assertOk()->assertSee('Fiore');
        // I genitori dell'alunno leggono solo ciò che il docente ha scelto di mostrare.
        $this->come('genitore39');
        $this->get('/famiglia/39/lezioni')->assertOk()->assertSee('Schema con parole chiave')->assertDontSee('Ripasso delle formule');
        $this->get('/famiglia/39/colloqui')->assertOk()->assertSee('Fiore');
    }

    public function test_partecipa_allo_scrutinio_senza_materia_propria(): void
    {
        $classe = Classe::find($this->cattedra()->classe_id);
        $s = app(GestoreScrutinio::class)->apri($classe, anno_corrente()->periodi[0]);
        $this->assertFalse($classe->materie()->contains('tipo', 'sostegno'));
        $this->come('docente.sostegno');
        $this->get("/scrutini/{$s->id}")->assertOk();
        $this->post("/scrutini/proposte/{$this->cattedra()->id}/{$s->periodo_id}", ['righe' => [39 => ['proposto' => 8]]]);
        $this->assertSame(0, ScrutinioVoto::where('materia_id', Materia::firstWhere('tipo', 'sostegno')->id)->count());
        $this->post("/voti/{$this->cattedra()->id}", ['data' => '2026-12-09', 'tipo' => 'orale', 'peso' => 100, 'voti' => [39 => '8']])->assertForbidden();
    }

    public function test_ore_di_sostegno_nell_orario_automatico(): void
    {
        $v = app(Generatore::class)->genera('Prova', 5);
        $righe = $v->lezioni()->where('cattedra_id', $this->cattedra()->id)->get();
        $this->assertCount(5, $righe);
    }
}
