<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\Classe;
use App\Models\Disposizione;
use App\Models\Iscrizione;
use App\Models\Passaggio;
use App\Models\RegistroArchiviato;
use App\Models\Scrutinio;
use App\Models\ScrutinioEsito;
use App\Models\User;
use App\Services\ArchivioRegistri;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Once;
use Tests\TestCase;

class NuovoAnnoTest extends TestCase
{
    private const DATI = ['nome' => '2027/2028', 'inizio' => '2027-09-13', 'fine' => '2028-06-08', 'fine_primo' => '2028-01-31', 'cattedre' => 1];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
    }

    private function prepara(): AnnoScolastico
    {
        $this->come('dirigente');
        $this->post('/impostazioni/nuovo-anno', self::DATI)->assertSessionHasNoErrors()->assertRedirect(route('passaggio.index'));

        return AnnoScolastico::firstWhere('nome', '2027/2028');
    }

    /** Chiude lo scrutinio finale di tutte le classi: tutti ammessi, salvo gli esiti indicati per studente. */
    private function scrutina(array $esiti = [], bool $pubblica = false): void
    {
        $finale = anno_corrente()->periodi->firstWhere('finale', true);
        foreach (Classe::correnti()->get() as $c) {
            $s = Scrutinio::create(['classe_id' => $c->id, 'periodo_id' => $finale->id, 'stato' => 'chiuso', 'chiuso_il' => now(), 'pubblicato_il' => $pubblica ? now() : null]);
            foreach ($c->iscrizioni()->whereNull('al')->pluck('alunno_id') as $a) {
                ScrutinioEsito::create(['scrutinio_id' => $s->id, 'alunno_id' => $a, 'comportamento' => 9, 'esito' => $esiti[$a] ?? ($c->terminale() ? 'ammesso_esame' : 'ammesso')]);
            }
        }
    }

    private function estate(): void
    {
        Carbon::setTestNow('2027-08-20 10:00:00');
        Once::flush();
    }

    private function alunnoDi(int $anno): Alunno
    {
        return Classe::correnti()->reorder()->where('anno', $anno)->has('iscrizioni')->firstOrFail()->iscrizioni()->whereNull('al')->firstOrFail()->alunno;
    }

    public function test_la_preparazione_crea_le_classi_e_non_cambia_l_anno_in_corso(): void
    {
        $prima = Iscrizione::whereNull('al')->count();
        $n = $this->prepara();
        $this->assertSame('2026/2027', AnnoScolastico::firstWhere('corrente', true)->nome);
        $this->assertSame($prima, Iscrizione::whereNull('al')->count());
        $this->assertSame($prima, Passaggio::count());
        $this->assertSame(2, $n->periodi()->count());
        foreach (Classe::where('anno_scolastico_id', 1)->get() as $c) {
            $dopo = $n->classi()->where('precedente_id', $c->id)->first();
            $this->assertSame($c->terminale(), $dopo === null);
            if ($dopo) {
                $this->assertSame([$c->anno + 1, $c->sezione, $c->indirizzo_id], [$dopo->anno, $dopo->sezione, $dopo->indirizzo_id]);
            }
        }
        $this->get('/impostazioni/nuovo-anno')->assertOk()->assertSee('In preparazione')->assertDontSee('Attiva il 2027/2028');
        $this->get('/classi')->assertOk();
        $this->post('/impostazioni/nuovo-anno', self::DATI)->assertStatus(422);
        $this->post('/impostazioni/nuovo-anno/attiva', ['conferma' => '2027/2028'])->assertSessionHasErrors('anno');
    }

    public function test_le_cattedre_dei_docenti_a_termine_restano_scoperte(): void
    {
        $k = Classe::correnti()->reorder()->where('anno', 1)->first()->cattedre()->where('tipo', 'titolare')->with('docente')->get()->first(fn ($k) => ! $k->docente->tempo_determinato);
        $n = $this->prepara();
        $this->assertTrue($n->classi()->where('anno', 1)->whereHas('cattedre', fn ($q) => $q->where('docente_id', $k->docente_id)->where('materia_id', $k->materia_id))->exists());
        $this->assertFalse($n->classi()->whereHas('cattedre.docente', fn ($q) => $q->where('tempo_determinato', true))->exists());
        $this->assertFalse($n->classi()->whereHas('cattedre', fn ($q) => $q->where('tipo', 'sostegno'))->exists());
    }

    public function test_gli_esiti_decidono_la_destinazione_e_la_scelta_a_mano_resta(): void
    {
        [$ripete, $sospeso] = Classe::correnti()->reorder()->where('anno', 1)->first()->iscrizioni()->whereNull('al')->take(2)->get()->all();
        $this->scrutina([$ripete->alunno_id => 'non_ammesso', $sospeso->alunno_id => 'sospeso']);
        $n = $this->prepara();
        $p = fn ($i) => Passaggio::with('classe')->firstWhere('alunno_id', $i->alunno_id);
        $this->assertSame(['ripete', 1], [$p($ripete)->esito, $p($ripete)->classe->anno]);
        $this->assertSame(['sospeso', null], [$p($sospeso)->esito, $p($sospeso)->classe]);
        $seconda = $n->classi()->firstWhere('precedente_id', $sospeso->classe_id);
        $this->get("/impostazioni/nuovo-anno/classe/{$sospeso->classe_id}")->assertOk()->assertSee('Giudizio sospeso');
        $this->post("/impostazioni/nuovo-anno/classe/{$sospeso->classe_id}", ['passaggi' => [$p($sospeso)->id], 'destinazione' => $sospeso->classe_id])->assertSessionHasErrors('destinazione');
        $this->post("/impostazioni/nuovo-anno/classe/{$sospeso->classe_id}", ['passaggi' => [$p($sospeso)->id], 'destinazione' => $seconda->id])->assertSessionHasNoErrors();
        $this->post('/impostazioni/nuovo-anno/aggiorna')->assertSessionHasNoErrors();
        $this->assertSame(['promosso', $seconda->id], [$p($sospeso)->esito, $p($sospeso)->classe_id]);
        $this->delete("/impostazioni/nuovo-anno/classi/{$seconda->id}")->assertSessionHasNoErrors();
        $this->assertTrue($p($sospeso)->incompleto());
    }

    public function test_l_esito_integrativo_vale_solo_dopo_la_chiusura(): void
    {
        $a = $this->alunnoDi(3);
        $this->scrutina([$a->id => 'sospeso']);
        $e = ScrutinioEsito::firstWhere('alunno_id', $a->id);
        $e->update(['esito_integrativo' => 'ammesso']);
        $this->prepara();
        $this->assertSame('sospeso', Passaggio::firstWhere('alunno_id', $a->id)->esito);
        Scrutinio::find($e->scrutinio_id)->update(['integrativo_chiuso_il' => now()]);
        $this->post('/impostazioni/nuovo-anno/aggiorna');
        $this->assertSame('promosso', Passaggio::firstWhere('alunno_id', $a->id)->esito);
    }

    public function test_attivazione_e_annullamento(): void
    {
        $terza = $this->alunnoDi(3);
        $quinta = $this->alunnoDi(5);
        $this->scrutina();
        $n = $this->prepara();
        $iscritti = Iscrizione::whereNull('al')->orderBy('id')->get(['id', 'alunno_id', 'classe_id', 'gruppo_id'])->toArray();
        $disposizioni = Disposizione::count();
        $attivi = User::where('attivo', true)->orderBy('id')->pluck('id')->all();
        $this->estate();
        $this->post('/impostazioni/nuovo-anno/attiva', ['conferma' => 'boh'])->assertSessionHasErrors('conferma');
        $this->come('segreteria');
        $this->post('/impostazioni/nuovo-anno/attiva', ['conferma' => '2027/2028'])->assertForbidden();
        $this->come('dirigente');
        $this->get('/impostazioni/nuovo-anno')->assertOk()->assertSee('Attiva il 2027/2028');
        $this->post('/impostazioni/nuovo-anno/attiva', ['conferma' => '2027/2028', 'disattiva' => 1])->assertSessionHasNoErrors();
        Once::flush();
        $this->assertSame($n->id, anno_corrente()->id);
        $this->assertSame(4, $terza->fresh()->classe->anno);
        $this->assertNull($quinta->fresh()->classe);
        $this->assertSame('Fine anno scolastico', $quinta->iscrizioni()->first()->motivo_uscita);
        $this->assertFalse($quinta->user->fresh()->attivo);
        $this->assertTrue($terza->user->fresh()->attivo);
        $this->assertSame(0, Disposizione::count());
        foreach (['/', '/classi', '/studenti', '/cattedre', '/registro', '/orari', '/scrutini', '/sostituzioni', '/impostazioni/calendario', '/impostazioni/nuovo-anno', '/archivio'] as $url) {
            $this->get($url)->assertOk();
        }
        // Tornare indietro rimette tutto com'era.
        $this->post('/impostazioni/nuovo-anno/annulla')->assertSessionHasNoErrors();
        Once::flush();
        $this->assertSame('2026/2027', anno_corrente()->nome);
        $this->assertSame($iscritti, Iscrizione::whereNull('al')->orderBy('id')->get(['id', 'alunno_id', 'classe_id', 'gruppo_id'])->toArray());
        $this->assertSame($disposizioni, Disposizione::count());
        $this->assertSame($attivi, User::where('attivo', true)->orderBy('id')->pluck('id')->all());
        $this->get('/impostazioni/nuovo-anno')->assertOk()->assertSee('In preparazione');
    }

    public function test_non_si_annulla_dopo_il_primo_uso(): void
    {
        $a = $this->alunnoDi(3);
        $this->scrutina();
        $this->prepara();
        $this->estate();
        $this->post('/impostazioni/nuovo-anno/attiva', ['conferma' => '2027/2028'])->assertSessionHasNoErrors();
        $c = $a->fresh()->classe;
        $c->scrutini()->create(['periodo_id' => $c->annoScolastico->periodi()->first()->id, 'stato' => 'aperto']);
        $this->post('/impostazioni/nuovo-anno/annulla')->assertSessionHasErrors('anno');
        // Con studenti iscritti l'anno non si cambia più dal calendario.
        $this->post('/impostazioni/anni/1/corrente')->assertSessionHasErrors();
        $this->assertTrue($c->annoScolastico->fresh()->corrente);
    }

    public function test_chi_si_iscrive_dopo_la_preparazione_blocca_l_attivazione_se_senza_esito(): void
    {
        $this->scrutina();
        $this->prepara();
        $nuovo = Alunno::create(['cognome' => 'Zorzi', 'nome' => 'Ada', 'data_nascita' => '2010-01-01']);
        Iscrizione::create(['alunno_id' => $nuovo->id, 'classe_id' => Classe::correnti()->reorder()->where('anno', 1)->first()->id, 'dal' => '2027-05-01']);
        $this->estate();
        $this->post('/impostazioni/nuovo-anno/attiva', ['conferma' => '2027/2028'])->assertSessionHasErrors('anno');
        $this->assertSame('2026/2027', AnnoScolastico::firstWhere('corrente', true)->nome);
    }

    public function test_la_bozza_si_elimina_senza_toccare_l_anno_in_corso(): void
    {
        $classi = Classe::count();
        $iscritti = Iscrizione::count();
        $n = $this->prepara();
        $this->delete('/impostazioni/nuovo-anno')->assertSessionHasNoErrors();
        $this->assertNull($n->fresh());
        $this->assertSame([$classi, $iscritti, 0], [Classe::count(), Iscrizione::count(), Passaggio::count()]);
    }

    public function test_archivio_cifrato_con_impronta_e_permessi(): void
    {
        $this->scrutina(pubblica: true);
        $s = app(ArchivioRegistri::class);
        $terza = Classe::correnti()->reorder()->where('anno', 3)->first();
        $anno = anno_corrente();
        $previsti = $s->previsti($anno, $terza);
        foreach (['classe', 'docente', 'tabellone', 'verbale', 'pagella'] as $tipo) {
            $voce = $previsti->firstWhere('tipo', $tipo);
            $this->assertNotNull($voce, $tipo);
            $r = $s->crea($anno, $voce);
            $this->assertStringStartsWith('%PDF', $s->leggi($r));
            $this->assertStringNotContainsString('%PDF', Storage::get($r->percorso));
        }
        $per = fn ($tipo) => RegistroArchiviato::firstWhere('tipo', $tipo);
        // Rifare un documento sostituisce il file, senza lasciare quello vecchio.
        $s->crea($anno, $previsti->firstWhere('tipo', 'classe'));
        $this->assertCount(RegistroArchiviato::count(), Storage::allFiles('archivio'));

        $this->come('segreteria');
        $this->get('/archivio')->assertOk()->assertDontSee('Crea i documenti');
        $this->get("/archivio/{$per('pagella')->id}/pdf")->assertOk();
        $this->get("/archivio/{$per('docente')->id}/pdf")->assertForbidden();
        $this->post("/archivio/{$anno->id}/crea")->assertForbidden();
        $zip = $this->get("/archivio/{$anno->id}/classe/{$terza->id}/zip")->assertOk();
        $this->assertStringEndsWith('.zip', $zip->headers->get('content-disposition') ? trim(explode('filename=', $zip->headers->get('content-disposition'))[1], '"') : '');

        $titolare = $per('docente')->docente;
        $this->actingAs($titolare->user);
        $this->get('/archivio')->assertOk()->assertSee($per('docente')->titolo);
        $this->get("/archivio/{$per('docente')->id}/pdf")->assertOk();
        $this->get("/archivio/{$per('classe')->id}/pdf")->assertForbidden();
        $altro = User::where('ruolo', 'docente')->whereKeyNot($titolare->user_id)->whereHas('docente', fn ($q) => $q->where('tempo_determinato', false))->first();
        $this->actingAs($altro)->get("/archivio/{$per('docente')->id}/pdf")->assertForbidden();

        $alunno = $per('pagella')->alunno;
        $this->actingAs($alunno->user)->get("/archivio/{$per('pagella')->id}/pdf")->assertOk();
        $this->get("/archivio/{$per('tabellone')->id}/pdf")->assertForbidden();
        $this->get('/archivio')->assertForbidden();
        $estraneo = User::where('ruolo', 'studente')->whereKeyNot($alunno->user_id)->first();
        $this->actingAs($estraneo)->get("/archivio/{$per('pagella')->id}/pdf")->assertForbidden();
        Scrutinio::query()->update(['pubblicato_il' => null]);
        $this->actingAs($alunno->user)->get("/archivio/{$per('pagella')->id}/pdf")->assertForbidden();
    }

    public function test_un_file_alterato_non_si_scarica(): void
    {
        $s = app(ArchivioRegistri::class);
        $r = $s->crea(anno_corrente(), $s->previsti(anno_corrente())->firstWhere('tipo', 'classe'));
        Storage::put($r->percorso, Crypt::encryptString('altro'));
        $this->come('dirigente');
        $this->get("/archivio/{$r->id}/pdf")->assertStatus(500);
    }

    public function test_le_copie_fatte_durante_l_anno_si_rifanno_alla_fine(): void
    {
        $s = app(ArchivioRegistri::class);
        $anno = anno_corrente();
        $c = Classe::correnti()->first();
        $voce = $s->previsti($anno, $c)->firstWhere('tipo', 'classe');
        $s->crea($anno, $voce);
        $this->assertArrayNotHasKey($voce['chiave'], $s->mancanti($anno, $c)->all());
        $this->estate();
        $this->assertArrayHasKey($voce['chiave'], $s->mancanti($anno, $c)->all());
        $s->crea($anno, $voce);
        $this->assertArrayNotHasKey($voce['chiave'], $s->mancanti($anno, $c)->all());
    }

    public function test_solo_la_gestione_prepara_il_nuovo_anno(): void
    {
        foreach (['docente.italiano', 'genitore1'] as $u) {
            $this->come($u);
            $this->get('/impostazioni/nuovo-anno')->assertForbidden();
            $this->post('/impostazioni/nuovo-anno', self::DATI)->assertForbidden();
        }
        $this->come('segreteria');
        $this->get('/impostazioni/nuovo-anno')->assertOk();
    }
}
