<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\AssenzaDocente;
use App\Models\Avviso as Notifica;
use App\Models\Erasmus\AlunnoEtwinning;
use App\Models\Erasmus\Atto;
use App\Models\Erasmus\Avviso;
use App\Models\Erasmus\Candidatura;
use App\Models\Erasmus\Documento;
use App\Models\Erasmus\Mobilita;
use App\Models\Erasmus\Partecipante;
use App\Models\Erasmus\Progetto;
use App\Models\Erasmus\Scadenza;
use App\Models\Impostazione;
use App\Models\Incarico;
use App\Models\PeriodoEstero;
use App\Models\Protocollo\Attesa;
use App\Models\Protocollo\Registrazione;
use App\Models\Protocollo\Regola;
use App\Models\User;
use App\Services\Erasmus\Contributo;
use App\Support\VociMenu;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use Tests\TestCase;

class ErasmusTest extends TestCase
{
    private function progetto(): Progetto
    {
        return Progetto::firstWhere('tipo', 'ka122');
    }

    private function viaggio(): Mobilita
    {
        return Mobilita::firstOrFail();
    }

    private function id(string $username): int
    {
        return User::firstWhere('username', $username)->id;
    }

    /** Tutte le autorizzazioni date, senza passare dalle pagine. */
    private function autorizza(Mobilita $m): void
    {
        $m->partecipanti()->whereNotNull('alunno_id')->get()->each->update(['autorizzato' => true, 'risposta_il' => now()]);
    }

    public function test_piu_referenti_nominati_dalla_dirigenza_e_chi_non_lo_e_resta_fuori(): void
    {
        $this->come('docente.scienze');
        $this->get('/erasmus')->assertRedirect(route('erasmus.mie'));
        foreach (['progetti/nuovo', 'progetti/1', 'mobilita/1', 'importi', 'etwinning'] as $x) {
            $this->get("/erasmus/$x")->assertForbidden();
        }
        $this->come('dirigente');
        $this->get('/incarichi/nuovo?tipo=erasmus')->assertOk()->assertSee('Referente Erasmus ed eTwinning');
        $this->post('/incarichi', ['tipo' => 'erasmus', 'persone' => [$this->id('docente.scienze')], 'dal' => '2026-12-01'])->assertSessionHasNoErrors();
        $this->assertSame(2, Incarico::attivi()->where('tipo', 'erasmus')->count());
        $this->come('docente.scienze');
        foreach (['', '/progetti/nuovo', '/progetti/1', '/progetti/1/conti', '/mobilita/1', '/importi', '/etwinning'] as $x) {
            $this->get("/erasmus$x")->assertOk();
        }
        $this->assertStringContainsString('erasmus', json_encode(VociMenu::per(auth()->user()), JSON_UNESCAPED_SLASHES));
    }

    public function test_un_progetto_nasce_con_le_cose_da_fare_e_lo_gestisce_anche_il_suo_docente(): void
    {
        $this->come('docente.inglese');
        $dati = ['tipo' => 'ka121', 'stato' => 'attivo', 'titolo' => 'Prova', 'inizio' => '2026-09-01', 'fine' => '2027-08-31', 'contributo' => 10000, 'referente_id' => $this->id('docente.scienze')];
        $this->post('/erasmus/progetti', ['cup' => 'corto'] + $dati)->assertSessionHasErrors('cup');
        $this->post('/erasmus/progetti', $dati)->assertSessionHasNoErrors();
        $p = Progetto::firstWhere('titolo', 'Prova');
        $this->assertGreaterThan(8, $p->scadenze()->count());
        foreach (['', '/partner', '/selezioni', '/mobilita', '/conti', '/documenti'] as $s) {
            $this->get("/erasmus/progetti/{$p->id}$s")->assertOk();
        }
        $this->get("/erasmus/progetti/{$p->id}/studenti")->assertNotFound();
        // Il docente del progetto gestisce il suo, non gli altri.
        $this->come('docente.scienze');
        $this->get("/erasmus/progetti/{$p->id}/conti")->assertOk();
        $this->get("/erasmus/progetti/{$this->progetto()->id}")->assertForbidden();
        $this->post("/erasmus/progetti/{$p->id}/partner", ['nome' => 'Scuola X', 'ruolo' => 'ospitante', 'paese' => 'FR', 'oid' => 'E12345678'])->assertSessionHasNoErrors();
        $this->put("/erasmus/progetti/{$p->id}/persone", ['squadra' => [$this->id('docente.italiano'), $this->id('studente1')]])->assertSessionHasNoErrors();
        $this->assertSame([$this->id('docente.italiano')], $p->persone()->pluck('users.id')->all());
        $this->come('docente.italiano');
        $this->get("/erasmus/progetti/{$p->id}")->assertOk();
        $this->get("/erasmus/progetti/{$p->id}/conti")->assertForbidden();
        $this->post("/erasmus/progetti/{$p->id}/partner", ['nome' => 'Y', 'ruolo' => 'ospitante', 'paese' => 'FR'])->assertForbidden();
    }

