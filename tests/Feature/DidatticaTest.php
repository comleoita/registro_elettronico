<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\DisponibilitaColloquio;
use App\Models\Docente;
use App\Models\EventoAgenda;
use App\Models\EventoPresenza;
use App\Models\Impostazione;
use App\Models\Lezione;
use App\Models\LogAttivita;
use App\Models\Materia;
use App\Models\Nota;
use App\Models\Scrutinio;
use App\Models\Voto;
use App\Services\Frequenza;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DidatticaTest extends TestCase
{
    private function cattedra(string $cognome, int $anno, ?string $sigla = null): Cattedra
    {
        return Cattedra::whereHas('docente', fn ($q) => $q->where('cognome', $cognome))->whereHas('classe', fn ($q) => $q->where('anno', $anno))
            ->when($sigla, fn ($q) => $q->whereHas('materia', fn ($w) => $w->where('sigla', $sigla)))->first();
    }

    public function test_compiti_solo_per_la_propria_materia_comunicazioni_su_tutte_le_classi(): void
    {
        $this->come('docente.supplente');
        $propria = $this->cattedra('Barone', 3);
        $altrui = $this->cattedra('Barone', 1);
        $base = ['data' => '2026-12-15', 'titolo' => 'Prova'];
        $this->post('/agenda', $base + ['tipo' => 'compito', 'cattedra_id' => $propria->id])->assertSessionHasNoErrors();
        $this->post('/agenda', $base + ['tipo' => 'compito', 'cattedra_id' => $altrui->id])->assertForbidden();
        $this->post('/agenda', $base + ['tipo' => 'verifica', 'cattedra_id' => $altrui->id])->assertForbidden();
        $this->post('/agenda', $base + ['tipo' => 'comunicazione', 'classi' => Classe::pluck('id')->all()])->assertSessionHasNoErrors();
        $this->assertSame(1 + Classe::count(), EventoAgenda::where('titolo', 'Prova')->count());
        $this->come('dirigente');
        $this->post('/agenda', $base + ['tipo' => 'compito', 'cattedra_id' => $propria->id])->assertForbidden();
    }

    public function test_supplente_su_cattedra_solo_nel_periodo(): void
    {
        $u = $this->come('docente.supplente');
        $classe = Classe::firstWhere('anno', 3);
        $this->assertTrue($u->insegnaMateria($classe, Materia::firstWhere('sigla', 'ING')->id, '2026-12-10'));
        $this->assertFalse($u->insegnaIn($classe, '2026-09-20'));
        $this->assertFalse($u->insegnaIn(Classe::firstWhere('anno', 1)));
        $c = $this->cattedra('Barone', 3);
        $this->post("/voti/{$c->id}", ['data' => '2026-12-09', 'tipo' => 'orale', 'peso' => 100, 'voti' => [13 => '8-']])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('voti', ['alunno_id' => 13, 'valore' => 7.75, 'docente_id' => $u->docente->id]);
    }

    public function test_supplenza_oraria_in_classe_non_propria(): void
    {
        Impostazione::scrivi('firma_sostituzione_libera', '0');
        $classe = Classe::firstWhere('anno', 5);
        $firma = ['data' => '2026-12-10', 'ora' => 6, 'ore' => 1, 'tipo' => 'sostituzione'];
        $this->come('docente.supplente');
        $this->get("/registro/{$classe->id}")->assertForbidden();
        $this->post("/registro/{$classe->id}/firma", $firma)->assertForbidden();

        $this->come('segreteria');
        $supplente = Docente::firstWhere('cognome', 'Rizzi');
        $titolare = Docente::firstWhere('cognome', 'Manzi');
        $this->post('/supplenze/assenze', ['docente_id' => $titolare->id, 'dal' => '2026-12-10', 'al' => '2026-12-10', 'motivo' => 'malattia'])->assertSessionHasNoErrors();
        $this->get('/supplenze?data=2026-12-10')->assertOk()->assertSee('Manzi Clara');
        $this->get('/sostituzioni')->assertForbidden();
        $this->come('dirigente');
        $this->post('/sostituzioni/ore', ['data' => '2026-12-10', 'ora' => 6, 'classe_id' => $classe->id, 'docente_assente_id' => $titolare->id, 'supplente_id' => $supplente->id, 'tipo' => 'supplente'])->assertSessionHasNoErrors();

        $this->come('docente.supplente');
        $this->get("/registro/{$classe->id}")->assertOk()->assertSee('Presenze');
        $this->post("/registro/{$classe->id}/firma", $firma)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('lezioni', ['classe_id' => $classe->id, 'data' => '2026-12-10', 'ora' => 6, 'tipo' => 'sostituzione', 'docente_id' => $supplente->id]);
        $this->post("/registro/{$classe->id}/presenza", ['data' => '2026-12-09', 'alunni' => [25], 'stato' => 'assente'])->assertForbidden();
        $this->get("/classi/{$classe->id}")->assertForbidden();
    }

    public function test_firma_libera_mostra_gli_studenti_solo_dopo_la_firma(): void
    {
        $classe = Classe::firstWhere('anno', 1);
        $alunno = $classe->alunniIl()->first()->nominativo;
        $this->come('docente.supplente');
        $this->get("/registro/{$classe->id}")->assertOk()->assertDontSee($alunno);
        $this->post("/registro/{$classe->id}/firma", ['data' => '2026-12-10', 'ora' => 6, 'ore' => 1, 'tipo' => 'ordinaria', 'materia_id' => 2])->assertSessionHasErrors();
        $this->post("/registro/{$classe->id}/firma", ['data' => '2026-12-10', 'ora' => 6, 'ore' => 1, 'tipo' => 'sostituzione'])->assertSessionHasNoErrors();
        $this->get("/registro/{$classe->id}")->assertSee($alunno);
    }

    public function test_firma_rispetta_date_e_ore_gia_firmate(): void
    {
        $this->come('docente.italiano');
        $c = $this->cattedra('Manzi', 1, 'ITA');
        $url = "/registro/{$c->classe_id}/firma";
        $dati = ['ora' => 6, 'ore' => 1, 'tipo' => 'ordinaria', 'materia_id' => $c->materia_id, 'argomento' => 'Dante'];
        $this->post($url, $dati + ['data' => '2026-12-11'])->assertSessionHasErrors('data');
        $this->post($url, $dati + ['data' => '2026-12-06'])->assertSessionHasErrors('data');
        $altra = Lezione::where('classe_id', $c->classe_id)->where('docente_id', '!=', $c->docente_id)->first();
        $this->post($url, ['data' => $altra->data->format('Y-m-d'), 'ora' => $altra->ora] + $dati)->assertSessionHasErrors();
        Lezione::where('docente_id', $c->docente_id)->where('data', '2026-12-10')->delete();
        $this->post($url, $dati + ['data' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('lezioni', ['data' => '2026-12-10', 'ora' => 6, 'argomento' => 'Dante']);
    }

    public function test_appello_giustificazione_e_frequenza(): void
    {
        EventoPresenza::query()->delete();
        $classe = Classe::firstWhere('anno', 1);
        $this->come('docente.italiano');
        $url = "/registro/{$classe->id}/presenza";
        $segna = fn (array $alunni, string $stato, array $altro = []) => $this->post($url, $altro + ['data' => '2026-12-10', 'alunni' => $alunni, 'stato' => $stato]);
        $segna([1, 99], 'assente')->assertForbidden();
        $segna([1], 'assente')->assertSessionHasNoErrors();
        $segna([2], 'ritardo')->assertSessionHasErrors('ora');
        $segna([2], 'ritardo', ['ora' => 3])->assertSessionHasNoErrors();
        $segna([2], 'uscita', ['ora' => 2])->assertSessionHasErrors('ora');
        $segna([2], 'uscita', ['ora' => 4, 'orario' => '11:55'])->assertSessionHasNoErrors();
        $this->assertSame(3, EventoPresenza::count());
        $ore = app(Frequenza::class)->orePerGiorno($classe)[4];
        $r = app(Frequenza::class)->riepilogo($classe, $classe->alunniIl());
        $this->assertSame($ore, $r[1]['ore']);
        $this->assertSame($ore - 2, $r[2]['ore'], 'Restano frequentate solo la terza e la quarta ora');

        $evento = EventoPresenza::firstWhere('alunno_id', 1);
        $this->come('genitore2');
        $this->post("/famiglia/giustifica/{$evento->id}", ['motivazione' => 'x'])->assertForbidden();
        $this->come('studente1');
        $this->post("/famiglia/giustifica/{$evento->id}", ['motivazione' => 'x'])->assertForbidden();
        $this->come('genitore1');
        $this->post("/famiglia/giustifica/{$evento->id}", ['motivazione' => 'Influenza'])->assertSessionHasNoErrors();
        $this->assertTrue($evento->fresh()->giustificata());

        // Ripetere l'appello corregge lo stato senza perdere la giustificazione di chi resta assente.
        $this->come('docente.italiano');
        $segna([1], 'assente');
        $segna([2], 'presente');
        $this->assertSame(1, EventoPresenza::count());
        $this->assertTrue($evento->fresh()->giustificata());
    }

    public function test_voti_controlli_blocco_e_tracciamento(): void
    {
        $this->come('docente.italiano');
        $c = $this->cattedra('Manzi', 1, 'ITA');
        $url = "/voti/{$c->id}";
        $base = ['data' => '2026-12-09', 'tipo' => 'scritto', 'peso' => 100];
        $this->post($url, $base + ['voti' => [1 => '7½', 2 => 'NC', 3 => '']])->assertSessionHasNoErrors();
        $this->post($url, $base + ['voti' => [1 => '12']])->assertSessionHasErrors('voto');
        $this->post($url, $base + ['voti' => [13 => '7']])->assertStatus(422);
        $this->post($url, ['data' => '2026-12-20'] + $base + ['voti' => [1 => '7']])->assertSessionHasErrors('data');
        $voto = Voto::where('valore', 7.5)->where('data', '2026-12-09')->first();
        $this->put("/voti/voce/{$voto->id}", ['voto' => '8', 'data' => '2026-12-09', 'tipo' => 'orale', 'peso' => 50])->assertSessionHasNoErrors();
        $log = LogAttivita::where('oggetto', 'Voto')->where('azione', 'modifica')->latest('id')->first();
        $this->assertEquals(8, $log->dati['dopo']['valore']);
        $this->assertEquals(7.5, $log->dati['prima']['valore']);

        Scrutinio::create(['classe_id' => $c->classe_id, 'periodo_id' => anno_corrente()->periodi[0]->id, 'stato' => 'chiuso']);
        $this->post($url, $base + ['voti' => [1 => '7']])->assertSessionHasErrors('data');
        $this->delete("/voti/voce/{$voto->id}")->assertSessionHasErrors('data');
        $this->assertNotNull($voto->fresh());
    }

    public function test_note_annullate_non_visibili_alla_famiglia(): void
    {
        $classe = Classe::firstWhere('anno', 1);
        $this->come('docente.scienze');
        $this->post("/registro/{$classe->id}/note", ['data' => '2026-12-10', 'tipo' => 'disciplinare', 'testo' => 'Disturba la lezione', 'alunni' => [1]])->assertSessionHasNoErrors();
        $this->come('genitore1');
        $this->get('/famiglia/1/note')->assertSee('Disturba la lezione');
        $this->come('genitore2');
        $this->get('/famiglia/2/note')->assertDontSee('Disturba la lezione');
        $this->come('docente.scienze');
        $this->post('/registro/note/'.Nota::value('id').'/annulla');
        $this->come('genitore1');
        $this->get('/famiglia/1/note')->assertDontSee('Disturba la lezione');
    }

    public function test_prenotazione_colloqui_e_posti(): void
    {
        $d = DisponibilitaColloquio::first();
        $d->update(['posti' => 1]);
        $this->come('genitore1');
        $this->post("/famiglia/1/colloqui/{$d->id}")->assertSessionHasNoErrors();
        $this->post("/famiglia/1/colloqui/{$d->id}")->assertSessionHasErrors();
        $this->come('genitore2');
        $this->post("/famiglia/2/colloqui/{$d->id}")->assertSessionHasErrors();
        $this->come('studente3');
        $this->post("/famiglia/3/colloqui/{$d->id}")->assertForbidden();
        $this->assertSame(1, $d->prenotazioni()->count());
    }

    public function test_dati_riservati(): void
    {
        Alunno::find(1)->update(['note_riservate' => 'Situazione delicata']);
        $this->assertStringNotContainsString('delicata', DB::table('alunni')->where('id', 1)->value('note_riservate'));
        $this->come('segreteria');
        $this->get('/studenti/1')->assertSee('Situazione delicata');
        $this->come('docente.scienze');
        $this->get('/studenti/1')->assertOk()->assertDontSee('Situazione delicata');
    }
}
