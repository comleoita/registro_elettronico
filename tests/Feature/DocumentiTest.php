<?php

namespace Tests\Feature;

use App\Models\Allegato;
use App\Models\AppuntoPersonale;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\DocumentoDidattico;
use App\Models\Lezione;
use App\Models\LogAttivita;
use App\Models\Modello;
use App\Models\Osservazione;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentiTest extends TestCase
{
    private function cattedra(string $sigla, int $classe = 1): Cattedra
    {
        return Cattedra::where('classe_id', $classe)->whereHas('materia', fn ($q) => $q->where('sigla', $sigla))->firstOrFail();
    }

    private function apri(string $tipo, string $sigla = 'ITA', string $utente = 'docente.italiano'): DocumentoDidattico
    {
        $this->come($utente);
        $c = $this->cattedra($sigla);
        $this->post('/documenti', ['tipo' => $tipo, 'cattedra_id' => $c->id])->assertRedirect();

        return DocumentoDidattico::firstWhere('chiave', "$tipo:{$c->id}");
    }

    public function test_programma_svolto_dalla_firma_alla_famiglia(): void
    {
        $c = $this->cattedra('ITA');
        Lezione::where('classe_id', 1)->where('materia_id', $c->materia_id)->orderBy('data')->first()->update(['argomento' => 'La <b>novella</b> di Boccaccio']);
        $d = $this->apri('programma_svolto');
        $this->assertStringContainsString('La &lt;b&gt;novella&lt;/b&gt; di Boccaccio', $d->testo);
        $this->assertSame(1, substr_count($d->testo, 'Lezione ed esercizi sul programma.'), 'gli argomenti ripetuti compaiono una volta');
        $this->assertStringNotContainsString('[argomenti]', $d->testo);

        // Parti da completare: si salva ma non si consegna.
        $this->put("/documenti/{$d->id}", ['testo' => $d->testo, 'azione' => 'consegna'])->assertSessionHasErrors();
        $this->assertSame('bozza', $d->fresh()->stato);
        $this->put("/documenti/{$d->id}", ['testo' => '<p>Novella</p><script>alert(1)</script>', 'azione' => 'consegna'])->assertSessionHasNoErrors();
        $d->refresh();
        $this->assertSame('consegnato', $d->stato);
        $this->assertStringNotContainsString('script', $d->testo);
        $this->put("/documenti/{$d->id}", ['testo' => 'cambiato'])->assertStatus(422);
        $this->post("/documenti/{$d->id}/esamina", ['esito' => 'approvato'])->assertForbidden();
        $this->post("/documenti/{$d->id}/pubblica")->assertForbidden();

        $this->come('dirigente');
        $this->post("/documenti/{$d->id}/pubblica")->assertStatus(422);
        $this->post("/documenti/{$d->id}/esamina", ['esito' => 'restituito'])->assertSessionHasErrors('osservazioni');
        $this->post("/documenti/{$d->id}/esamina", ['esito' => 'restituito', 'osservazioni' => 'Aggiungi i testi'])->assertSessionHasNoErrors();
        $this->come('docente.italiano');
        $this->get("/documenti/{$d->id}")->assertSee('Aggiungi i testi');
        $this->post("/documenti/{$d->id}/consegna")->assertSessionHasNoErrors();
        $this->come('dirigente');
        $this->post("/documenti/{$d->id}/esamina", ['esito' => 'approvato'])->assertSessionHasNoErrors();

        // Approvato ma non pubblicato: la famiglia non lo vede.
        $this->come('genitore1');
        $this->get("/documenti/{$d->id}/pdf")->assertForbidden();
        $this->get('/famiglia/1/documenti')->assertOk()->assertDontSee('Programma svolto');
        $this->come('dirigente');
        $this->post("/documenti/{$d->id}/pubblica")->assertSessionHasNoErrors();
        $this->come('genitore1');
        $this->get('/famiglia/1/documenti')->assertSee('Programma svolto');
        $this->get("/documenti/{$d->id}/pdf")->assertOk();
        $this->get("/documenti/{$d->id}")->assertForbidden();
        $this->come('studente13');
        $this->get("/documenti/{$d->id}/pdf")->assertForbidden();
        $this->come('segreteria');
        $this->get("/documenti/{$d->id}")->assertOk();
        // Se torna al docente non resta pubblicato.
        $this->come('dirigente');
        $this->post("/documenti/{$d->id}/esamina", ['esito' => 'restituito', 'osservazioni' => 'x']);
        $this->come('genitore1');
        $this->get("/documenti/{$d->id}/pdf")->assertForbidden();
    }

    public function test_piano_di_lavoro_riservato_al_personale_interessato(): void
    {
        $d = $this->apri('piano_lavoro', 'SCI', 'docente.scienze');
        $d->update(['stato' => 'bozza']);
        foreach (['docente.matematica' => 403, 'docente.italiano' => 403, 'segreteria' => 403, 'studente1' => 403, 'dirigente' => 200, 'docente.scienze' => 200] as $u => $stato) {
            $this->come($u);
            $this->assertSame($stato, $this->get("/documenti/{$d->id}")->getStatusCode(), $u);
        }
        $d->update(['stato' => 'consegnato']);
        $this->come('docente.italiano');
        $this->get("/documenti/{$d->id}")->assertOk();
        $this->come('docente.matematica');
        $this->get("/documenti/{$d->id}")->assertForbidden();
        $this->post('/documenti', ['tipo' => 'piano_lavoro', 'cattedra_id' => $this->cattedra('SCI')->id])->assertForbidden();
        $d->update(['stato' => 'approvato']);
        $this->come('dirigente');
        $this->post("/documenti/{$d->id}/pubblica")->assertStatus(422);
    }

    public function test_il_vicedirigente_non_approva_i_propri_documenti(): void
    {
        $vice = User::firstWhere('username', 'vicedirigente');
        $c = Cattedra::where('docente_id', $vice->docente->id)->firstOrFail();
        $this->actingAs($vice);
        $this->post('/documenti', ['tipo' => 'relazione_finale', 'cattedra_id' => $c->id]);
        $d = DocumentoDidattico::firstWhere('chiave', "relazione_finale:{$c->id}");
        $d->update(['stato' => 'consegnato']);
        $this->post("/documenti/{$d->id}/esamina", ['esito' => 'approvato'])->assertForbidden();
        $this->come('dirigente');
        $this->post("/documenti/{$d->id}/esamina", ['esito' => 'approvato'])->assertSessionHasNoErrors();
    }

    public function test_solo_file_copie_di_riserva_e_modello_del_dirigente(): void
    {
        Storage::fake('local');
        $d = $this->apri('relazione_finale');
        $prima = $d->testo;
        $this->put("/documenti/{$d->id}", ['testo' => '<p>Nuovo testo</p>']);
        $v = $d->versioni()->firstOrFail();
        $this->assertSame($prima, $v->testo);
        $this->post("/documenti/{$d->id}/ripristina", ['versione' => $v->id])->assertSessionHasNoErrors();
        $this->assertSame($prima, $d->fresh()->testo);

        $m = Modello::create(['tipo' => 'relazione_finale', 'nome' => 'Breve', 'testo' => '<p>Relazione di [docente] in [classe]</p>', 'originale' => '']);
        $this->post("/documenti/{$d->id}/rigenera", ['modello_id' => $m->id])->assertSessionHasNoErrors();
        $this->assertStringContainsString('Manzi', $d->fresh()->testo);
        $verbale = Modello::firstWhere('tipo', 'verbale');
        $this->post("/documenti/{$d->id}/rigenera", ['modello_id' => $verbale->id])->assertSessionHasErrors('modello_id');

        $this->put("/documenti/{$d->id}", ['solo_file' => 1, 'azione' => 'consegna'])->assertSessionHasErrors();
        $this->put("/documenti/{$d->id}", ['solo_file' => 1, 'azione' => 'consegna', 'allegati' => [UploadedFile::fake()->create('relazione.pdf', 20, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->assertSame('consegnato', $d->fresh()->stato);
        $this->get("/documenti/{$d->id}/pdf")->assertNotFound();
        $f = Allegato::where('nome', 'relazione.pdf')->firstOrFail();
        $this->get("/allegati/{$f->id}")->assertOk();
        $this->delete("/documenti/{$d->id}/allegati/{$f->id}")->assertStatus(422);
        $this->come('docente.arte');
        $this->get("/allegati/{$f->id}")->assertForbidden();
    }

    public function test_documento_del_15_maggio_con_contributi(): void
    {
        $d = DocumentoDidattico::firstWhere('tipo', 'documento_maggio');
        $quinta = $d->classe;
        $sci = $this->cattedra('SCI', $quinta->id);
        $this->come('docente.scienze');
        $this->get("/documenti/{$d->id}")->assertOk()->assertSee('Il tuo contributo');
        $this->put("/documenti/{$d->id}", ['testo' => 'x'])->assertForbidden();
        $this->put("/documenti/{$d->id}/contributi/{$sci->id}", ['testo' => '<p>Tettonica delle placche</p>'])->assertSessionHasNoErrors();
        $this->put("/documenti/{$d->id}/contributi/{$this->cattedra('ITA', $quinta->id)->id}", ['testo' => 'x'])->assertForbidden();
        $this->put("/documenti/{$d->id}/contributi/{$this->cattedra('SCI')->id}", ['testo' => 'x'])->assertForbidden();
        $this->come('docente.italiano');
        $this->post("/documenti/{$d->id}/rigenera")->assertSessionHasNoErrors();
        $this->assertStringContainsString('Tettonica delle placche', $d->fresh()->testo);
        $this->put("/documenti/{$d->id}", ['testo' => '<p>Pronto</p>', 'azione' => 'consegna'])->assertSessionHasNoErrors();
        $this->come('docente.scienze');
        $this->put("/documenti/{$d->id}/contributi/{$sci->id}", ['testo' => 'tardi'])->assertStatus(422);
        // Solo per le quinte.
        $this->come('docente.italiano');
        $this->post('/documenti', ['tipo' => 'documento_maggio', 'classe_id' => 1])->assertStatus(422);
    }

    public function test_quadro_scadenze_solleciti(): void
    {
        $this->come('dirigente');
        $this->get('/documenti/quadro')->assertOk()->assertSee('Da esaminare (1)');
        $this->get('/documenti/quadro?classe=1')->assertOk()->assertSee('Restituito')->assertSee('in ritardo');
        $this->put('/documenti/scadenze', ['date' => ['piano_lavoro' => '2026-12-20', 'relazione_finale' => '']])->assertSessionHasNoErrors();
        $this->get('/documenti/quadro?classe=1')->assertDontSee('in ritardo');
        $this->put('/documenti/scadenze', ['date' => ['altro' => '2026-12-20']])->assertSessionHasErrors();
        $this->post('/documenti/quadro/piano_lavoro/sollecita')->assertSessionHasNoErrors();
        $this->get('/documenti/quadro/piano_lavoro/csv')->assertOk();
        $this->get('/documenti/quadro/inesistente/csv')->assertNotFound();
        // Il coordinatore vede solo le sue classi e non fissa scadenze.
        $this->come('docente.matematica');
        $this->get('/documenti/quadro')->assertOk()->assertSee('3')->assertDontSee('Da esaminare');
        $this->assertStringNotContainsString(Classe::find(1)->nome, $this->get('/documenti/quadro/piano_lavoro/csv')->streamedContent());
        $this->put('/documenti/scadenze', ['date' => ['piano_lavoro' => '2026-12-20']])->assertForbidden();
        $this->come('docente.scienze');
        $this->post('/documenti/quadro/piano_lavoro/sollecita')->assertForbidden();
    }

    public function test_osservazioni_visibilita(): void
    {
        $this->come('docente.italiano');
        $this->post('/osservazioni', ['voce' => 'osservazione', 'classe_id' => 1, 'alunno_id' => 1, 'data' => '2026-12-09', 'testo' => 'Molto distratto'])->assertSessionHasNoErrors();
        $o = Osservazione::latest('id')->first();
        $this->assertStringNotContainsString('distratto', DB::table('osservazioni')->where('id', $o->id)->value('testo'));
        $this->assertStringNotContainsString('distratto', LogAttivita::latest('id')->limit(5)->get()->toJson());
        $this->get('/osservazioni?classe=1&alunno=1&dal=2026-12-09&al=2026-12-09')->assertSee('Molto distratto');
        $this->get('/osservazioni?classe=1&alunno=1&dal=2026-12-10')->assertDontSee('Molto distratto');
        $this->get('/osservazioni/riepilogo/1')->assertOk()->assertSee('Molto distratto');
        $this->get('/osservazioni/riepilogo/1/pdf')->assertOk();
        $this->come('docente.matematica');
        $this->get('/osservazioni?classe=1')->assertSee('Molto distratto');
        $this->put("/osservazioni/{$o->id}", ['data' => '2026-12-09', 'testo' => 'x'])->assertForbidden();
        $this->delete("/osservazioni/{$o->id}")->assertForbidden();
        $this->come('segreteria');
        $this->get('/osservazioni')->assertForbidden();
        $this->come('genitore1');
        $this->get('/famiglia/1/note')->assertOk()->assertDontSee('Molto distratto')->assertSee('domande pertinenti')->assertDontSee('La classe lavora bene');
        $this->come('docente.italiano');
        $this->put("/osservazioni/{$o->id}", ['data' => '2026-12-09', 'testo' => 'Più attento', 'visibile_famiglia' => 1])->assertSessionHasNoErrors();
        $this->come('genitore1');
        $this->get('/famiglia/1/note')->assertSee('Più attento');
        $this->come('genitore2');
        $this->get('/famiglia/1/note')->assertForbidden();
    }

    public function test_osservazioni_casi_non_ammessi(): void
    {
        $this->come('docente.italiano');
        $base = ['voce' => 'osservazione', 'classe_id' => 1, 'data' => '2026-12-09', 'testo' => 'x'];
        $this->post('/osservazioni', ['alunno_id' => 13] + $base)->assertSessionHasErrors('alunno_id');
        $this->post('/osservazioni', ['data' => '2026-12-11'] + $base)->assertSessionHasErrors('data');
        $this->post('/osservazioni', ['classe_id' => null] + $base)->assertSessionHasErrors('classe_id');
        // Alla famiglia non arrivano mai osservazioni sulla classe.
        $this->post('/osservazioni', $base + ['visibile_famiglia' => 1])->assertSessionHasNoErrors();
        $this->assertFalse(Osservazione::latest('id')->first()->visibile_famiglia);
        Cattedra::whereHas('docente.user', fn ($q) => $q->where('username', 'docente.arte'))->where('classe_id', 1)->delete();
        $this->come('docente.arte');
        $this->post('/osservazioni', $base)->assertForbidden();
        $this->get('/osservazioni/riepilogo/1')->assertForbidden();
        $this->get('/osservazioni?classe=1')->assertDontSee('La classe lavora bene');
    }

    public function test_appunti_personali_solo_del_docente(): void
    {
        $this->come('docente.italiano');
        $log = LogAttivita::count();
        $this->post('/osservazioni', ['voce' => 'appunto', 'classe_id' => 1, 'alunno_id' => 1, 'data' => '2026-12-09', 'testo' => 'Pensiero segreto', 'visibile_famiglia' => 1])->assertSessionHasNoErrors();
        $a = AppuntoPersonale::latest('id')->first();
        $this->assertStringNotContainsString('segreto', DB::table('appunti_personali')->where('id', $a->id)->value('testo'));
        $this->get('/osservazioni/appunti')->assertSee('Pensiero segreto');
        $this->put("/osservazioni/appunti/{$a->id}", ['data' => '2026-12-09', 'testo' => 'Pensiero segreto 2'])->assertSessionHasNoErrors();
        $this->assertSame($log, LogAttivita::count(), 'gli appunti non lasciano traccia nel registro delle attività');
        foreach (['dirigente', 'docente.matematica', 'vicedirigente'] as $u) {
            $this->come($u);
            foreach (['/osservazioni/appunti', '/osservazioni?classe=1', '/osservazioni/riepilogo/1'] as $url) {
                $this->get($url)->assertOk()->assertDontSee('segreto');
            }
            $this->put("/osservazioni/appunti/{$a->id}", ['data' => '2026-12-09', 'testo' => 'x'])->assertNotFound();
            $this->delete("/osservazioni/appunti/{$a->id}")->assertNotFound();
        }
        $this->come('genitore1');
        $this->get('/famiglia/1/note')->assertDontSee('segreto');
        $this->come('docente.italiano');
        $this->delete("/osservazioni/appunti/{$a->id}")->assertSessionHasNoErrors();
        $this->assertNull(AppuntoPersonale::find($a->id));
    }
}