    public function test_scadenze_vicine_avvisate_una_volta(): void
    {
        $s = $this->progetto()->scadenze()->whereNull('fatta_il')->first();
        $this->come('segreteria');
        $this->put("/erasmus/progetti/scadenze/{$s->id}", ['titolo' => $s->titolo, 'scade_il' => '2026-12-15'])->assertSessionHasNoErrors();
        $this->assertSame('vicina', $s->fresh()->stato);
        $conta = fn () => Notifica::where(['user_id' => $this->id('docente.inglese'), 'evento' => 'erasmus'])->count();
        $prima = $conta();
        $this->artisan('registro:erasmus')->assertSuccessful();
        $dopo = $conta();
        $this->assertGreaterThan($prima, $dopo);
        $this->artisan('registro:erasmus')->assertSuccessful();
        $this->assertSame($dopo, $conta());
        $this->put("/erasmus/progetti/scadenze/{$s->id}", ['fatta' => 1]);
        $this->assertSame('fatta', $s->fresh()->stato);
        $this->assertSame(0, Scadenza::aperte()->whereKey($s->id)->count());
    }

    public function test_contributo_stimato_con_gli_importi_del_2026(): void
    {
        // Lisbona: gruppo 2, 5 giorni + 2 di viaggio, 3 studenti e un accompagnatore, fascia 500-1999 km.
        $v = app(Contributo::class)->mobilita($this->viaggio()->load('partecipanti'));
        $this->assertEqualsWithDelta(4 * 309, $v['viaggio'], .01);
        $this->assertEqualsWithDelta(3 * 7 * 55 + 7 * 125, $v['soggiorno'], .01);
        $this->assertEqualsWithDelta(300, $v['organizzativo'], .01);
        $this->come('docente.inglese');
        $i = app(Contributo::class)->importi();
        $i['viaggio']['c'][2] = 400;
        $this->put('/erasmus/importi', ['anno' => 2027, 'viaggio' => array_map(fn ($x) => [1 => $x[1], 2 => $x[2]], $i['viaggio']), 'soggiorno' => $i['soggiorno'], 'importi' => $i['importi']])->assertSessionHasNoErrors();
        app()->forgetInstance(Contributo::class);
        Once::flush();
        $this->assertEqualsWithDelta(1600, app(Contributo::class)->mobilita($this->viaggio()->load('partecipanti'))['viaggio'], .01);
        $this->get('/erasmus/importi')->assertOk()->assertSee('Ripristina');
        $this->come('segreteria');
        $this->put('/erasmus/importi', [])->assertForbidden();
    }

