<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\Impostazione;
use App\Models\Nota;
use App\Models\Protocollo\Attesa;
use App\Models\Protocollo\Documento;
use App\Models\Protocollo\Giornaliero;
use App\Models\Protocollo\Registrazione;
use App\Models\Protocollo\Variazione;
use App\Models\Protocollo\Voce;
use App\Models\User;
use App\Services\ArchivioProtocollo;
use App\Services\Protocollo;
use App\Services\RegistroProtocollo;
use App\Services\Segnatura;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;
use RuntimeException;
use Tests\TestCase;

/** Regole del protocollo: numeri, immodificabilità, annullamento, impronte, registro giornaliero. */
class ProtocolloTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
    }

    public function test_studenti_con_lo_stesso_nome_si_distinguono(): void
    {
        $this->come('segreteria');
        $uno = Alunno::firstOrFail();
        $uno->update(['data_nascita' => '2012-01-15', 'codice_fiscale' => null]);
        $due = Alunno::create(['cognome' => $uno->cognome, 'nome' => $uno->nome, 'data_nascita' => '2012-11-23']);
        $this->get("/protocollo/fascicoli/studente/{$uno->id}")->assertRedirect();
        $note = collect($this->getJson('/protocollo/fascicoli/cerca?q='.urlencode($uno->nominativo))->assertOk()->json())->pluck('nota')->join(' | ');
        $this->assertStringContainsString('15/01/2012', $note);
        $this->assertStringContainsString('23/11/2012', $note);
        $due->update(['codice_fiscale' => 'BTALCA12S63H501F']);
        $r = $this->registra('Domanda', ['corrispondenti' => [Protocollo::persona($due)]]);
        foreach (["/protocollo/{$r->id}", '/protocollo/registro', '/protocollo/fascicoli/cerca?q='.urlencode($uno->nominativo)] as $pagina) {
            $this->get($pagina)->assertOk()->assertSee('BTALCA12S63H501F');
        }
    }

    private function registra(string $oggetto = 'Lettera', array $opzioni = []): Registrazione
    {
        return app(Protocollo::class)->registra('entrata', $oggetto, [['nome' => 'lettera.txt', 'mime' => 'text/plain', 'contenuto' => "Testo di $oggetto"]], $opzioni + ['corrispondenti' => [['nome' => 'Comune']]]);
    }

    public function test_numeri_consecutivi_e_anno_nuovo(): void
    {
        $primo = $this->registra();
        $this->assertSame($primo->numero + 1, $this->registra()->numero);
        $this->assertMatchesRegularExpression('#^\d{7}/2026$#', $primo->numero_completo);
        Carbon::setTestNow('2027-01-02 09:00:00');
        $this->assertSame('0000001/2027', $this->registra()->numero_completo);
    }

    public function test_un_errore_non_lascia_buchi_ne_file(): void
    {
        $prima = $this->registra();
        $file = count(Storage::allFiles());
        try {
            $this->registra('Guasta', ['fascicoli' => [999999]]);
            $this->fail('Doveva fallire');
        } catch (\Throwable) {
        }
        $this->assertCount($file, Storage::allFiles(), 'Il file della registrazione non riuscita va tolto');
        $this->assertSame($prima->numero + 1, $this->registra()->numero);
    }

    public function test_i_dati_essenziali_non_cambiano_e_nulla_si_elimina(): void
    {
        $r = $this->registra();
        foreach (['oggetto' => 'Altro', 'numero' => 99, 'registrata_il' => now()->addDay(), 'verso' => 'uscita', 'mittente_protocollo' => '1'] as $k => $v) {
            try {
                $r->fresh()->update([$k => $v]);
                $this->fail("$k non deve cambiare");
            } catch (LogicException) {
                $this->assertEquals($r->$k, $r->fresh()->$k);
            }
        }
        foreach ([fn () => $r->delete(), fn () => $r->documenti->first()->delete(), fn () => $r->documenti->first()->update(['sha256' => str_repeat('0', 64)]), fn () => $r->soggetti->first()->update(['nome' => 'Altri']), fn () => $r->soggetti->first()->delete()] as $prova) {
            $this->assertThrows($prova, LogicException::class);
        }
    }

    public function test_le_variazioni_ammesse_lasciano_il_valore_di_prima(): void
    {
        $this->come('segreteria');
        $r = $this->registra('Classificata', ['voce' => 'I.1']);
        app(Protocollo::class)->varia($r, ['voce_id' => Voce::trova('II.1')->id]);
        $v = $r->variazioni()->first();
        $this->assertSame('classificazione', $v->cosa);
        $this->assertStringStartsWith('I.1 ', $v->prima);
        $this->assertStringStartsWith('II.1 ', $v->dopo);
        $this->assertThrows(fn () => $v->update(['dopo' => 'x']), LogicException::class);
    }

    public function test_annullamento_leggibile_e_numero_non_riusato(): void
    {
        $u = $this->come('segreteria');
        $r = $this->registra('Sbagliata');
        $this->post("/protocollo/{$r->id}/annulla", ['motivo' => 'Registrata due volte'])->assertSessionHasErrors('provvedimento');
        $this->post("/protocollo/{$r->id}/annulla", ['motivo' => 'Registrata due volte', 'provvedimento' => 'Autorizzazione del 10/12/2026'])->assertSessionHasNoErrors();
        $a = $r->fresh();
        $this->assertNotNull($a->annullata_il);
        $this->assertSame([$u->nominativo, 'Sbagliata'], [$a->annullamento_operatore, $a->oggetto]);
        $this->get("/protocollo/{$r->id}")->assertOk()->assertSee('Registrata due volte')->assertSee('Sbagliata');
        $this->get('/protocollo/registro?stato=annullate')->assertSee('Sbagliata')->assertSee('Annullato');
        $this->assertSame($r->numero + 1, $this->registra()->numero);
        $this->put("/protocollo/{$r->id}", ['voce_id' => null])->assertStatus(422);
        $this->assertThrows(fn () => $a->update(['annullamento_motivo' => 'Altro']), LogicException::class);
    }

    public function test_file_cifrato_con_impronta_controllata(): void
    {
        $d = $this->registra()->documenti->first();
        $this->assertSame(hash('sha256', 'Testo di Lettera'), $d->sha256);
        $this->assertStringNotContainsString('Testo di Lettera', Storage::get($d->percorso));
        $this->assertSame('Testo di Lettera', $d->contenuto());
        // Un file sostituito a mano, anche se cifrato bene, non passa per buono.
        Storage::put($d->percorso, Storage::get(app(ArchivioProtocollo::class)->scrivi('Testo cambiato')));
        $this->assertThrows(fn () => $d->contenuto(), RuntimeException::class);
    }

    public function test_la_stessa_versione_non_prende_due_numeri(): void
    {
        $n = Nota::create(['alunno_id' => 1, 'classe_id' => 1, 'autore_id' => 1, 'data' => today(), 'tipo' => 'disciplinare', 'testo' => 'Testo', 'provvedimento' => 'Richiamo scritto']);
        $p = app(Protocollo::class);
        $uno = $p->evento('provvedimento', $n);
        $this->assertNotNull($uno);
        $this->assertSame($uno->id, $p->evento('provvedimento', $n->fresh())->id);
        $this->assertSame($uno->id, $p->trova('provvedimento', $n)->id);
        $n->update(['provvedimento' => 'Sospensione']);
        $this->assertNull($p->trova('provvedimento', $n));
        $this->assertNotSame($uno->id, $p->evento('provvedimento', $n)->id, 'Una versione diversa è un altro documento');
        // Dopo l'annullamento il numero torna solo se qualcuno lo chiede.
        $n->update(['provvedimento' => 'Richiamo scritto']);
        $p->annulla($uno, 'Errore di persona', 'Autorizzazione 1');
        $this->assertNull($p->evento('provvedimento', $n));
        $this->come('dirigente');
        $this->post("/protocollo/attese/documento/provvedimento/{$n->id}")->assertSessionHasNoErrors();
        $this->assertNotNull($p->trova('provvedimento', $n));
    }

    public function test_se_il_protocollo_automatico_fallisce_il_documento_resta_da_protocollare(): void
    {
        $this->come('dirigente');
        $this->mock(ArchivioProtocollo::class, function ($m) {
            $m->shouldReceive('scrivi')->andThrow(new RuntimeException('Il documento non è stato salvato.'));
            $m->shouldReceive('scarta')->andReturnNull();
        });
        $prima = Registrazione::count();
        $this->post('/registro/1/note', ['data' => '2026-12-10', 'tipo' => 'disciplinare', 'testo' => 'Disturbo', 'alunni' => [1], 'provvedimento' => 'Ammonizione'])->assertSessionHasNoErrors();
        $n = Nota::latest('id')->first();
        $this->assertSame('Ammonizione', $n->provvedimento, 'L\'operazione principale non si perde');
        $this->assertSame($prima, Registrazione::count());
        $a = Attesa::firstWhere(['tipo' => 'provvedimento', 'origine_id' => $n->id]);
        $this->assertSame(['attesa', 1], [$a->stato, $a->tentativi]);
        $this->get('/protocollo')->assertOk()->assertSee('Il documento non è stato salvato.');
        $this->app->forgetInstance(ArchivioProtocollo::class);
        $this->app->bind(ArchivioProtocollo::class, fn () => new ArchivioProtocollo);
        $this->post('/protocollo/attese/protocolla', ['attese' => [$a->id]])->assertSessionHasNoErrors();
        $this->assertSame('protocollata', $a->fresh()->stato);
    }

    public function test_registro_giornaliero(): void
    {
        $oggi = $this->registra('Prima del giorno');
        $this->registra('Seconda');
        $this->artisan('registro:protocollo')->assertSuccessful();
        $this->assertSame(0, Giornaliero::count(), 'Il giorno in corso non è finito');
        Carbon::setTestNow('2026-12-11 00:20:00');
        app(Protocollo::class)->annulla($oggi, 'Doppia registrazione', 'Autorizzazione 2');
        $this->artisan('registro:protocollo')->assertSuccessful();
        $this->artisan('registro:protocollo')->assertSuccessful();
        $g = Giornaliero::sole();
        $this->assertSame(['2026-12-10', Registrazione::max('numero'), Registrazione::count()], [$g->giorno->format('Y-m-d'), $g->ultimo, $g->quante]);
        $this->assertStringStartsWith('%PDF', $g->contenuto());
        $this->assertThrows(fn () => $g->update(['quante' => 0]), LogicException::class);
        // Un giorno con il solo annullamento ha comunque il suo registro; i giorni vuoti no.
        Carbon::setTestNow('2026-12-20 00:20:00');
        $this->artisan('registro:protocollo');
        $this->assertSame(['2026-12-10', '2026-12-11'], Giornaliero::orderBy('giorno')->get()->map(fn ($x) => $x->giorno->format('Y-m-d'))->all());
        $this->assertSame([0, 1], Giornaliero::orderByDesc('giorno')->first()->only(['quante', 'variazioni']) === ['quante' => 0, 'variazioni' => 1] ? [0, 1] : []);
        $this->come('segreteria');
        $this->get("/protocollo/impostazioni/giornalieri/{$g->id}")->assertOk();
        $this->come('docente.italiano');
        $this->get("/protocollo/impostazioni/giornalieri/{$g->id}")->assertForbidden();
    }

    public function test_timbro_foglio_e_segnatura(): void
    {
        $s = app(Segnatura::class);
        $pdf = app(RegistroProtocollo::class)->moduloEmergenza();
        $r = app(Protocollo::class)->registra('uscita', 'Con il PDF', [['nome' => 'a.pdf', 'contenuto' => $pdf]], ['corrispondenti' => [['nome' => 'Rossi & Figli <srl>']], 'voce' => 'I.1']);
        $d = $r->documenti->first();
        $timbrato = $s->timbra($d);
        $this->assertStringStartsWith('%PDF', $timbrato);
        $this->assertNotSame($pdf, $timbrato);
        $this->assertSame($pdf, $d->contenuto(), 'L\'originale resta com\'era');
        $this->assertStringContainsString("Prot. {$r->numero_completo} del 10/12/2026", $s->riga($r));
        $firmato = app(Protocollo::class)->registra('interno', 'Firmato', [['nome' => 'f.pdf', 'contenuto' => $pdf.'/ByteRange [0 1 2 3]']]);
        $this->assertNull($s->timbra($firmato->documenti->first()), 'Un PDF firmato non si tocca');
        $this->assertNull($s->timbra($this->registra()->documenti->first()));
        $this->assertStringStartsWith('%PDF', $s->foglio($r));
        $this->come('segreteria');
        $this->get("/protocollo/{$r->id}/segnatura.xml")->assertStatus(422);
        Impostazione::scrivi('protocollo_ipa', 'istsc_xxis000000');
        Impostazione::scrivi('protocollo_aoo', 'AABC123');
        $xml = new \DOMDocument;
        $this->assertTrue($xml->loadXML($this->get("/protocollo/{$r->id}/segnatura.xml")->assertOk()->streamedContent()));
        $this->assertStringContainsString(base64_encode(hash('sha256', $pdf, true)), $xml->saveXML());
    }

    public function test_solo_assegnatari_persona_e_ufficio(): void
    {
        $r = $this->registra('Da assegnare');
        $doc = User::firstWhere('username', 'docente.italiano');
        $genitore = User::firstWhere('username', 'genitore1');
        $this->come('segreteria');
        $this->post("/protocollo/{$r->id}/assegna", ['persone' => [$doc->id, $genitore->id], 'per' => 'competenza'])->assertSessionHasNoErrors();
        $this->assertSame([$doc->id], $r->assegnazioni()->pluck('user_id')->all(), 'Alle famiglie non si assegna nulla');
        $a = $r->assegnazioni()->first();
        $this->come('docente.italiano');
        $this->get('/protocollo')->assertOk()->assertSee('Da assegnare')->assertDontSee('Carica la posta');
        $this->get("/protocollo/{$r->id}")->assertOk()->assertDontSee('Annulla il protocollo');
        $this->get("/protocollo/documenti/{$r->documenti->first()->id}")->assertOk();
        $this->post("/protocollo/assegnazioni/{$a->id}/prendi")->assertSessionHasNoErrors();
        $this->post("/protocollo/assegnazioni/{$a->id}/togli")->assertForbidden();
        $this->post("/protocollo/assegnazioni/{$a->id}/concludi")->assertSessionHasNoErrors();
        $this->post("/protocollo/assegnazioni/{$a->id}/concludi")->assertStatus(422);
        $this->come('docente.matematica');
        $this->get("/protocollo/{$r->id}")->assertForbidden();
        $this->assertGreaterThanOrEqual(3, Variazione::where('registrazione_id', $r->id)->count());
    }

    public function test_il_numero_si_assegna_solo_in_transazione(): void
    {
        DB::partialMock()->shouldReceive('transactionLevel')->andReturn(0);
        $this->assertThrows(fn () => app(Protocollo::class)->successivo('protocollo', 2026), LogicException::class);
    }

    public function test_titolario_ufficiale_bloccato_e_voci_della_scuola(): void
    {
        $this->come('segreteria');
        $v = Voce::trova('I.1');
        $nome = $v->nome;
        $this->put("/protocollo/impostazioni/titolario/{$v->id}", ['nome' => 'Cambiata', 'conservazione' => 10, 'attiva' => 1])->assertSessionHasNoErrors();
        $this->assertSame([$nome, 10], [$v->fresh()->nome, $v->fresh()->conservazione]);
        $this->post('/protocollo/impostazioni/titolario', ['genitore_id' => $v->id, 'nome' => 'Circolari della sede'])->assertSessionHasNoErrors();
        $this->assertSame('Circolari della sede', Voce::trova('I.1.1')->nome);
        $this->post('/protocollo/impostazioni/titolario', ['genitore_id' => Voce::trova('I')->id, 'nome' => 'Nuova classe'])->assertSessionHasErrors();
        $this->assertNull(Alunno::find(0));
    }

    public function test_file_del_protocollo_non_si_trovano_dal_percorso(): void
    {
        $d = $this->registra()->documenti->first();
        $this->assertInstanceOf(Documento::class, $d);
        $this->assertStringNotContainsString('lettera', $d->percorso);
    }
}
