<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\Attestato;
use App\Models\Attivita;
use App\Models\Autorizzazione;
use App\Models\CertificazioneCompetenze;
use App\Models\Circolare;
use App\Models\Classe;
use App\Models\Delibera;
use App\Models\DocumentoAlunno;
use App\Models\DocumentoDidattico;
use App\Models\Modulo;
use App\Models\Nota;
use App\Models\Protocollo\Attesa;
use App\Models\Protocollo\Pubblicazione;
use App\Models\Protocollo\Registrazione;
use App\Models\Protocollo\Regola;
use App\Models\Protocollo\Voce;
use App\Models\Richiesta;
use App\Models\Riunione;
use App\Models\Scrutinio;
use App\Models\ScrutinioEsito;
use App\Models\ScrutinioVoto;
use App\Services\ArchivioRegistri;
use App\Services\Competenze;
use App\Services\GestoreScrutinio;
use App\Services\Protocollo;
use App\Services\Sito;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Ogni documento del registro prende il suo numero al momento giusto e finisce nel suo fascicolo. */
class ProtocolloIntegrazioniTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
    }

    private function numero(string $tipo, Model $di): Registrazione
    {
        $r = Registrazione::where(['tipo' => $tipo, 'origine_type' => $di->getMorphClass(), 'origine_id' => $di->id])->get();
        $this->assertCount(1, $r, "$tipo: atteso un solo protocollo. ".Attesa::where('tipo', $tipo)->pluck('errore')->filter()->join(' '));
        $this->assertNotEmpty($r[0]->documenti);
        $this->assertNotNull($r[0]->documenti[0]->contenuto());

        return $r[0];
    }

    public function test_circolare_alla_pubblicazione(): void
    {
        $this->come('segreteria');
        $this->post('/circolari', ['tipo' => 'circolare', 'titolo' => 'Orario delle prove', 'testo' => '<p>Testo</p>', 'destinatari' => ['docenti']]);
        $c = Circolare::latest('id')->first();
        $this->assertSame(0, $c->protocolli()->count(), 'Una bozza non ha numero');
        $this->post("/circolari/{$c->id}/pubblica")->assertSessionHasNoErrors();
        $r = $this->numero('circolare', $c);
        $this->assertSame(['interno', 'I.1', 9999], [$r->verso, $r->voce->codice, $r->conservazione]);
        $this->assertStringStartsWith('Circolari', $r->fascicoli->sole()->oggetto);
        $this->get("/circolari/{$c->id}")->assertSee($r->estremi);
        $this->come('docente.italiano');
        $this->get("/circolari/{$c->id}")->assertSee($r->estremi)->assertDontSee("/protocollo/{$r->id}\"", false);
        $this->get("/circolari/{$c->id}/pdf")->assertOk();
    }

    public function test_regola_proposta_e_regola_spenta(): void
    {
        $this->come('segreteria');
        $prima = Registrazione::count();
        foreach (['proposta' => 1, 'no' => 0] as $modo => $attese) {
            $this->put('/protocollo/impostazioni/documenti/circolare', ['modo' => $modo, 'voce_id' => Voce::trova('I.4')->id, 'fascicola' => 1])->assertSessionHasNoErrors();
            $this->post('/circolari', ['tipo' => 'circolare', 'titolo' => "Con regola $modo", 'testo' => '<p>Testo</p>', 'destinatari' => ['docenti']]);
            $c = Circolare::latest('id')->first();
            $this->post("/circolari/{$c->id}/pubblica")->assertSessionHasNoErrors();
            $this->assertSame($attese, Attesa::where(['tipo' => 'circolare', 'origine_id' => $c->id])->count());
            $this->assertSame($prima, Registrazione::count());
        }
        $a = Attesa::firstWhere('tipo', 'circolare');
        $this->get("/protocollo/nuovo?attesa={$a->id}")->assertOk()->assertSee('Con regola proposta');
        $this->post('/protocollo', ['attesa' => $a->id, 'verso' => 'entrata', 'oggetto' => 'Oggetto corretto', 'voce_id' => $a ? Voce::trova('I.4')->id : null])->assertSessionHasNoErrors();
        $r = $a->fresh()->registrazione;
        $this->assertSame(['interno', 'Oggetto corretto', 'I.4', 'protocollata'], [$r->verso, $r->oggetto, $r->voce->codice, $a->fresh()->stato]);
        $this->assertNotEmpty($r->documenti);
    }

    public function test_ferie_con_risposta_nel_fascicolo_personale(): void
    {
        $u = $this->come('docente.italiano');
        $this->post('/moduli/richieste/nuova/'.Modulo::firstWhere('codice', 'ferie')->id, ['dal' => '2026-12-11', 'al' => '2026-12-14'])->assertSessionHasNoErrors();
        $x = Richiesta::latest('id')->first();
        $r = $this->numero('richiesta_docente', $x);
        $this->assertSame(['entrata', 'VII.4', mb_strtoupper($u->nominativo)], [$r->verso, $r->voce->codice, $r->fascicoli->sole()->oggetto]);
        $this->get("/moduli/richieste/{$x->id}")->assertOk()->assertSee($r->estremi);
        $this->get("/protocollo/{$r->id}/ricevuta")->assertOk();
        $this->come('dirigente');
        $this->post("/moduli/richieste/{$x->id}/decisione", ['esito' => 'accolta'])->assertSessionHasNoErrors();
        $e = $this->numero('esito_docente', $x);
        $this->assertSame('uscita', $e->verso);
        $this->assertTrue($e->collegate->contains($r));
        $this->assertNotNull($r->fresh()->risposta_il);
        // Un collega e una famiglia non arrivano né alla ricevuta né al file.
        foreach (['docente.matematica', 'genitore1'] as $altro) {
            $this->come($altro);
            $this->get("/protocollo/{$r->id}/ricevuta")->assertForbidden();
            $this->get("/protocollo/documenti/{$r->documenti[0]->id}")->assertForbidden();
        }
    }

    public function test_gita_e_richiesta_della_famiglia(): void
    {
        $this->come('docente.matematica');
        $classe = Classe::firstWhere('anno', 1)->id;
        $this->post('/moduli/autorizzazioni', ['tipo' => 'viaggio', 'titolo' => 'Roma', 'dal' => '2026-12-17', 'al' => '2026-12-18', 'scadenza' => '2026-12-16', 'testo' => 'Testo', 'classi' => [$classe]])->assertSessionHasNoErrors();
        $a = Autorizzazione::latest('id')->first();
        $this->post("/moduli/autorizzazioni/{$a->id}/invia")->assertSessionHasNoErrors();
        $chiesta = $this->numero('richiesta_gita', $a);
        $this->assertSame('IV.6', $chiesta->voce->codice);
        $this->come('dirigente');
        $this->post("/moduli/autorizzazioni/{$a->id}/decidi", ['esito' => 'approva'])->assertSessionHasNoErrors();
        $this->assertSame('uscita', $this->numero('esito_gita', $a->fresh())->verso);
        $this->come('genitore1');
        $this->post('/moduli/richieste/nuova/'.Modulo::firstWhere('codice', 'generica')->id, ['alunno_id' => 1, 'risposte' => ['oggetto' => 'Nulla osta', 'testo' => 'Chiedo il nulla osta.']])->assertSessionHasNoErrors();
        $r = $this->numero('richiesta_famiglia', Richiesta::latest('id')->first());
        $this->assertSame(mb_strtoupper(Alunno::find(1)->nominativo), $r->fascicoli->sole()->oggetto);
        $this->get("/protocollo/{$r->id}/ricevuta")->assertOk();
        $this->get("/protocollo/{$r->id}")->assertForbidden();
    }

    public function test_autorizzazione_alla_pubblicazione(): void
    {
        $this->come('dirigente');
        $this->post('/moduli/autorizzazioni', ['tipo' => 'uscita', 'titolo' => 'Teatro', 'dal' => '2026-12-18', 'scadenza' => '2026-12-16', 'inizio' => '09:00', 'fine' => '12:00', 'testo' => '<p>Testo</p>', 'classi' => [Classe::firstWhere('anno', 1)->id]])->assertSessionHasNoErrors();
        $a = Autorizzazione::latest('id')->first();
        $this->post("/moduli/autorizzazioni/{$a->id}/pubblica")->assertSessionHasNoErrors();
        $r = $this->numero('autorizzazione', $a);
        $this->assertSame(['uscita', 'affare'], [$r->verso, $r->fascicoli->sole()->tipo]);
        $this->get("/moduli/autorizzazioni/{$a->id}")->assertSee($r->estremi);
    }

    public function test_documento_del_15_maggio_protocollato_e_portato_sul_sito(): void
    {
        $d = DocumentoDidattico::firstWhere('tipo', 'documento_maggio');
        $d->update(['stato' => 'consegnato', 'testo' => '<p>Documento della classe</p>', 'consegnato_il' => now()]);
        $this->come('dirigente');
        $this->post("/documenti/{$d->id}/esamina", ['esito' => 'approvato'])->assertSessionHasNoErrors();
        $r = $this->numero('documento_maggio', $d->fresh());
        app(Sito::class)->attiva(true);
        $this->get("/documenti/{$d->id}")->assertSee($r->estremi)->assertSee("Pubblica all'albo", false);
        $this->get("/protocollo/{$r->id}?pubblica=1")->assertOk()->assertSee('data-apri', false);
        $this->post("/protocollo/{$r->id}/pubblica", ['posto' => 'albo:Esami', 'titolo' => 'Documento del 15 maggio', 'dal' => '2026-12-10', 'documenti' => [$r->documenti[0]->id]])->assertSessionHasNoErrors();
        auth()->logout();
        $p = Pubblicazione::sole();
        $this->get('/albo-online')->assertSee('Documento del 15 maggio')->assertSee($r->progressivo.'/2026');
        $this->assertStringStartsWith('%PDF', $this->get("/atti/{$p->id}/{$r->documenti[0]->id}")->assertOk()->getContent());
    }

    public function test_albo_e_trasparenza_dal_protocollo(): void
    {
        $this->come('segreteria');
        app(Sito::class)->attiva(true);
        $file = fn ($n) => [['nome' => $n, 'mime' => 'application/pdf', 'contenuto' => "%PDF-1.4\n$n"]];
        $r = app(Protocollo::class)->registra('uscita', 'Bando per la mensa', [...$file('bando.pdf'), ...$file('interno.pdf')], ['corrispondenti' => [['nome' => 'Imprese']]]);
        [$bando, $interno] = $r->documenti()->orderBy('id')->get()->all();
        $dati = ['titolo' => 'Bando mensa', 'dal' => '2026-12-10', 'documenti' => [$bando->id]];
        $this->post("/protocollo/{$r->id}/pubblica", ['posto' => 'albo:Inventata'] + $dati)->assertSessionHasErrors('posto');
        $this->post("/protocollo/{$r->id}/pubblica", ['posto' => 'albo:Bandi di gara'] + $dati)->assertSessionHasNoErrors();
        $this->post("/protocollo/{$r->id}/pubblica", ['posto' => 'albo:Avvisi', 'titolo' => 'Avviso doppio'] + $dati)->assertSessionHasNoErrors();
        $this->post("/protocollo/{$r->id}/pubblica", ['posto' => 'trasparenza:Bilancio preventivo e consuntivo', 'titolo' => 'Programma annuale'] + $dati)->assertSessionHasNoErrors();
        [$a, $b, $t] = Pubblicazione::orderBy('id')->get()->all();
        $this->assertSame([1, 2, null], [$a->numero, $b->numero, $t->numero]);
        $this->assertSame(['2026-12-25', '2031-12-31'], [$a->al->format('Y-m-d'), $t->al->format('Y-m-d')]);
        $this->post("/protocollo/pubblicazioni/{$b->id}/annulla", ['motivo' => 'Errore materiale'])->assertSessionHasNoErrors();
        $this->get('/protocollo/pubblicazioni')->assertOk()->assertSee('Annullata');
        $this->get("/protocollo/{$r->id}")->assertOk()->assertSee('Pubblicato sul sito');
        auth()->logout();
        $this->get('/albo-online')->assertSee('Bando mensa')->assertSee('Errore materiale')->assertDontSee('Programma annuale');
        $this->get('/albo-online?tipologia=Avvisi')->assertDontSee('Bando mensa')->assertSee('Avviso doppio');
        $this->get('/albo-online?q=1/2026')->assertSee('Bando mensa');
        $this->get('/amministrazione-trasparente/bilanci')->assertSee('Programma annuale');
        $this->get("/atti/{$a->id}/{$bando->id}")->assertOk();
        $this->get("/atti/{$a->id}/{$interno->id}")->assertNotFound();
        $this->travelTo('2026-12-28 10:00');
        $this->get('/albo-online')->assertDontSee('Bando mensa');
        $this->get('/albo-online?storico=1')->assertDontSee('Bando mensa');
        $this->get("/atti/{$a->id}/{$bando->id}")->assertNotFound();
        $this->come('docente.italiano');
        $this->post("/protocollo/{$r->id}/pubblica", $dati)->assertForbidden();
        $this->get('/albo-online?storico=1')->assertSee('Bando mensa');
        app(Protocollo::class)->annulla($r, 'Atto sbagliato', 'Autorizzazione 3');
        $this->assertNotNull($t->fresh()->annullata_il);
    }

    private function scrutinio(): Scrutinio
    {
        $classe = Classe::firstWhere('anno', 3);
        $s = app(GestoreScrutinio::class)->apri($classe, anno_corrente()->periodi->firstWhere('finale', true));
        $s->update(['civica_discussa' => true]);
        foreach (app(GestoreScrutinio::class)->alunni($s) as $a) {
            foreach ($classe->materie() as $m) {
                if ($m->tipo !== 'irc' || $a->irc) {
                    ScrutinioVoto::create(['scrutinio_id' => $s->id, 'alunno_id' => $a->id, 'materia_id' => $m->id, 'definitivo' => 7]);
                }
            }
            ScrutinioEsito::create(['scrutinio_id' => $s->id, 'alunno_id' => $a->id, 'comportamento' => 9, 'esito' => 'ammesso', 'credito' => 9]);
        }
        $s->update(['numero_verbale' => 4, 'data' => '2026-12-10', 'ora_inizio' => '15:00', 'ora_fine' => '16:00', 'presidente' => 'Livia Dirigente', 'segretario_id' => $classe->segretario_id, 'verbale' => 'Delibera.']);

        return $s;
    }

    public function test_scrutinio_e_pagelle_una_volta_sola(): void
    {
        $s = $this->scrutinio();
        $quanti = app(GestoreScrutinio::class)->alunni($s)->count();
        CertificazioneCompetenze::create(['scrutinio_id' => $s->id, 'alunno_id' => 13, 'modello' => 'obbligo', 'livelli' => [], 'lingue' => [], 'da_rilasciare' => true]);
        $this->come('dirigente');
        $this->post("/scrutini/{$s->id}/chiudi")->assertSessionHasNoErrors();
        $this->assertSame(1, Attesa::where('tipo', 'competenze')->count(), 'Rilascio deciso prima della chiusura');
        $t = $this->numero('tabellone', $s);
        $v = $this->numero('verbale_scrutinio', $s);
        $this->assertSame('II.2', $v->voce->codice);
        $this->get("/scrutini/{$s->id}")->assertSee($t->estremi)->assertSee($v->estremi);
        $pagelle = fn () => Registrazione::valide()->where('tipo', 'pagella')->count();
        $this->assertSame(0, $pagelle(), 'Prima della pubblicazione la pagella non è definitiva');
        $this->post("/scrutini/{$s->id}/pubblica")->assertSessionHasNoErrors();
        $this->assertSame($quanti, $pagelle(), Attesa::where('tipo', 'pagella')->pluck('errore')->filter()->unique()->join(' '));
        // Revocare e ripubblicare non cambia nulla.
        $this->post("/scrutini/{$s->id}/pubblica");
        $this->post("/scrutini/{$s->id}/pubblica");
        $this->assertSame($quanti, $pagelle());

        $r = app(Protocollo::class)->trova('pagella', $s->fresh(), 'alunno:13');
        $f = $r->fascicoli->sole();
        $this->assertSame(['studente', mb_strtoupper(Alunno::find(13)->nominativo)], [$f->tipo, $f->oggetto]);
        // L'archivio dei registri usa lo stesso file e non crea un secondo protocollo.
        $servizio = app(ArchivioRegistri::class);
        $prima = Registrazione::count();
        foreach (["pagella:{$s->classe_id}:13" => $r, "tabellone:{$s->id}" => $t, "verbale:{$s->id}" => $v] as $chiave => $p) {
            $a = $servizio->crea(anno_corrente(), $servizio->previsti(anno_corrente(), $s->classe)[$chiave]);
            $this->assertSame($p->documenti[0]->sha256, $a->impronta, $chiave);
        }
        $this->assertSame($prima, Registrazione::count());

        // Se si riapre e cambia un voto, la pagella corretta è un documento nuovo; le altre restano.
        $this->post("/scrutini/{$s->id}/riapri");
        ScrutinioVoto::where(['scrutinio_id' => $s->id, 'alunno_id' => 13])->first()->update(['definitivo' => 8]);
        $this->post("/scrutini/{$s->id}/chiudi")->assertSessionHasNoErrors();
        $this->post("/scrutini/{$s->id}/pubblica");
        $this->assertSame($quanti + 1, $pagelle());

        // La segreteria vede il file, il docente di un'altra classe no, la famiglia usa la pagina delle pagelle.
        $this->come('segreteria');
        $this->get("/protocollo/{$r->id}")->assertOk();
        $this->come('genitore13');
        $this->get("/protocollo/documenti/{$r->documenti[0]->id}")->assertForbidden();
        $this->get("/scrutini/{$s->id}/pagella/13")->assertOk();
    }

    public function test_note_e_provvedimenti(): void
    {
        $this->come('docente.italiano');
        $prima = Registrazione::count();
        $dati = ['data' => '2026-12-10', 'tipo' => 'disciplinare', 'testo' => 'Disturba', 'alunni' => [1]];
        $this->post('/registro/1/note', $dati)->assertSessionHasNoErrors();
        $this->assertSame($prima, Registrazione::count(), 'La nota semplice resta nel registro di classe');
        $this->come('dirigente');
        $this->post('/registro/1/note', $dati + ['provvedimento' => 'Ammonizione scritta'])->assertSessionHasNoErrors();
        $n = Nota::latest('id')->first();
        $r = $this->numero('provvedimento', $n);
        $this->assertTrue($r->eRiservata());
        $this->come('segreteria');
        $this->get('/protocollo/registro')->assertOk()->assertDontSee($r->oggetto)->assertSee('Riservato');
        $this->get("/protocollo/{$r->id}")->assertForbidden();
        $this->get('/protocollo/registro?q=Ammonizione')->assertDontSee($r->progressivo);
        $csv = $this->get('/protocollo/registro/csv')->assertOk()->streamedContent();
        $this->assertStringNotContainsString($r->oggetto, $csv);
        $f = $r->fascicoli->sole();
        $this->get("/protocollo/fascicoli/{$f->id}")->assertOk()->assertSee('Documento riservato')->assertDontSee($r->oggetto);
    }

    public function test_riunione_convocazione_verbale_e_delibere(): void
    {
        $r = Riunione::where('stato', 'convocata')->firstOrFail();
        $this->assertSame(1, Registrazione::where(['tipo' => 'convocazione', 'origine_id' => $r->id])->count(), 'La convocazione dimostrativa è già numerata');
        $c = Riunione::where('titolo', 'like', 'Collegio%')->firstOrFail();
        $this->assertSame('in_firma', $c->stato);
        $this->come('dirigente');
        $this->post("/riunioni/{$c->id}/riapri", ['a' => 'termina'])->assertSessionHasNoErrors();
        $v = $this->numero('verbale', $c);
        $this->assertSame('II.3', $v->voce->codice);
        $d = $this->numero('delibera', Delibera::firstWhere('riunione_id', $c->id));
        $this->get("/riunioni/{$c->id}")->assertOk()->assertSee($v->estremi)->assertSee($d->estremi);
        $this->get('/riunioni/delibere')->assertSee($d->estremi);
    }

    public function test_certificazioni_delle_competenze_al_rilascio(): void
    {
        Classe::whereKey(1)->update(['ordine' => 'secondo_grado', 'anno' => 2]);
        $this->come('docente.italiano');
        $s = Scrutinio::create(['classe_id' => 1, 'periodo_id' => anno_corrente()->periodi->firstWhere('finale', true)->id]);
        $this->get('/competenze/1')->assertRedirect();
        $alunni = app(GestoreScrutinio::class)->alunni($s);
        $righe = Competenze::righe('obbligo');
        foreach ($alunni as $a) {
            CertificazioneCompetenze::updateOrCreate(['scrutinio_id' => $s->id, 'alunno_id' => $a->id], ['modello' => 'obbligo', 'livelli' => array_fill_keys(array_keys($righe), 'B'), 'lingue' => array_map(fn () => 'Inglese', array_filter($righe, fn ($r) => isset($r['lingua']))), 'da_rilasciare' => false]);
        }
        $s->update(['stato' => 'chiuso', 'chiuso_il' => now()]);
        $this->come('dirigente');
        $this->post("/scrutini/{$s->id}/competenze/rilascio", ['alunni' => [1]])->assertSessionHasNoErrors();
        $r = $this->numero('competenze', CertificazioneCompetenze::firstWhere(['scrutinio_id' => $s->id, 'alunno_id' => 1]));
        $this->assertSame(['uscita', mb_strtoupper(Alunno::find(1)->nominativo)], [$r->verso, $r->fascicoli->sole()->oggetto]);
        $this->assertSame(1, Registrazione::where('tipo', 'competenze')->count());
    }

    public function test_attestati(): void
    {
        $a = Attivita::firstWhere('titolo', 'Laboratorio di teatro');
        $this->come('docente.arte');
        $this->post("/attivita/{$a->id}/concludi");
        $this->post("/attivita/{$a->id}/attestati", ['alunni' => [1]])->assertSessionHasNoErrors();
        $r = $this->numero('attestato', Attestato::sole());
        $this->assertSame('uscita', $r->verso);
        $this->get("/attivita/{$a->id}")->assertSee($r->estremi);
    }

    public function test_pei_molto_riservato_anche_nel_protocollo(): void
    {
        $this->come('segreteria');
        $this->post('/studenti/1/documenti', ['tipo' => 'PEI', 'titolo' => 'PEI di prova', 'allegati' => [UploadedFile::fake()->createWithContent('pei.pdf', "%PDF-1.4\nprova")]])->assertSessionHasNoErrors();
        $d = DocumentoAlunno::latest('id')->first();
        $r = $this->numero('documento_riservato', $d);
        $this->assertSame([true, 'IV.5'], [$r->riservata, $r->voce->codice]);
        // Come nel fascicolo di oggi: la segreteria deposita ma non rilegge.
        $this->get("/protocollo/{$r->id}")->assertForbidden();
        $this->get("/protocollo/documenti/{$r->documenti[0]->id}")->assertForbidden();
        $this->get('/protocollo/registro')->assertDontSee('PEI -');
        $this->come('docente.scienze');
        $this->get("/protocollo/documenti/{$r->documenti[0]->id}")->assertStatus($d->fresh()->vede(auth()->user()) ? 200 : 403);
        $this->come('genitore2');
        $this->get("/protocollo/documenti/{$r->documenti[0]->id}")->assertForbidden();
        $this->come('dirigente');
        $this->get("/protocollo/{$r->id}")->assertOk();
        $this->get("/protocollo/documenti/{$r->documenti[0]->id}")->assertOk();
        $this->assertDatabaseHas('log_attivita', ['azione' => 'lettura', 'oggetto_id' => $r->documenti[0]->id]);
        // Eliminato dal registro, il documento protocollato resta com'era.
        $this->delete("/studenti/1/documenti/{$d->id}");
        $this->assertStringStartsWith('%PDF', $r->documenti()->first()->contenuto());
    }

    public function test_i_documenti_gia_esistenti_solo_su_richiesta(): void
    {
        $this->come('segreteria');
        Attesa::query()->delete();
        Regola::updateOrCreate(['tipo' => 'evacuazione'], ['modo' => 'proposta', 'fascicola' => true, 'riservata' => false]);
        $prima = Registrazione::count();
        $this->post('/protocollo/impostazioni/documenti/evacuazione/recupera')->assertSessionHasNoErrors();
        $this->assertSame([1, $prima], [Attesa::aperte()->where('tipo', 'evacuazione')->count(), Registrazione::count()]);
        $this->post('/protocollo/impostazioni/documenti/evacuazione/recupera');
        $this->assertSame(1, Attesa::where('tipo', 'evacuazione')->count());
        $this->post('/protocollo/attese/protocolla', ['attese' => Attesa::pluck('id')->all()])->assertSessionHasNoErrors();
        $this->assertSame($prima + 1, Registrazione::count());
        foreach (array_keys(config('protocollo.tipi')) as $tipo) {
            $this->post("/protocollo/impostazioni/documenti/$tipo/recupera")->assertSessionHasNoErrors();
        }
    }
}