    public function test_selezione_dalla_candidatura_alla_mobilita(): void
    {
        $p = $this->progetto();
        $m = $p->mobilita()->create(['tipo' => 'gruppo', 'titolo' => 'Secondo gruppo', 'paese' => 'ES', 'dal' => '2027-03-01', 'al' => '2027-03-05', 'partenza' => '2027-03-01', 'rientro' => '2027-03-05']);
        $this->come('docente.inglese');
        $this->get("/erasmus/progetti/{$p->id}/avvisi/nuovo?mobilita={$m->id}")->assertOk()->assertSee('Motivazione');
        $dati = ['titolo' => 'Dieci giorni in Spagna', 'destinatari' => 'alunni', 'classi' => [1], 'mobilita_id' => $m->id, 'posti' => 1, 'scade_il' => '2026-12-20', 'reclami_giorni' => 5, 'soglia' => 5, 'criteri' => [['nome' => 'Motivazione', 'massimo' => 10], ['nome' => 'Lingua', 'massimo' => 10], ['nome' => '', 'massimo' => '']]];
        $this->post("/erasmus/progetti/{$p->id}/avvisi", $dati)->assertSessionHasNoErrors();
        $a = Avviso::latest('id')->first();
        $this->assertStringContainsString('Dieci giorni in Spagna', $a->testo);
        $this->assertStringNotContainsString('[', strip_tags($a->testo));
        $this->come('studente1');
        $this->get("/erasmus/avvisi/{$a->id}")->assertForbidden();
        $this->come('docente.inglese');
        $this->post("/erasmus/avvisi/{$a->id}/fase/pubblica")->assertSessionHasNoErrors();
        $this->get("/erasmus/avvisi/{$a->id}/modifica")->assertStatus(422);
        // Lo studente minorenne prepara, il genitore conferma.
        $alunno = Alunno::firstWhere('user_id', $this->id('studente1'));
        $alunno->update(['data_nascita' => '2011-05-05']);
        $this->come('studente1');
        $this->get("/erasmus/avvisi/{$a->id}")->assertOk()->assertSee('Invia la candidatura');
        $mia = ['alunno_id' => $alunno->id, 'motivazione' => 'Vorrei partire', 'esigenze' => 'segreto', 'informativa' => 1];
        $this->post("/erasmus/avvisi/{$a->id}/candida", ['informativa' => null] + $mia)->assertSessionHasErrors('informativa');
        $this->post("/erasmus/avvisi/{$a->id}/candida", $mia)->assertSessionHasNoErrors();
        $c = Candidatura::firstWhere('alunno_id', $alunno->id);
        $this->assertNull($c->confermata_il);
        $this->assertStringNotContainsString('segreto', (string) DB::table('erasmus_candidature')->where('id', $c->id)->value('esigenze'));
        $this->post("/erasmus/candidature/{$c->id}/conferma")->assertForbidden();
        $this->come('genitore1');
        $this->post("/erasmus/candidature/{$c->id}/conferma")->assertSessionHasNoErrors();
        $this->assertNotNull($c->fresh()->confermata_il);
        // Un altro candidato, direttamente in archivio.
        $altro = $a->candidature()->create(['alunno_id' => Alunno::where('id', '!=', $alunno->id)->value('id'), 'codice' => 'C9-TEST', 'motivazione' => 'x', 'confermata_il' => now()]);
        $this->travelTo('2026-12-21 10:00');
        $this->come('genitore1');
        $this->post("/erasmus/avvisi/{$a->id}/candida", $mia)->assertStatus(422);
        // Valuta la commissione, non il referente.
        $this->come('docente.inglese');
        $this->put("/erasmus/candidature/{$c->id}", ['punti' => [9, 9]])->assertForbidden();
        $this->come('vicedirigente');
        $this->put("/erasmus/candidature/{$c->id}", ['punti' => [11, 9]])->assertSessionHasErrors('punti.0');
        $this->put("/erasmus/candidature/{$c->id}", ['punti' => [9, 8]])->assertSessionHasNoErrors();
        $this->come('docente.inglese');
        $this->post("/erasmus/avvisi/{$a->id}/fase/graduatoria")->assertSessionHasErrors();
        $this->come('vicedirigente');
        $this->put("/erasmus/candidature/{$altro->id}", ['punti' => [9, 8]])->assertSessionHasNoErrors();
        $this->post("/erasmus/avvisi/{$a->id}/fase/graduatoria")->assertSessionHasErrors();
        $this->put("/erasmus/candidature/{$altro->id}", ['punti' => [9, 8], 'precedenza' => 1]);
        $this->put("/erasmus/candidature/{$c->id}", ['punti' => [9, 8], 'precedenza' => 2]);
        $this->post("/erasmus/avvisi/{$a->id}/fase/graduatoria")->assertSessionHasNoErrors();
        $this->assertSame('riserva', $c->fresh()->esito);
        $this->assertSame('ammesso', $altro->fresh()->esito);
        $this->post("/erasmus/avvisi/{$a->id}/fase/definitiva")->assertSessionHasNoErrors();
        $this->assertTrue($m->partecipanti()->where('alunno_id', $altro->alunno_id)->exists());
        // La famiglia vede il proprio esito, non i nomi degli altri.
        $this->come('genitore1');
        $this->get("/erasmus/avvisi/{$a->id}")->assertOk()->assertSee('Riserva')->assertDontSee($altro->nominativo);
        $this->get("/erasmus/avvisi/{$a->id}/graduatoria")->assertOk();
        $this->assertStringNotContainsString($altro->nominativo, view('pdf.erasmus.graduatoria', ['a' => $a->fresh(), 'elenco' => $a->candidature()->get()])->render());
        $this->get("/erasmus/candidature/{$altro->id}/pdf")->assertForbidden();
        // Chi rinuncia lascia il posto.
        $this->come('docente.inglese');
        $this->post("/erasmus/candidature/{$altro->id}/rinuncia")->assertSessionHasNoErrors();
        $this->assertSame('ammesso', $c->fresh()->esito);
        $this->assertSame([$alunno->id], $m->partecipanti()->pluck('alunno_id')->all());
    }

