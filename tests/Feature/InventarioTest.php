<?php

namespace Tests\Feature;

use App\Enums\Ruolo;
use App\Models\Aula;
use App\Models\Impostazione;
use App\Models\Incarico;
use App\Models\Inventario\Discarico;
use App\Models\Inventario\Registro;
use App\Models\Inventario\Ricognizione;
use App\Models\Inventario\Segnalazione;
use App\Models\Inventario\Variazione;
use App\Models\Magazzino\Bene;
use App\Models\Plesso;
use App\Models\Protocollo\Registrazione;
use App\Models\User;
use App\Services\DocumentiInventario;
use App\Services\Inventario;
use App\Services\Magazzino;
use App\Support\Collegamento;
use App\Support\Etichette;
use App\Support\VociMenu;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Once;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class InventarioTest extends TestCase
{
    /** Le prove partono senza l'inventario dimostrativo e senza il suo DSGA. */
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['variazioni', 'rilievi', 'ricognizioni', 'discarichi_beni', 'discarichi', 'segnalazioni'] as $t) {
            DB::table("inventario_$t")->delete();
        }
        DB::table('magazzino_beni')->whereNotNull('registro_id')->delete();
        DB::table('inventario_registri')->delete();
        Incarico::where('tipo', 'dsga')->delete();
        User::create(['username' => 'dsga', 'cognome' => 'Contabile', 'nome' => 'Ada', 'password' => 'Registro2026', 'ruolo' => Ruolo::Ata, 'attivo' => true, 'cambio_password' => false]);
    }

    private function incarica(string $username, string $tipo, ?string $sede = null): User
    {
        $u = User::firstWhere('username', $username);
        Incarico::create(['anno_scolastico_id' => anno_corrente()->id, 'tipo' => $tipo, 'sede' => $sede, 'user_id' => $u->id, 'dal' => '2026-09-01']);

        return $u;
    }

    private function dsga(): User
    {
        $this->incarica('dsga', 'dsga');

        return $this->come('dsga');
    }

    private function servizio(): Inventario
    {
        return app(Inventario::class);
    }

    private function dirigente(): User
    {
        $u = User::firstWhere('username', 'dirigente');
        $this->actingAs($u);

        return $u;
    }

    private function iscrivi(float $valore = 500, int $quanti = 1, string $data = '2026-01-10')
    {
        return $this->servizio()->iscrivi($this->servizio()->registro('mobili', [], '2026-01-01'), ['nome' => 'Proiettore', 'categoria' => 'Informatica', 'valore' => $valore, 'provenienza' => 'acquisto', 'titolo_provenienza' => 'Fattura 12', 'acquistato_il' => '2024-01-10'], $data, $quanti);
    }

    private function rifiutata(callable $fai, string $testo): void
    {
        try {
            $fai();
        } catch (ValidationException $e) {
            $this->assertStringContainsString($testo, implode(' ', $e->validator->errors()->all()));

            return;
        }
        $this->fail("Doveva essere rifiutata: $testo");
    }

    public function test_numeri_senza_salti_soglia_e_ordine_di_data(): void
    {
        $this->dirigente();
        $this->assertSame([1, 2, 3], $this->iscrivi(quanti: 3)->pluck('numero_inventario')->all());
        $this->rifiutata(fn () => $this->iscrivi(200), 'Fino a 200 euro');
        $this->rifiutata(fn () => $this->iscrivi(data: '2026-01-09'), 'in ordine di data');
        $this->rifiutata(fn () => $this->iscrivi(data: '2099-01-01'), 'futura');
        $this->assertSame([4], $this->iscrivi()->pluck('numero_inventario')->all());
        $this->assertSame(4, Registro::first()->ultimo_numero);
    }

    public function test_i_dati_inventariati_e_le_scritture_non_si_toccano_di_nascosto(): void
    {
        $this->dirigente();
        $b = $this->iscrivi()->first();
        foreach ([fn () => $b->update(['valore' => 1]), fn () => $b->fresh()->delete(), fn () => Variazione::first()->update(['valore' => 1]), fn () => Variazione::first()->delete()] as $fai) {
            try {
                $fai();
                $this->fail('Doveva essere vietato.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
        $b = $b->fresh();
        $b->update(['posto' => 'Armadio 3']);
        $this->servizio()->correggi($b, ['valore' => 450, 'nome' => 'Proiettore'], 'prezzo sbagliato', '2026-02-01');
        $this->assertSame(['450.00', '-50.00'], [$b->fresh()->valore, Variazione::latest('id')->first()->variazione]);
    }

    public function test_discarico_per_furto_solo_completo_e_solo_dal_dirigente(): void
    {
        $u = $this->dirigente();
        $b = $this->iscrivi()->first();
        $d = $this->servizio()->preparaDiscarico(collect([$b]), 'furto');
        $this->rifiutata(fn () => $this->servizio()->emettiDiscarico($d, '5', '2026-03-01', $u), 'denuncia');
        $d->update(['motivazione' => 'Furto nella notte', 'responsabilita' => 'esclusa', 'responsabilita_testo' => 'Porte chiuse', 'denuncia' => 'Carabinieri, n. 3', 'relazione_dsga' => 'Relazione']);
        $this->assertSame(['La copia della denuncia fra gli allegati'], $this->servizio()->mancaAlDiscarico($d->fresh()));
        $d->allegati()->create(['nome' => 'denuncia.pdf', 'percorso' => 'x', 'mime' => 'application/pdf', 'dimensione' => 1]);
        $this->servizio()->emettiDiscarico($d->fresh(), '5', '2026-03-01', $u);
        $this->assertNotNull($b->fresh()->dismesso_il);
        $s = $this->servizio()->situazione('2026-02-01', '2026-12-31')->first();
        $this->assertSame([500.0, 0.0, 500.0, 0.0, 0], [$s['inizio'], $s['aumenti'], $s['diminuzioni'], $s['fine'], $s['beni']]);
        $this->assertSame([2], $this->iscrivi(data: '2026-04-01')->pluck('numero_inventario')->all()); // il numero 1 non si riusa
    }

    public function test_rinnovo_apre_un_nuovo_inventario_con_i_valori_ammortizzati(): void
    {
        $this->dirigente();
        $beni = $this->iscrivi(quanti: 2);
        Impostazione::scrivi('inventario_ammortamenti', json_encode(['Informatica' => 20]));
        $this->assertSame(300.0, Inventario::valoreAmmortizzato($beni[0]->fresh(), Carbon::parse('2026-06-01')));
        $x = $this->servizio()->apriRicognizione('rinnovo', ['dal' => '2026-06-01']);
        $this->rifiutata(fn () => $this->servizio()->chiudiRicognizione($x, '2026-06-10'), '2 beni da controllare');
        $x->rilievi()->get()->each->update(['esito' => 'trovato', 'valore_nuovo' => 300]);
        $x->update(['commissione' => ['A', 'B', 'C']]);
        $this->servizio()->chiudiRicognizione($x, '2026-06-10');
        [$vecchio, $nuovo] = Registro::orderBy('id')->get()->all();
        $this->assertNotNull($vecchio->chiuso_il);
        $this->assertSame([$vecchio->id, 2], [$nuovo->precedente_id, $nuovo->ultimo_numero]);
        $s = $this->servizio()->situazione('2026-01-01', '2026-12-31');
        $this->assertSame([[0.0, 0], [600.0, 2]], $s->map(fn ($r) => [$r['fine'], $r['beni']])->all());
        $this->assertSame('2036-06-10', $this->servizio()->scadenze()['rinnovo']->format('Y-m-d'));
    }

    public function test_ogni_rotta_ha_il_suo_permesso(): void
    {
        $this->dirigente();
        $b = $this->iscrivi()->first();
        $d = $this->servizio()->preparaDiscarico(collect([$b]), 'furto');
        $a = $d->allegati()->create(['nome' => 'x.pdf', 'percorso' => 'x', 'mime' => 'application/pdf', 'dimensione' => 1]);
        $x = $this->servizio()->apriRicognizione('periodica', ['dal' => '2026-03-01']);
        $rilievo = $x->rilievi()->first();
        $r = $b->registro_id;
        $segnalazione = Segnalazione::create(['sede' => 'Centro', 'testo' => 'Prova', 'autore' => 'Tizio']);
        $base = '/magazzino/inventario';
        $letture = ['', "/registri/$r", "/registri/$r/esporta/csv", "/registri/$r/giornale/xlsx", '/situazione', '/situazione/xlsx', '/discarichi', "/discarichi/{$d->id}", "/discarichi/{$d->id}/pdf/provvedimento", '/ricognizioni', "/ricognizioni/{$x->id}", "/ricognizioni/{$x->id}/verbale", '/segnalazioni', '/segnalazioni/prospetto?dal=2026-01-01&al=2026-12-31'];
        $pagine = ['/iscrivi', '/impostazioni', '/riporto', '/riporto/modello/csv', '/discarichi/nuovo'];
        $scritture = [['post', '/iscrivi'], ['post', "/beni/{$b->id}/correggi"], ['post', "/beni/{$b->id}/annulla"], ['put', '/impostazioni'], ['post', '/riporto'], ['post', '/riporto/conferma'],
            ['post', '/discarichi'], ['put', "/discarichi/{$d->id}"], ['delete', "/discarichi/{$d->id}"], ['post', "/discarichi/{$d->id}/allegati"], ['delete', "/discarichi/{$d->id}/allegati/{$a->id}"], ['post', "/discarichi/{$d->id}/protocolla"], ['post', "/discarichi/{$d->id}/emetti"],
            ['post', '/ricognizioni'], ['put', "/ricognizioni/{$x->id}"], ['post', "/ricognizioni/{$x->id}/rilievi/{$rilievo->id}"], ['delete', "/ricognizioni/{$x->id}/rilievi/{$rilievo->id}"], ['post', "/ricognizioni/{$x->id}/trovati"], ['post', "/ricognizioni/{$x->id}/non-iscritto"],
            ['post', "/ricognizioni/{$x->id}/calcola"], ['post', "/ricognizioni/{$x->id}/aggiungi-nuovi"], ['post', "/ricognizioni/{$x->id}/chiudi"], ['post', "/ricognizioni/{$x->id}/protocolla"], ['post', "/segnalazioni/{$segnalazione->id}/esito"]];

        foreach (['studente1', 'genitore1', 'docente.italiano'] as $chi) {
            $this->come($chi);
            foreach ([...$letture, ...$pagine, '/plesso'] as $url) {
                $this->assertSame(403, $this->get($base.$url)->status(), "$chi $url");
            }
            foreach ($scritture as [$metodo, $url]) {
                $this->assertSame(403, $this->$metodo($base.$url)->status(), "$chi $metodo $url");
            }
        }
        // Segreteria e vicedirigente senza incarico leggono e non scrivono.
        foreach (['segreteria', 'vicedirigente'] as $chi) {
            $this->come($chi);
            foreach ($letture as $url) {
                $this->assertSame(200, $this->get($base.$url)->getStatusCode(), "$chi $url");
            }
            foreach ($pagine as $url) {
                $this->assertSame(403, $this->get($base.$url)->status(), "$chi $url");
            }
            foreach ($scritture as [$metodo, $url]) {
                $this->assertSame(403, $this->$metodo($base.$url)->status(), "$chi $metodo $url");
            }
        }
        // Il DSGA scrive, ma non emette il provvedimento.
        $this->dsga();
        foreach ([...$letture, ...$pagine] as $url) {
            $this->assertSame(200, $this->get($base.$url)->getStatusCode(), "dsga $url");
        }
        $this->post("$base/discarichi/{$d->id}/emetti", ['numero' => '1', 'data' => '2026-03-01', 'conferma' => 1])->assertForbidden();
        $this->incarica('segreteria', 'sostituto_consegnatario');
        $this->come('segreteria');
        $this->get("$base/iscrivi")->assertOk();
    }

    public function test_iscrizione_correzione_e_scheda_dal_sito(): void
    {
        $this->dsga();
        $dati = ['categoria' => 'mobili', 'nome' => 'Stampante', 'stato' => 'nuovo', 'valore' => 350, 'provenienza' => 'acquisto', 'data' => '2026-12-10', 'quanti' => 2];
        $this->post('/magazzino/inventario/iscrivi', ['valore' => 100] + $dati)->assertSessionHasErrors('valore');
        $this->assertSame(0, Registro::count(), 'Un rifiuto non lascia registri vuoti.');
        $this->post('/magazzino/inventario/iscrivi', $dati)->assertSessionHasNoErrors();
        $b = Bene::whereNotNull('registro_id')->orderBy('id')->first();
        $this->get("/magazzino/beni/{$b->id}")->assertOk()->assertSee('Numero d\'inventario', false)->assertSee('Correggi')->assertDontSee('Dismetti');
        // "Modifica" non tocca i dati bloccati.
        $this->put("/magazzino/beni/{$b->id}", ['nome' => 'Altro', 'valore' => 1, 'stato' => 'usurato', 'posto' => 'Armadio'])->assertSessionHasNoErrors();
        $this->assertSame(['Stampante', '350.00', 'usurato', 'Armadio'], [$b->fresh()->nome, $b->fresh()->valore, $b->fresh()->stato, $b->fresh()->posto]);
        $correzione = ['nome' => 'Stampante laser', 'quantita' => 1, 'valore' => 350, 'provenienza' => 'acquisto', 'motivo' => 'Nome incompleto', 'data' => '2026-12-10'];
        $this->post("/magazzino/inventario/beni/{$b->id}/correggi", $correzione)->assertSessionHasNoErrors();
        $this->assertSame('Stampante laser', $b->fresh()->nome);
        $this->post("/magazzino/inventario/beni/{$b->id}/annulla", ['motivo' => 'Doppione', 'data' => '2026-12-10'])->assertSessionHasErrors();
        $altro = Bene::whereNotNull('registro_id')->orderByDesc('id')->first();
        $this->post("/magazzino/inventario/beni/{$altro->id}/annulla", ['motivo' => 'Doppione', 'data' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->assertNull($altro->fresh()->registro_id);
        $this->get('/magazzino/etichette/pdf?beni[]='.$b->id)->assertOk();
        $this->assertStringContainsString('(Inv. 1)', $this->flussiPdf(Etichette::beni([$b->fresh()->load('aula')])));
    }

    /** Il testo delle etichette sta nei flussi compressi del PDF. */
    private function flussiPdf(string $pdf): string
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $m);

        return implode('', array_map(fn ($x) => (string) @gzuncompress($x), $m[1]));
    }

    public function test_un_bene_sceso_sotto_la_soglia_si_corregge_ancora(): void
    {
        $this->dirigente();
        $r = $this->servizio()->registro('mobili', [], '2026-01-01');
        $this->servizio()->riporta($r, [['numero_inventario' => 7, 'nome' => 'Sedia', 'valore' => 40]], '2026-01-10');
        $b = Bene::whereNotNull('registro_id')->first();
        $this->servizio()->correggi($b, ['nome' => 'Sedia blu'], 'colore', '2026-02-01');
        $this->assertSame('Sedia blu', $b->fresh()->nome);
        $this->rifiutata(fn () => $this->servizio()->correggi($b->fresh(), ['valore' => 30], 'prezzo', '2026-02-01'), 'Fino a 200 euro');
    }

    public function test_ogni_causa_di_discarico_incompleta_e_completa(): void
    {
        $u = $this->dirigente();
        $tre = ['Uno', 'Due', 'Tre'];
        $comuni = ['motivazione' => 'Motivo', 'responsabilita' => 'esclusa', 'responsabilita_testo' => 'Nessuna colpa'];
        $vendita = ['commissione' => $tre, 'avviso_il' => '2026-02-01', 'offerte_entro' => '2026-02-20', 'destinatario' => 'Mario Esempio'];
        $casi = [
            'furto' => $comuni + ['denuncia' => 'n. 1', 'relazione_dsga' => 'Relazione'],
            'forza_maggiore' => $comuni + ['relazione_dsga' => 'Relazione'],
            'inservibile' => $comuni + ['commissione' => $tre, 'verbale_commissione' => 'Verbale', 'verbale_il' => '2026-02-01'],
            'vendita' => $comuni + $vendita + ['offerte' => [['offerente' => 'Mario Esempio', 'importo' => 50]], 'corrispettivo' => 50, 'versamento' => 'Bonifico 1'],
            'gratuita' => $comuni + $vendita + ['gara_deserta' => true],
            'trattativa' => $comuni + $vendita + ['gara_deserta' => true, 'corrispettivo' => 20, 'versamento' => 'Bonifico 2'],
            'ente' => $comuni + ['commissione' => $tre, 'destinatario' => 'Scuola Esempio'],
            'restituzione' => ['motivazione' => 'Fine del comodato', 'destinatario' => 'Provincia'],
        ];
        foreach ($casi as $causa => $dati) {
            $bene = $causa === 'restituzione'
                ? $this->servizio()->iscrivi($this->servizio()->registro('mobili', ['concedente' => 'Provincia', 'titolo_concessione' => 'Atto 1'], '2026-01-01'), ['nome' => 'Lavagna', 'valore' => 300, 'provenienza' => 'concessione'], '2026-03-01')->first()
                : $this->iscrivi(data: '2026-03-01')->first();
            $d = $this->servizio()->preparaDiscarico(collect([$bene]), $causa);
            $this->rifiutata(fn () => $this->servizio()->emettiDiscarico($d, '1', '2026-03-01', $u), 'motivazione');
            $d->update($dati);
            if (in_array($causa, ['vendita', 'gratuita', 'trattativa', 'ente'], true)) {
                $this->assertContains('Il valore stimato dalla commissione per ogni bene', $this->servizio()->mancaAlDiscarico($d->fresh()), $causa);
                $d->righe()->update(['valore_stimato' => 40]);
            }
            if ($causa === 'furto') {
                $d->allegati()->create(['nome' => 'denuncia.pdf', 'percorso' => 'x', 'mime' => 'application/pdf', 'dimensione' => 1]);
            }
            $this->assertSame([], $this->servizio()->mancaAlDiscarico($d->fresh()), $causa);
            foreach (['provvedimento', 'relazione', 'verbale', 'avviso'] as $tipo) {
                $serve = match ($tipo) {
                    'relazione' => isset($dati['relazione_dsga']), 'verbale' => isset($dati['commissione']), 'avviso' => isset($dati['avviso_il']), default => true
                };
                $this->assertSame($serve ? 200 : 404, $this->get("/magazzino/inventario/discarichi/{$d->id}/pdf/$tipo")->status(), "$causa $tipo");
            }
            $this->servizio()->emettiDiscarico($d->fresh(), '1', '2026-03-01', $u);
            $this->assertNotNull($bene->fresh()->dismesso_il, $causa);
            $this->get("/magazzino/inventario/discarichi/{$d->id}")->assertOk()->assertSee('Non si modifica più');
        }
    }

    public function test_bozza_di_discarico_dal_sito_allegati_protetti_ed_emissione(): void
    {
        Storage::fake();
        $this->dsga();
        $b = $this->servizio()->iscrivi($this->servizio()->registro('mobili', [], '2026-12-01'), ['nome' => 'Proiettore', 'valore' => 500, 'provenienza' => 'acquisto'], '2026-12-01')->first();
        $this->post('/magazzino/inventario/discarichi', ['beni' => [$b->id], 'causa' => 'furto'])->assertSessionHasNoErrors();
        $d = Discarico::firstOrFail();
        $base = "/magazzino/inventario/discarichi/{$d->id}";
        $this->get($base)->assertOk()->assertSee('Che cosa manca')->assertDontSee('Emetti il provvedimento');
        $this->put($base, ['motivazione' => 'Furto', 'responsabilita' => 'esclusa', 'responsabilita_testo' => 'Porte chiuse', 'denuncia' => 'n. 5', 'relazione_dsga' => 'Di notte', 'destinatario' => 'non serve'])->assertSessionHasNoErrors();
        $this->assertNull($d->fresh()->destinatario);
        $this->post("$base/allegati", ['allegati' => [UploadedFile::fake()->create('denuncia.pdf', 5, 'application/pdf')]])->assertSessionHasNoErrors();
        $a = $d->allegati()->firstOrFail();
        foreach (['studente1', 'genitore1', 'docente.italiano'] as $chi) {
            $this->come($chi);
            $this->get("/allegati/{$a->id}")->assertForbidden();
        }
        $this->come('segreteria');
        $this->get("/allegati/{$a->id}")->assertOk();
        $this->come('vicedirigente');
        $this->post("$base/emetti", ['numero' => '1', 'data' => '2026-12-10', 'conferma' => 1])->assertForbidden();
        $this->come('dirigente');
        $this->post("$base/emetti", ['numero' => '1', 'data' => '2026-12-10'])->assertSessionHasErrors('conferma');
        $this->post("$base/emetti", ['numero' => '1', 'data' => '2026-12-10', 'conferma' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($d->fresh()->emesso());
        // Dopo l'emissione non si tocca più nulla, allegati compresi.
        $this->put($base, ['motivazione' => 'Altro'])->assertForbidden();
        $this->delete($base)->assertForbidden();
        $this->post("$base/allegati", ['allegati' => [UploadedFile::fake()->create('x.pdf', 1, 'application/pdf')]])->assertForbidden();
        $this->delete("$base/allegati/{$a->id}")->assertForbidden();
        $this->expectException(LogicException::class);
        $d->fresh()->update(['motivazione' => 'Altro']);
    }

    public function test_bozza_eliminabile(): void
    {
        $this->dirigente();
        $d = $this->servizio()->preparaDiscarico(collect([$this->iscrivi()->first()]), 'inservibile');
        $this->delete("/magazzino/inventario/discarichi/{$d->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, Discarico::count());
    }

    public function test_ricognizione_dal_telefono_con_bene_non_iscritto(): void
    {
        $this->dsga();
        $aula = Aula::orderBy('id')->first();
        $beni = $this->servizio()->iscrivi($this->servizio()->registro('mobili', [], '2026-12-01'), ['nome' => 'Banco', 'valore' => 300, 'provenienza' => 'acquisto', 'aula_id' => $aula->id], '2026-12-01', 3);
        $this->post('/magazzino/inventario/ricognizioni', ['tipo' => 'periodica', 'dal' => '2026-12-05', 'commissione' => "Anna\nBruno\nCarla"])->assertSessionHasNoErrors();
        $x = Ricognizione::firstOrFail();
        $base = "/magazzino/inventario/ricognizioni/{$x->id}";
        // La pistola legge l'indirizzo della scheda; si accettano anche il codice B- e il numero d'inventario.
        foreach ([Collegamento::verso('magazzino.beni.show', $beni[1]), $beni[1]->codice, '2'] as $letto) {
            $this->get("$base?q=".urlencode($letto))->assertOk()->assertSee('Inv. 2 -')->assertDontSee('Inv. 3 -');
        }
        $r = $x->rilievi()->where('bene_id', $beni[0]->id)->first();
        $this->post("$base/rilievi/{$r->id}", ['esito' => 'mancante', 'stato' => 'guasto'])->assertSessionHasNoErrors();
        $this->post("$base/trovati", ['aula_id' => $aula->id])->assertSessionHasNoErrors();
        $this->assertSame(['mancante' => 1, 'trovato' => 2], $x->rilievi()->get()->countBy('esito')->all());
        $this->post("$base/non-iscritto", ['descrizione' => 'Armadio senza targhetta'])->assertSessionHasNoErrors();
        $nuovo = $x->rilievi()->where('esito', 'non_iscritto')->first();
        $this->get("/magazzino/inventario/iscrivi?rilievo={$nuovo->id}")->assertOk()->assertSee('Armadio senza targhetta');
        $this->post('/magazzino/inventario/iscrivi', ['categoria' => 'mobili', 'nome' => 'Armadio', 'stato' => 'buono', 'valore' => 250, 'provenienza' => 'acquisto', 'data' => '2026-12-10', 'rilievo_id' => $nuovo->id])->assertSessionHasNoErrors();
        $this->assertNotNull($nuovo->fresh()->bene_id);
        $this->assertSame('250.00', $nuovo->fresh()->valore_nuovo);
        $this->get('/magazzino/inventario/discarichi/nuovo?ricognizione='.$x->id)->assertOk()->assertSee('Banco');
        $this->get("$base/verbale")->assertOk();
        $this->post("$base/chiudi", ['data' => '2026-12-10'])->assertSessionHasErrors('conferma');
        $this->post("$base/chiudi", ['data' => '2026-12-10', 'conferma' => 1])->assertSessionHasNoErrors();
        $this->assertSame('mancante', $beni[0]->fresh()->stato);
        $this->post("$base/rilievi/{$r->id}", ['esito' => 'trovato'])->assertForbidden();
        $this->put($base, ['note' => 'x'])->assertForbidden();
        $this->expectException(LogicException::class);
        $x->fresh()->update(['note' => 'x']);
    }

    public function test_rinnovo_dal_sito_calcola_e_chiede_doppia_conferma(): void
    {
        $this->dsga();
        $this->servizio()->iscrivi($this->servizio()->registro('mobili', [], '2026-12-01'), ['nome' => 'Computer', 'categoria' => 'Informatica', 'valore' => 500, 'provenienza' => 'acquisto', 'acquistato_il' => '2024-01-10'], '2026-12-01');
        $this->put('/magazzino/inventario/impostazioni', ['quote' => [['categoria' => 'Informatica', 'percentuale' => 120]]])->assertSessionHasErrors();
        $this->put('/magazzino/inventario/impostazioni', ['quote' => [['categoria' => 'Informatica', 'percentuale' => 20]], 'inventario_regolamento_delibera' => '2026-10-01'])->assertSessionHasNoErrors();
        $this->assertSame('2026-10-01', impostazione('inventario_regolamento_delibera'));
        $x = $this->servizio()->apriRicognizione('rinnovo', ['dal' => '2026-12-05', 'commissione' => ['A', 'B', 'C']]);
        $base = "/magazzino/inventario/ricognizioni/{$x->id}";
        $x->rilievi()->first()->update(['esito' => 'trovato']);
        $this->post("$base/calcola")->assertSessionHasNoErrors();
        $this->assertSame('300.00', $x->rilievi()->first()->valore_nuovo);
        $this->get($base)->assertOk()->assertSee('le etichette vanno ristampate');
        $this->post("$base/chiudi", ['data' => '2026-12-10', 'conferma' => 1])->assertSessionHasErrors('conferma_numeri');
        $this->post("$base/chiudi", ['data' => '2026-12-10', 'conferma' => 1, 'conferma_numeri' => 1])->assertSessionHasNoErrors();
        $this->assertSame(2, Registro::count());
        $this->get('/magazzino/inventario')->assertOk()->assertSee('Registri chiusi');
    }

    public function test_passaggio_di_consegne_e_avviso_dopo_sessanta_giorni(): void
    {
        $this->dsga();
        $this->servizio()->iscrivi($this->servizio()->registro('mobili', [], '2026-12-01'), ['nome' => 'Banco', 'valore' => 300, 'provenienza' => 'acquisto'], '2026-12-01');
        $this->post('/magazzino/inventario/ricognizioni', ['tipo' => 'consegne', 'dal' => '2026-12-05', 'cessazione_il' => '2026-09-01'])->assertSessionHasNoErrors();
        $x = Ricognizione::firstOrFail();
        $base = "/magazzino/inventario/ricognizioni/{$x->id}";
        $this->get($base)->assertOk()->assertSee('va concluso entro 60');
        $x->rilievi()->first()->update(['esito' => 'trovato']);
        $this->post("$base/chiudi", ['data' => '2026-12-10', 'conferma' => 1])->assertSessionHasErrors('data');
        $this->put($base, ['intervenuti' => ['cessante' => 'A', 'subentrante' => 'B', 'dirigente' => 'C', 'presidente' => 'D'], 'cessazione_il' => '2026-09-01'])->assertSessionHasNoErrors();
        $this->post("$base/chiudi", ['data' => '2026-12-10', 'conferma' => 1])->assertSessionHasNoErrors();
        $this->get("$base/verbale")->assertOk();
    }

    public function test_riporto_con_errori_poi_corretto(): void
    {
        $this->dsga();
        $file = fn (string $righe) => UploadedFile::fake()->createWithContent('inventario.csv', "Numero;Descrizione;Categoria;Matricola;Quantità;Valore;Data di acquisto;Titolo di provenienza;Note\n$righe");
        $invia = fn (string $righe) => $this->post('/magazzino/inventario/riporto', ['categoria' => 'mobili', 'data' => '2026-12-10', 'file' => $file($righe)]);
        $invia("3;Armadio;;;1;1.250,50;10/01/2020;Fattura 1;\n3;;;;x;abc;31/02/2020;;\n")->assertOk()->assertSee('Numero 3 ripetuto')->assertSee('Descrizione mancante')->assertSee('Valore mancante')->assertSee('Data di acquisto non valida')->assertDontSee('Riporta nell\'inventario', false);
        $this->assertSame(0, Bene::whereNotNull('registro_id')->count());
        $pagina = $invia("3;Armadio;;;1;1.250,50;10/01/2020;Fattura 1;\n9;Sedie;Arredi;;30;40;;;aula 2\n")->assertOk();
        preg_match('/name="chiave" value="(\w{40})"/', $pagina->getContent(), $m);
        $this->post('/magazzino/inventario/riporto/conferma', ['chiave' => $m[1]])->assertSessionHasNoErrors();
        $this->assertSame([3, 9], Bene::whereNotNull('registro_id')->orderBy('numero_inventario')->pluck('numero_inventario')->all());
        $this->assertSame(['1250.50', 9], [Bene::where('numero_inventario', 3)->first()->valore, Registro::first()->ultimo_numero]);
        $pagina = $invia("1;Altro;;;1;300;;;\n");
        preg_match('/name="chiave" value="(\w{40})"/', $pagina->getContent(), $m);
        $this->post('/magazzino/inventario/riporto/conferma', ['chiave' => $m[1]])->assertSessionHasErrors('file');
        $this->get('/magazzino/inventario/riporto/modello/xlsx')->assertOk();
    }

    public function test_il_sub_consegnatario_vede_solo_il_suo_plesso(): void
    {
        $this->dsga();
        $qui = Aula::create(['nome' => 'Aula Nord', 'tipo' => 'aula', 'sede' => 'Nord', 'classi_insieme' => 1]);
        $la = Aula::create(['nome' => 'Aula Sud', 'tipo' => 'aula', 'sede' => 'Sud', 'classi_insieme' => 1]);
        $r = $this->servizio()->registro('mobili', [], '2026-12-01');
        $mio = $this->servizio()->iscrivi($r, ['nome' => 'Cattedra del nord', 'valore' => 300, 'provenienza' => 'acquisto', 'aula_id' => $qui->id], '2026-12-01')->first();
        $altro = $this->servizio()->iscrivi($r, ['nome' => 'Cattedra del sud', 'valore' => 300, 'provenienza' => 'acquisto', 'aula_id' => $la->id], '2026-12-01')->first();
        $this->come('dirigente');
        $this->post('/incarichi', ['tipo' => 'sub_consegnatario', 'persone' => [User::firstWhere('username', 'docente.italiano')->id], 'dal' => '2026-09-01'])->assertSessionHasErrors('sede');
        $this->post('/incarichi', ['tipo' => 'sub_consegnatario', 'sede' => 'Nord', 'persone' => [User::firstWhere('username', 'docente.italiano')->id], 'dal' => '2026-09-01'])->assertSessionHasNoErrors();
        $this->come('docente.italiano');
        $this->get('/magazzino/inventario/plesso')->assertOk()->assertSee('Cattedra del nord')->assertDontSee('Cattedra del sud');
        $this->get('/magazzino/inventario')->assertForbidden();
        $this->post('/magazzino/inventario/plesso', ['bene_id' => $altro->id, 'testo' => 'Rotta'])->assertForbidden();
        $this->post('/magazzino/inventario/plesso', ['sede' => 'Sud', 'testo' => 'Rotta'])->assertSessionHasErrors('sede');
        $this->post('/magazzino/inventario/plesso', ['bene_id' => $mio->id, 'testo' => 'Cassetto rotto'])->assertSessionHasNoErrors();
        $s = Segnalazione::firstOrFail();
        $this->assertSame('Nord', $s->sede);
        $menu = collect(VociMenu::per(User::firstWhere('username', 'docente.italiano')))->firstWhere('nome', 'Materiale e beni');
        $this->assertArrayHasKey('Beni del tuo plesso', $menu['voci']);
        $this->come('dsga');
        $this->post("/magazzino/inventario/segnalazioni/{$s->id}/esito", ['esito' => 'Riparato'])->assertSessionHasNoErrors();
        $this->assertNotNull($s->fresh()->vista_il);
        $this->get('/magazzino/inventario/segnalazioni/prospetto?sede=Nord&dal=2026-12-01&al=2026-12-31')->assertOk();
    }

    public function test_protocollo_acceso_e_spento(): void
    {
        // Con il modulo spento le azioni riescono e il conto dei protocolli non cambia.
        foreach (['1' => 1, '0' => 1] as $acceso => $attesi) {
            Impostazione::scrivi('modulo_protocollo', (string) $acceso);
            Once::flush();
            $u = $this->dirigente();
            $b = $this->servizio()->iscrivi($this->servizio()->registro('mobili', [], '2026-12-01'), ['nome' => "Banco $acceso", 'valore' => 300, 'provenienza' => 'acquisto'], '2026-12-10')->first();
            $d = $this->servizio()->preparaDiscarico(collect([$b]), 'forza_maggiore');
            $d->update(['motivazione' => 'Allagamento', 'responsabilita' => 'esclusa', 'responsabilita_testo' => 'Nessuna', 'relazione_dsga' => 'Relazione']);
            $prima = Registrazione::count();
            $this->post("/magazzino/inventario/discarichi/{$d->id}/emetti", ['numero' => "D$acceso", 'data' => '2026-12-10', 'conferma' => 1])->assertSessionHasNoErrors();
            $this->assertSame($attesi, Registrazione::where('tipo', 'discarico_inventario')->count());
            $this->get("/magazzino/inventario/discarichi/{$d->id}/pdf/provvedimento")->assertOk();
            $this->servizio()->iscrivi($this->servizio()->registro('mobili', [], '2026-12-01'), ['nome' => "Sedia $acceso", 'valore' => 300, 'provenienza' => 'acquisto'], '2026-12-10');
            $x = $this->servizio()->apriRicognizione('periodica', ['dal' => '2026-12-05', 'commissione' => ['A', 'B', 'C']]);
            $x->rilievi()->update(['esito' => 'trovato']);
            $this->post("/magazzino/inventario/ricognizioni/{$x->id}/chiudi", ['data' => '2026-12-10', 'conferma' => 1])->assertSessionHasNoErrors();
            $this->assertSame($attesi, Registrazione::where('tipo', 'verbale_ricognizione')->count());
            $this->get("/magazzino/inventario/ricognizioni/{$x->id}/verbale")->assertOk();
            $this->riconsegna($attesi);
        }
    }

    private function riconsegna(int $attesi): void
    {
        $docente = User::firstWhere('username', 'docente.italiano');
        $bene = app(Magazzino::class)->registraBeni(['nome' => 'Radio', 'stato' => 'buono', 'valore' => 30])->first();
        $this->come('segreteria');
        $a = app(Magazzino::class)->affida(collect([$bene]), $docente, ['dal' => '2026-12-01'], User::firstWhere('username', 'segreteria'));
        $this->post("/magazzino/affidamenti/{$a->id}/restituisci", ['righe' => $a->righe()->pluck('id')->all(), 'restituito_il' => '2026-12-10', 'stato' => 'buono'])->assertSessionHasNoErrors();
        $this->assertSame($attesi, Registrazione::where('tipo', 'verbale_riconsegna')->count());
        $this->get("/magazzino/affidamenti/{$a->id}/riconsegna/1")->assertOk();
        $this->get("/magazzino/affidamenti/{$a->id}/verbale")->assertOk();
        $this->get("/magazzino/affidamenti/{$a->id}/riconsegna/2")->assertNotFound();
        $this->come('docente.italiano');
        $this->get("/magazzino/affidamenti/{$a->id}/riconsegna/1")->assertOk();
        $this->come('docente.arte');
        $this->get("/magazzino/affidamenti/{$a->id}/riconsegna/1")->assertForbidden();
        $this->come('dirigente');
    }

    public function test_con_il_modulo_spento_l_inventario_non_si_apre(): void
    {
        $this->dirigente();
        Impostazione::scrivi('modulo_magazzino', '0');
        foreach (['', '/iscrivi', '/plesso', '/discarichi', '/ricognizioni'] as $url) {
            $this->get('/magazzino/inventario'.$url)->assertNotFound();
        }
    }

    public function test_situazione_ed_esportazioni(): void
    {
        $this->dirigente();
        $this->iscrivi();
        $this->servizio()->iscrivi($this->servizio()->registro('mobili', ['concedente' => 'Comune', 'titolo_concessione' => 'Atto 2'], '2026-01-01'), ['nome' => 'Tavolo', 'valore' => 90, 'provenienza' => 'concessione'], '2026-01-10');
        $this->get('/magazzino/inventario/situazione?anno=2026')->assertOk()->assertSee('fuori dal totale')->assertSee('500,00');
        foreach (['situazione/pdf', 'situazione/xlsx', 'registri/'.Registro::first()->id.'/esporta/pdf', 'registri/'.Registro::first()->id.'/giornale/pdf'] as $url) {
            $this->get("/magazzino/inventario/$url")->assertOk();
        }
        $this->get('/magazzino/inventario/registri/'.Registro::whereNotNull('concedente')->value('id'))->assertOk()->assertSee('Atto 2');
    }

    public function test_iscrizione_annullata_libera_il_bene_e_il_controllo_aggiorna_l_aula(): void
    {
        $this->dirigente();
        [$b, $c] = $this->iscrivi(quanti: 2)->all();
        $this->servizio()->annullaIscrizione($b, 'doppione', '2026-02-01');
        $this->assertNull($b->fresh()->registro_id);
        $this->servizio()->iscrivi(Registro::first(), ['nome' => 'Proiettore', 'valore' => 500, 'provenienza' => 'acquisto'], '2026-02-02', 1, $b->fresh());
        $this->assertSame(3, $b->fresh()->numero_inventario);
        $this->servizio()->annullaIscrizione($b->fresh(), 'di nuovo', '2026-02-03');

        $x = $this->servizio()->apriRicognizione('periodica', ['dal' => '2026-03-01']);
        $r = $x->rilievi()->where('bene_id', $c->id)->first();
        $this->rifiutata(fn () => $this->servizio()->annullaIscrizione($c->fresh(), 'errore', '2026-03-02'), 'ricognizione in corso');
        $aule = Aula::limit(2)->pluck('id')->all();
        $this->post("/magazzino/inventario/ricognizioni/{$x->id}/rilievi/{$r->id}", ['esito' => 'trovato', 'aula_id' => $aule[0]])->assertRedirect();
        $this->assertSame($aule[0], $c->fresh()->aula_id);
        $c->fresh()->update(['aula_id' => $aule[1]]); // spostato dopo il controllo
        $x->update(['commissione' => ['A', 'B', 'C']]);
        $this->servizio()->chiudiRicognizione($x, '2026-03-05');
        $this->assertSame($aule[1], $c->fresh()->aula_id);
    }

    public function test_la_segnalazione_avvisa_il_dsga(): void
    {
        $this->incarica('dsga', 'dsga');
        $plesso = Plesso::first()?->nome ?? tap('Succursale', fn ($n) => Plesso::conosci($n));
        $u = User::where('ruolo', 'docente')->where('attivo', true)->first();
        Incarico::create(['tipo' => 'sub_consegnatario', 'user_id' => $u->id, 'sede' => $plesso, 'anno_scolastico_id' => anno_corrente()->id, 'dal' => '2026-09-01']);
        $this->actingAs($u)->post('/magazzino/inventario/plesso', ['sede' => $plesso, 'testo' => 'Armadio rotto'])->assertSessionHasNoErrors();
        $dsga = User::firstWhere('username', 'dsga');
        $this->assertDatabaseHas('avvisi', ['user_id' => $dsga->id, 'evento' => 'magazzino']);
        $s = Segnalazione::latest('id')->first();
        $this->actingAs($dsga)->post("/magazzino/inventario/segnalazioni/{$s->id}/esito", ['esito' => 'Visto'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('avvisi', ['user_id' => $dsga->id, 'evento' => 'magazzino', 'letto_il' => null]);
    }

    public function test_un_inventario_grande_si_stampa_e_si_controlla(): void
    {
        $this->dirigente();
        $r = $this->servizio()->registro('mobili', [], '2026-01-01');
        $n = 3000;
        $this->assertSame($n, $this->servizio()->riporta($r, array_map(fn ($i) => ['numero_inventario' => $i, 'nome' => "Banco però regolabile € $i", 'valore' => 250], range(1, $n)), '2026-01-10'));
        $x = $this->servizio()->apriRicognizione('periodica', ['dal' => '2026-02-01', 'commissione' => ['A', 'B', 'C']]);
        $x->rilievi()->update(['esito' => 'trovato']);
        DB::enableQueryLog();
        $this->get("/magazzino/inventario/ricognizioni/{$x->id}")->assertOk();
        $this->assertLessThan(60, count(DB::getQueryLog()));
        DB::disableQueryLog();
        $this->servizio()->chiudiRicognizione($x, '2026-02-10');
        $prima = memory_get_usage();
        memory_reset_peak_usage();
        $verbale = DocumentiInventario::verbaleRicognizione($x->fresh());
        $elenco = $this->get("/magazzino/inventario/registri/{$r->id}/esporta/pdf")->assertOk()->streamedContent();
        $this->assertStringStartsWith('%PDF', $verbale);
        $this->assertStringStartsWith('%PDF', $elenco);
        $this->assertLessThan(250 * 1024 * 1024, memory_get_peak_usage() - $prima);
        if ($dove = getenv('PDF_PROVA')) {
            file_put_contents("$dove/verbale-lungo.pdf", $verbale);
            file_put_contents("$dove/elenco-lungo.pdf", $elenco);
        }
    }
}