    public function test_senza_autorizzazione_non_si_conferma_e_con_la_conferma_si_risulta_all_estero(): void
    {
        $m = $this->viaggio();
        $this->come('docente.inglese');
        $this->get("/erasmus/mobilita/{$m->id}")->assertOk()->assertSee('manca l&#039;autorizzazione della famiglia', false);
        $this->post("/erasmus/mobilita/{$m->id}/stato/conferma")->assertSessionHasErrors();
        $this->assertSame('programmata', $m->fresh()->stato);
        $this->autorizza($m);
        $this->post("/erasmus/mobilita/{$m->id}/stato/conferma")->assertSessionHasNoErrors();
        $this->assertSame(3, PeriodoEstero::where('mobilita_id', $m->id)->count());
        $this->assertSame('servizio', AssenzaDocente::where('mobilita_id', $m->id)->sole()->motivo);
        $e = PeriodoEstero::where('mobilita_id', $m->id)->first();
        $this->come('dirigente');
        $this->delete(route('alunni.eliminaEstero', [$e->alunno_id, $e]))->assertStatus(422);
        $this->come('docente.inglese');
        $this->delete('/erasmus/partecipanti/'.$m->partecipanti()->value('id'))->assertStatus(422);
        $this->post("/erasmus/mobilita/{$m->id}/stato/annulla")->assertSessionHasNoErrors();
        $this->assertSame(0, PeriodoEstero::where('mobilita_id', $m->id)->count() + AssenzaDocente::where('mobilita_id', $m->id)->count());
    }

    public function test_chi_e_gia_in_uscita_non_puo_partire(): void
    {
        $m = $this->viaggio();
        $this->autorizza($m);
        PeriodoEstero::create(['alunno_id' => $m->partecipanti()->whereNotNull('alunno_id')->value('alunno_id'), 'dal' => $m->dal, 'al' => $m->al, 'destinazione' => 'Parigi']);
        $this->come('docente.inglese');
        $this->post("/erasmus/mobilita/{$m->id}/stato/conferma")->assertSessionHasErrors();
        $this->assertSame('programmata', $m->fresh()->stato);
    }

    public function test_dati_del_viaggio_cifrati_e_visibili_solo_a_chi_servono(): void
    {
        $m = $this->viaggio();
        $alunno = Alunno::firstWhere('user_id', $this->id('studente1'));
        $alunno->update(['data_nascita' => '2011-05-05']);
        $p = $m->partecipanti()->firstOrCreate(['alunno_id' => $alunno->id]);
        $dati = ['emergenza_nome' => 'Zia Pina', 'emergenza_telefono' => '333000', 'esigenze' => 'allergia alle noci', 'autorizzato' => 1, 'insieme' => 1];
        $this->come('studente1');
        $this->get("/erasmus/partecipanti/{$p->id}")->assertOk();
        $this->put("/erasmus/partecipanti/{$p->id}/viaggio", $dati)->assertForbidden();
        $this->come('genitore1');
        $this->put("/erasmus/partecipanti/{$p->id}/viaggio", ['insieme' => null] + $dati)->assertSessionHasErrors('insieme');
        $this->put("/erasmus/partecipanti/{$p->id}/viaggio", $dati)->assertSessionHasNoErrors();
        $this->assertTrue($p->fresh()->autorizzato);
        $this->assertStringNotContainsString('noci', DB::table('erasmus_partecipanti')->where('id', $p->id)->value('viaggio'));
        $this->assertSame(0, DB::table('log_attivita')->where('dati', 'like', '%noci%')->count());
        $altro = $m->partecipanti()->where('alunno_id', '!=', $alunno->id)->whereNotNull('alunno_id')->first();
        $this->get("/erasmus/partecipanti/{$altro->id}")->assertForbidden();
        $this->get("/erasmus/mobilita/{$m->id}/elenco")->assertForbidden();
        // La segreteria segue la pratica ma non legge i dati di salute.
        $this->come('segreteria');
        $this->get("/erasmus/partecipanti/{$p->id}")->assertOk()->assertDontSee('noci');
        $this->come('docente.inglese');
        $this->get("/erasmus/partecipanti/{$p->id}")->assertOk()->assertSee('noci');
        $this->get("/erasmus/mobilita/{$m->id}/elenco")->assertOk();
        // Cambiando le date le autorizzazioni si chiedono di nuovo.
        $this->put("/erasmus/mobilita/{$m->id}", ['tipo' => 'gruppo', 'titolo' => $m->titolo, 'paese' => 'PT', 'citta' => 'Porto', 'dal' => $m->dal->format('Y-m-d'), 'al' => $m->al->format('Y-m-d')])->assertSessionHasNoErrors();
        $this->assertNull($p->fresh()->autorizzato);
    }

    public function test_atti_documenti_e_protocollo(): void
    {
        $m = $this->viaggio();
        $p = $m->partecipanti()->whereNotNull('alunno_id')->first();
        $this->come('docente.inglese');
        foreach (['accordo', 'contratto', 'risultati', 'attestato'] as $t) {
            $this->post("/erasmus/partecipanti/{$p->id}/atti", ['tipo' => $t])->assertRedirect();
        }
        $this->post("/erasmus/mobilita/{$m->id}/atti", ['tipo' => 'programma'])->assertRedirect();
        $con = $m->partecipanti()->where('ruolo', 'accompagnatore')->first();
        $this->post("/erasmus/partecipanti/{$con->id}/atti", ['tipo' => 'incarico'])->assertRedirect();
        $this->assertSame(6, Atto::count());
        foreach (Atto::all() as $a) {
            $this->assertStringNotContainsString('[', strip_tags($a->testo), $a->tipo);
            $this->get("/erasmus/atti/{$a->id}/modifica")->assertOk();
            $this->get("/erasmus/atti/{$a->id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        }
        $a = Atto::firstWhere('tipo', 'attestato');
        $this->put("/erasmus/atti/{$a->id}", ['testo' => '<p>Bravo</p>', 'emetti' => 1])->assertSessionHasErrors('testo');
        $this->travelTo($m->al->copy()->addDay()->setTime(10, 0));
        $this->put("/erasmus/atti/{$a->id}", ['testo' => '<p>Bravo</p><script>x</script>', 'emetti' => 1])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('script', $a->fresh()->testo);
        $this->assertNotNull($a->fresh()->emesso_il);
        $this->put("/erasmus/atti/{$a->id}", ['testo' => 'altro'])->assertStatus(422);
        $f = UploadedFile::fake()->createWithContent('accordo.pdf', "%PDF-1.4\nprova");
        $this->post("/erasmus/documenti/partecipante/{$p->id}", ['tipo' => 'accordo', 'file' => $f, 'protocolla' => 1])->assertSessionHasNoErrors();
        $d = Documento::sole();
        $this->get("/erasmus/documenti/{$d->id}")->assertOk();
        $this->assertNumerati(['atto_erasmus', 'documento_erasmus']);
        $this->post("/erasmus/documenti/partecipante/{$p->id}", ['tipo' => 'altro', 'file' => UploadedFile::fake()->createWithContent('x.pdf', '<?php echo 1;')])->assertSessionHasErrors('file');
        $this->come('studente2');
        $this->get("/erasmus/documenti/{$d->id}")->assertForbidden();
        $this->post("/erasmus/documenti/progetto/{$this->progetto()->id}", ['tipo' => 'altro', 'file' => $f])->assertForbidden();
        $this->get('/erasmus/atti/'.Atto::firstWhere('tipo', 'incarico')->id.'/pdf')->assertForbidden();
    }

    public function test_conclusione_ed_esportazioni(): void
    {
        $m = $this->viaggio();
        $this->autorizza($m);
        $this->come('docente.inglese');
        $this->post("/erasmus/mobilita/{$m->id}/stato/conferma")->assertSessionHasNoErrors();
        $this->post("/erasmus/mobilita/{$m->id}/concludi", [])->assertStatus(422);
        $this->travelTo($m->rientro->copy()->addDay()->setTime(10, 0));
        $primo = $m->partecipanti()->first();
        $this->post("/erasmus/mobilita/{$m->id}/concludi", ['presenti' => [$primo->id]])->assertSessionHasNoErrors();
        $this->assertSame('conclusa', $m->fresh()->stato);
        $this->assertTrue($primo->fresh()->presente);
        $this->assertSame(1, Partecipante::where('presente', true)->count());
        $this->post("/erasmus/mobilita/{$m->id}/stato/riapri")->assertStatus(422);
        $p = $this->progetto()->id;
        $this->post("/erasmus/progetti/$p/spese", ['voce' => 'viaggio', 'descrizione' => 'Voli', 'data' => '2027-04-01', 'importo' => 900.5, 'mobilita_id' => $m->id])->assertSessionHasNoErrors();
        $this->get("/erasmus/progetti/$p/conti")->assertOk()->assertSee('900,50');
        foreach (['partecipanti', 'spese', 'conti'] as $c) {
            foreach (['csv', 'xlsx', 'pdf'] as $f) {
                $this->get("/erasmus/progetti/$p/esporta/$c/$f")->assertOk();
            }
        }
        $this->delete("/erasmus/progetti/$p")->assertSessionHasErrors();
    }

    public function test_etwinning_con_il_consenso_delle_famiglie(): void
    {
        $e = Progetto::firstWhere('tipo', 'etwinning');
        $alunno = Alunno::firstWhere('user_id', $this->id('studente1'));
        $alunno->update(['data_nascita' => '2011-05-05']);
        $this->come('docente.inglese');
        foreach (['', '/partner', '/studenti', '/qualita', '/documenti'] as $s) {
            $this->get("/erasmus/progetti/{$e->id}$s")->assertOk();
        }
        $this->get("/erasmus/progetti/{$e->id}/mobilita/nuova")->assertNotFound();
        $this->post("/erasmus/progetti/{$e->id}/studenti", ['classe_id' => $alunno->classe->id])->assertSessionHasNoErrors();
        $i = AlunnoEtwinning::firstWhere('alunno_id', $alunno->id);
        $this->assertNull($i->consenso);
        $this->come('studente1');
        $this->get('/erasmus/mie')->assertOk()->assertSee('Lettere dal futuro');
        $this->put("/erasmus/mie/etwinning/{$i->id}", ['consenso' => 1, 'insieme' => 1])->assertForbidden();
        $this->come('genitore1');
        $this->get('/erasmus/mie')->assertSee('Do il consenso');
        $this->put("/erasmus/mie/etwinning/{$i->id}", ['consenso' => 1])->assertSessionHasErrors('insieme');
        $this->put("/erasmus/mie/etwinning/{$i->id}", ['consenso' => 1, 'insieme' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($i->fresh()->consenso);
        $this->assertFalse($i->fresh()->immagini);
        $this->come('docente.inglese');
        $this->put("/erasmus/progetti/{$e->id}/autovalutazione", ['punti' => ['innovazione' => 5, 'risultati' => 4]])->assertSessionHasNoErrors();
        $this->get("/erasmus/progetti/{$e->id}/qualita")->assertSee('Totale: 9 su 30');
        $this->post('/erasmus/etwinning/docenti', ['user_id' => $this->id('docente.scienze'), 'dal' => '2026-01-01'])->assertSessionHasNoErrors();
        $this->post('/erasmus/etwinning/riconoscimenti', ['tipo' => 'ql_nazionale', 'stato' => 'ottenuto', 'data' => '2026-10-01', 'progetto_id' => $e->id])->assertSessionHasNoErrors();
        $this->put('/erasmus/etwinning/scuola', ['dichiarate' => ['esafety', 'visibile', 'promossa', 'finta']])->assertSessionHasNoErrors();
        $this->assertSame(['esafety', 'visibile', 'promossa'], json_decode(impostazione('etwinning_scuola'), true));
        $this->assertStringNotContainsString('class="manca"', $this->get('/erasmus/etwinning')->assertOk()->getContent());
    }

    public function test_avviso_per_i_docenti_con_e_senza_protocollo(): void
    {
        $this->come('docente.inglese');
        $p = $this->progetto();
        $this->post("/erasmus/progetti/{$p->id}/avvisi", ['titolo' => 'Per i docenti', 'destinatari' => 'docenti', 'posti' => 2, 'scade_il' => '2026-12-20', 'reclami_giorni' => 5, 'criteri' => [['nome' => 'Motivazione', 'massimo' => 10]]]);
        $a = Avviso::latest('id')->first();
        $prima = Registrazione::count();
        $this->post("/erasmus/avvisi/{$a->id}/fase/pubblica")->assertSessionHasNoErrors();
        $this->come('docente.scienze');
        $this->post("/erasmus/avvisi/{$a->id}/candida", ['motivazione' => 'Vorrei', 'informativa' => 1])->assertSessionHasNoErrors();
        $this->assertGreaterThanOrEqual($prima, Registrazione::count());
        $c = Candidatura::latest('id')->first();
        $this->get("/erasmus/candidature/{$c->id}/pdf")->assertOk();
        $this->assertNumerati(['avviso_erasmus', 'candidatura_erasmus']);
        $this->post("/erasmus/documenti/candidatura/{$c->id}", ['tipo' => 'titolo', 'file' => UploadedFile::fake()->createWithContent('c.pdf', "%PDF-1.4\nx")])->assertSessionHasNoErrors();
        $this->come('studente1');
        $this->get("/erasmus/avvisi/{$a->id}")->assertForbidden();
        // Con il protocollo spento tutto continua a funzionare, senza numeri.
        Impostazione::scrivi('modulo_protocollo', '0');
        $n = Registrazione::count();
        $this->come('docente.italiano');
        $this->post("/erasmus/avvisi/{$a->id}/candida", ['motivazione' => 'Anche io', 'informativa' => 1])->assertSessionHasNoErrors();
        $this->get("/erasmus/avvisi/{$a->id}")->assertOk();
        $this->assertSame($n, Registrazione::count());
    }

    /** I documenti con la regola automatica hanno il numero e il fascicolo del progetto; nessuno resta fermo per un errore. */
    private function assertNumerati(array $tipi): void
    {
        $this->assertSame([], Attesa::whereIn('tipo', $tipi)->whereNotNull('errore')->pluck('errore', 'tipo')->all());
        foreach ($tipi as $tipo) {
            if (Regola::per($tipo)->modo === 'automatico') {
                $r = Registrazione::where('tipo', $tipo)->latest('id')->first();
                $this->assertNotNull($r, $tipo);
                $this->assertTrue($r->fascicoli->contains(fn ($f) => str_starts_with($f->oggetto, 'Erasmus ed eTwinning')), $tipo);
            }
        }
    }
}
