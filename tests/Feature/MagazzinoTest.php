<?php

namespace Tests\Feature;

use App\Enums\Ruolo;
use App\Models\AnnoScolastico;
use App\Models\Aula;
use App\Models\Avviso;
use App\Models\Impostazione;
use App\Models\Incarico;
use App\Models\Magazzino\Affidamento;
use App\Models\Magazzino\Articolo;
use App\Models\Magazzino\Bene;
use App\Models\Magazzino\BeneAffidato;
use App\Models\Magazzino\Movimento;
use App\Models\Magazzino\RichiestaMateriale;
use App\Models\Protocollo\Registrazione;
use App\Models\User;
use App\Services\Magazzino;
use App\Support\Etichette;
use App\Support\VociMenu;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MagazzinoTest extends TestCase
{
    private function articolo(int $giacenza = 10, int $minima = 0, array $altro = []): Articolo
    {
        $a = Articolo::create($altro + ['nome' => 'Quaderni '.Str::random(5), 'unita' => 'pezzi', 'scorta_minima' => $minima]);
        if ($giacenza) {
            app(Magazzino::class)->muovi($a, 'carico', $giacenza);
        }

        return $a;
    }

    private function ata(bool $addetto = false): User
    {
        $u = User::create(['username' => 'tecnico', 'cognome' => 'Bruni', 'nome' => 'Carla', 'codice_fiscale' => $this->fiscale('Bruni', 'Carla', '1970-01-01', 'F'), 'password' => 'Registro2026', 'ruolo' => Ruolo::Ata, 'attivo' => true, 'cambio_password' => false]);
        if ($addetto) {
            $this->nomina($u);
        }

        return $u;
    }

    private function nomina(User $u): Incarico
    {
        return Incarico::create(['tipo' => 'magazzino', 'user_id' => $u->id, 'anno_scolastico_id' => anno_corrente()->id, 'dal' => '2026-09-01']);
    }

    /** La giacenza è sempre la somma dei movimenti, e ogni saldo quella dei movimenti fino a lì. */
    private function assertCoerente(Articolo $a): void
    {
        $somma = 0;
        foreach (Movimento::where('articolo_id', $a->id)->orderBy('id')->get() as $m) {
            $this->assertSame($somma += $m->quantita, $m->saldo);
            $this->assertGreaterThanOrEqual(0, $m->saldo);
        }
        $this->assertSame($somma, $a->fresh()->giacenza);
    }

    private function chiede(string $chi, array $quantita, array $altro = []): RichiestaMateriale
    {
        $this->come($chi);
        $this->post('/magazzino/richieste', ['quantita' => $quantita] + $altro)->assertSessionHasNoErrors();

        return RichiestaMateriale::latest('id')->first();
    }

    private function daLeggere(string $chi, string $url): int
    {
        return Avviso::where('user_id', User::firstWhere('username', $chi)->id)->where('url', $url)->whereNull('letto_il')->count();
    }

    // --- Permessi

    public function test_studenti_e_genitori_non_entrano_mai(): void
    {
        $a = $this->articolo();
        $r = RichiestaMateriale::first();
        $x = Affidamento::first();
        $b = Bene::first();
        foreach (['studente1', 'genitore1'] as $chi) {
            $u = $this->come($chi);
            // Nemmeno un incarico dato per errore apre la porta.
            $this->nomina($u);
            foreach (['', '/mie', '/cerca?q=a', '/articoli', "/articoli/{$a->id}", '/movimenti', '/movimenti/esporta/csv', '/richieste', '/richieste/nuova', "/richieste/{$r->id}", '/beni', "/beni/{$b->id}", '/etichette', '/etichette/pdf', '/affidamenti', "/affidamenti/{$x->id}", "/affidamenti/{$x->id}/verbale"] as $p) {
                $this->get("/magazzino$p")->assertForbidden();
            }
            $this->post('/magazzino/richieste', ['quantita' => [$a->id => 1]])->assertForbidden();
            $this->post("/magazzino/articoli/{$a->id}/scarico", ['quantita' => 1, 'motivo' => 'x'])->assertForbidden();
            $this->assertFalse(collect(VociMenu::per($u))->pluck('nome')->contains(fn ($n) => in_array($n, ['Magazzino', 'Materiale e beni'], true)));
        }
        $this->assertSame(10, $a->fresh()->giacenza);
    }

    public function test_docenti_e_personale_vedono_solo_le_proprie_cose(): void
    {
        $a = $this->articolo();
        $r = $this->chiede('docente.italiano', [$a->id => 2]);
        $x = Affidamento::first(); // di chi insegna scienze
        $bene = $x->righe->first()->bene_id;
        $this->get("/magazzino/richieste/{$r->id}")->assertOk()->assertDontSee('In magazzino');
        $this->get("/magazzino/affidamenti/{$x->id}")->assertForbidden();
        $this->get("/magazzino/affidamenti/{$x->id}/verbale")->assertForbidden();
        $this->get("/magazzino/beni/$bene")->assertForbidden();
        foreach (['/articoli', "/articoli/{$a->id}", '/movimenti', '/richieste', '/beni', '/affidamenti', '/cerca?q=a', '/etichette'] as $p) {
            $this->get("/magazzino$p")->assertForbidden();
        }
        foreach (['approva' => ['approvati' => [$r->righe[0]->id => 2]], 'respingi' => ['risposta' => 'x'], 'consegna' => [], 'annulla-consegna' => ['motivo' => 'x']] as $azione => $dati) {
            $this->post("/magazzino/richieste/{$r->id}/$azione", $dati)->assertForbidden();
        }
        $this->post('/magazzino/affidamenti', ['beni' => [$bene], 'user_id' => auth()->id(), 'dal' => '2026-12-10'])->assertForbidden();
        $this->post("/magazzino/affidamenti/{$x->id}/restituisci", ['righe' => [1]])->assertForbidden();

        $this->come('docente.scienze');
        $this->get("/magazzino/richieste/{$r->id}")->assertForbidden();
        $this->post("/magazzino/richieste/{$r->id}/annulla")->assertForbidden();
        $this->get('/magazzino')->assertOk()->assertSee('Microscopio didattico');
        $this->get("/magazzino/affidamenti/{$x->id}")->assertOk()->assertDontSee('Registra la restituzione');
        $this->get("/magazzino/beni/$bene")->assertOk()->assertDontSee('145,00')->assertDontSee('Storico');
        $this->get("/magazzino/affidamenti/{$x->id}/verbale")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        // Restituito il bene, la scheda non si apre più.
        BeneAffidato::where('bene_id', $bene)->update(['aperto_id' => null, 'restituito_il' => '2026-12-10', 'stato_restituzione' => 'buono']);
        $this->get("/magazzino/beni/$bene")->assertForbidden();
    }

    public function test_gestiscono_dirigenza_segreteria_e_addetti(): void
    {
        $a = $this->articolo();
        foreach (['dirigente', 'vicedirigente', 'segreteria'] as $chi) {
            $this->come($chi);
            foreach (['', '/mie', '/articoli', "/articoli/{$a->id}", '/movimenti', '/richieste', '/richieste/'.RichiestaMateriale::value('id'), '/beni', '/beni/1', '/affidamenti', '/affidamenti/1', '/etichette'] as $p) {
                $this->get("/magazzino$p")->assertOk();
            }
            $this->post("/magazzino/articoli/{$a->id}/scarico", ['quantita' => 1, 'motivo' => 'Prova'])->assertSessionHasNoErrors();
        }
        $this->assertSame(7, $a->fresh()->giacenza);

        // L'addetto lo sceglie solo la dirigenza, fra gli incarichi.
        $docente = User::firstWhere('username', 'docente.arte');
        $dati = ['tipo' => 'magazzino', 'dal' => '2026-12-10', 'persone' => [$docente->id]];
        $this->post('/incarichi', $dati)->assertForbidden();
        $this->come('docente.arte');
        $this->get('/magazzino/articoli')->assertForbidden();
        $this->come('dirigente');
        $this->get('/incarichi/nuovo?tipo=magazzino')->assertOk()->assertSee($docente->nominativo);
        $this->post('/incarichi', $dati)->assertSessionHasNoErrors();
        $this->come('docente.arte');
        $this->get('/magazzino/articoli')->assertOk();
        $this->get('/')->assertOk();
        $this->assertLessThanOrEqual(7, count(VociMenu::gruppi(auth()->user())));
        // Finito l'incarico, finisce il permesso.
        Incarico::where('tipo', 'magazzino')->first()->update(['dal' => '2026-09-01', 'al' => '2026-12-09']);
        $this->get('/magazzino/articoli')->assertForbidden();
        $this->get('/magazzino')->assertOk();
    }

    public function test_il_personale_ata_chiede_e_se_incaricato_gestisce(): void
    {
        $u = $this->ata();
        $a = $this->articolo();
        $r = $this->chiede('tecnico', [$a->id => 1]);
        $this->get('/magazzino')->assertOk()->assertSee($a->nome);
        $this->get('/magazzino/articoli')->assertForbidden();
        $this->nomina($u);
        $this->get('/magazzino/articoli')->assertOk();
        $this->get('/')->assertOk()->assertSee('Giornale dei movimenti');
        $this->post("/magazzino/richieste/{$r->id}/approva", ['approvati' => [$r->righe[0]->id => 1], 'consegna' => 1])->assertSessionHasNoErrors();
        $this->assertSame(9, $a->fresh()->giacenza);
        // Consegnato subito: nessun avviso di passare a ritirarlo.
        $this->assertFalse(Avviso::where('titolo', 'Materiale approvato')->where('url', "/magazzino/richieste/{$r->id}")->exists());
    }

    // --- Giacenze

    public function test_carico_scarico_e_mai_sotto_zero(): void
    {
        $this->come('segreteria');
        $this->post('/magazzino/articoli', ['nome' => 'Colla stick', 'unita' => 'pezzi', 'scorta_minima' => 5, 'richiedibile' => 1, 'iniziale' => 3, 'giacenza' => 900])->assertSessionHasNoErrors();
        $a = Articolo::firstWhere('nome', 'Colla stick');
        $this->assertSame(3, $a->giacenza);
        $this->post("/magazzino/articoli/{$a->id}/carico", ['quantita' => 10, 'fornitore' => 'Cartoleria', 'documento' => 'Bolla 7', 'prezzo' => '1.25'])->assertSessionHasNoErrors();
        $this->post("/magazzino/articoli/{$a->id}/scarico", ['quantita' => 14, 'motivo' => 'Classe 1ª A'])->assertSessionHasErrors('quantita');
        foreach ([0, -4, 1.5, 'tanti'] as $errata) {
            $this->post("/magazzino/articoli/{$a->id}/scarico", ['quantita' => $errata, 'motivo' => 'x'])->assertSessionHasErrors('quantita');
            $this->post("/magazzino/articoli/{$a->id}/carico", ['quantita' => $errata])->assertSessionHasErrors('quantita');
        }
        $this->assertSame(13, $a->fresh()->giacenza);
        $this->post("/magazzino/articoli/{$a->id}/scarico", ['quantita' => 13, 'motivo' => 'Classe 1ª A'])->assertSessionHasNoErrors();
        $this->assertCoerente($a);
        $this->assertSame(0, $a->fresh()->giacenza);
        // La modifica dell'articolo non tocca la giacenza.
        $this->put("/magazzino/articoli/{$a->id}", ['nome' => 'Colla', 'unita' => 'pezzi', 'giacenza' => 50, 'attivo' => 1])->assertSessionHasNoErrors();
        $this->assertSame(0, $a->fresh()->giacenza);
        $this->delete("/magazzino/articoli/{$a->id}")->assertSessionHasErrors();
        $this->assertModelExists($a);
    }

    public function test_i_movimenti_non_si_toccano_e_si_annullano_una_volta_sola(): void
    {
        $this->come('segreteria');
        $a = $this->articolo(10);
        $carico = Movimento::where('articolo_id', $a->id)->first();
        foreach ([fn () => $carico->update(['quantita' => 99]), fn () => $carico->delete()] as $vietata) {
            try {
                $vietata();
                $this->fail('Il movimento non doveva cambiare.');
            } catch (LogicException) {
                $carico->refresh();
            }
        }
        $this->post("/magazzino/articoli/{$a->id}/scarico", ['quantita' => 4, 'motivo' => 'Errore'])->assertSessionHasNoErrors();
        $scarico = Movimento::latest('id')->first();
        // Il carico non si annulla se una parte è già uscita.
        $this->post("/magazzino/movimenti/{$carico->id}/annulla", ['motivo' => 'Bolla sbagliata'])->assertSessionHasErrors('quantita');
        $this->post("/magazzino/movimenti/{$scarico->id}/annulla", [])->assertSessionHasErrors('motivo');
        $this->post("/magazzino/movimenti/{$scarico->id}/annulla", ['motivo' => 'Articolo sbagliato'])->assertSessionHasNoErrors();
        $annullo = Movimento::latest('id')->first();
        $this->assertSame([4, 10, $scarico->id], [$annullo->quantita, $annullo->saldo, $annullo->annulla_id]);
        $this->post("/magazzino/movimenti/{$scarico->id}/annulla", ['motivo' => 'Ancora'])->assertSessionHasErrors('motivo');
        $this->post("/magazzino/movimenti/{$annullo->id}/annulla", ['motivo' => 'Ancora'])->assertSessionHasErrors('motivo');
        // Anche se il controllo sfugge a due richieste insieme, il secondo annullo lo rifiuta il database.
        $vecchio = $scarico->setRelation('annullato', null);
        try {
            app(Magazzino::class)->annulla($vecchio, 'Doppio');
            $this->fail('Annullato due volte.');
        } catch (ValidationException) {
        }
        $this->assertSame(3, Movimento::where('articolo_id', $a->id)->count());
        $this->assertCoerente($a);
        $this->get('/magazzino/movimenti')->assertOk()->assertSee("Annullato dal n. {$annullo->id}");
    }

    public function test_rettifica_dopo_il_conteggio(): void
    {
        $this->come('segreteria');
        $a = $this->articolo(10);
        $url = "/magazzino/articoli/{$a->id}/rettifica";
        $this->post($url, ['contati' => 7, 'vista' => 10])->assertSessionHasErrors('motivo');
        $this->post($url, ['contati' => -1, 'vista' => 10, 'motivo' => 'Conteggio'])->assertSessionHasErrors('contati');
        // Qualcuno ha scaricato mentre si contava.
        app(Magazzino::class)->muovi($a, 'scarico', -1);
        $this->post($url, ['contati' => 7, 'vista' => 10, 'motivo' => 'Conteggio'])->assertSessionHasErrors('contati');
        $this->post($url, ['contati' => 7, 'vista' => 9, 'motivo' => 'Conteggio'])->assertSessionHasNoErrors();
        $this->assertSame([-2, 7, 'rettifica'], array_values(Movimento::latest('id')->first()->only(['quantita', 'saldo', 'tipo'])));
        $this->post($url, ['contati' => 7, 'vista' => 7, 'motivo' => 'Conteggio'])->assertSessionHasNoErrors();
        $this->assertCoerente($a);
    }

    public function test_avviso_sotto_scorta_una_volta_e_si_spegne_col_carico(): void
    {
        $this->come('dirigente');
        $a = $this->articolo(10, 5);
        $url = "/magazzino/articoli/{$a->id}";
        $m = app(Magazzino::class);
        $m->muovi($a, 'scarico', -5);
        $this->assertSame(0, $this->daLeggere('segreteria', $url));
        $m->muovi($a, 'scarico', -1);
        $m->muovi($a, 'scarico', -1);
        $this->assertSame(1, $this->daLeggere('segreteria', $url));
        $this->assertSame(0, $this->daLeggere('dirigente', $url));
        $this->get('/magazzino')->assertOk()->assertSee($a->nome);
        $m->muovi($a, 'carico', 20);
        $this->assertSame(0, $this->daLeggere('segreteria', $url));
        // Alzando la scorta minima l'avviso torna, abbassandola si spegne.
        $this->put($url, ['nome' => $a->nome, 'unita' => 'pezzi', 'scorta_minima' => 100, 'attivo' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->daLeggere('segreteria', $url));
        $this->put($url, ['nome' => $a->nome, 'unita' => 'pezzi', 'scorta_minima' => 0, 'attivo' => 1]);
        $this->assertSame(0, $this->daLeggere('segreteria', $url));
    }

    public function test_senza_segreteria_ne_addetti_avvisa_la_dirigenza(): void
    {
        $m = app(Magazzino::class);
        $this->assertEqualsCanonicalizing(['dsga', 'segreteria'], User::whereIn('id', $m->gestori())->pluck('username')->all());
        User::whereIn('ruolo', ['dsga', 'segreteria'])->update(['attivo' => false]);
        $this->assertEqualsCanonicalizing(['dirigente', 'vicedirigente'], User::whereIn('id', $m->gestori())->pluck('username')->all());
        $u = $this->ata(true);
        $this->assertSame([$u->id], $m->gestori()->all());
    }

    /** Più persone scaricano nello stesso istante, ciascuna in un processo vero. */
    public function test_scarichi_contemporanei_non_vanno_sotto_zero(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Questa prova usa una copia del file SQLite.');
        }
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'magazzino-'.Str::random(8);
        mkdir($dir);
        DB::commit();
        DB::statement('VACUUM INTO ?', ["$dir/prova.sqlite"]);
        DB::beginTransaction();
        $comune = DB::getDefaultConnection();
        config(['database.connections.copia' => ['database' => "$dir/prova.sqlite"] + config('database.connections.sqlite')]);
        DB::setDefaultConnection('copia');
        $a = $this->articolo(10);
        DB::setDefaultConnection($comune);
        DB::purge('copia');
        file_put_contents("$dir/scarica.php", <<<'PHP'
            <?php
            [, $radice, $id] = $argv;
            require "$radice/vendor/autoload.php";
            $app = require "$radice/bootstrap/app.php";
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            Illuminate\Support\Facades\DB::statement('PRAGMA busy_timeout = 20000');
            $a = App\Models\Magazzino\Articolo::find($id);
            for ($i = 0; $i < 5; $i++) {
                try {
                    app(App\Services\Magazzino::class)->muovi($a, 'scarico', -1);
                    echo "si\n";
                } catch (Illuminate\Validation\ValidationException) {
                    echo "no\n";
                }
            }
            PHP);
        $env = ['APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => "$dir/prova.sqlite", 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'TEST_TOKEN' => false];
        $processi = array_map(function () use ($dir, $env, $a) {
            $p = new Process([PHP_BINARY, "$dir/scarica.php", base_path(), (string) $a->id], base_path(), $env, null, 90);
            $p->start();

            return $p;
        }, range(1, 4));
        $testo = '';
        foreach ($processi as $p) {
            $p->wait();
            $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput().$p->getOutput());
            $testo .= $p->getOutput();
        }
        $this->assertSame([10, 10], [substr_count($testo, 'si'), substr_count($testo, 'no')]);
        DB::setDefaultConnection('copia');
        $this->assertCoerente($a);
        $this->assertSame(0, $a->fresh()->giacenza);
        DB::setDefaultConnection($comune);
        DB::purge('copia');
        (new Filesystem)->deleteDirectory($dir);
    }

    // --- Richieste

    public function test_richiesta_approvata_in_parte_e_consegnata(): void
    {
        [$a, $b, $c] = [$this->articolo(10), $this->articolo(3), $this->articolo(5)];
        $aula = Aula::where('tipo', 'laboratorio')->first();
        $r = $this->chiede('docente.italiano', [$a->id => 4, $b->id => 5, $c->id => 0], ['classe_id' => 1, 'aula_id' => $aula->id, 'note' => 'Per il laboratorio']);
        $url = "/magazzino/richieste/{$r->id}";
        $this->assertSame(['inviata', 2, "1ª A, {$aula->nome}"], [$r->stato, $r->righe->count(), $r->destinazione]);
        $this->assertSame(1, $this->daLeggere('segreteria', $url));
        [$ra, $rb] = [$r->righe->firstWhere('articolo_id', $a->id)->id, $r->righe->firstWhere('articolo_id', $b->id)->id];

        $this->come('dirigente');
        $this->get($url)->assertOk()->assertSee('Per il laboratorio');
        $this->post("$url/consegna")->assertSessionHasErrors('stato');
        $this->post("$url/approva", ['approvati' => [$ra => 0, $rb => 0]])->assertSessionHasErrors('approvati');
        $this->post("$url/approva", ['approvati' => [$ra => 5]])->assertSessionHasErrors();
        $this->assertSame('inviata', $r->fresh()->stato);
        $this->post("$url/approva", ['approvati' => [$ra => 4, $rb => 2], 'risposta' => 'Il resto la settimana prossima'])->assertSessionHasNoErrors();
        $this->assertSame('approvata', $r->fresh()->stato);
        $this->assertTrue($r->fresh()->inParte());
        // Decisa: l'avviso si spegne anche per la segreteria e arriva a chi ha chiesto. La giacenza non cambia ancora.
        $this->assertSame([0, 1], [$this->daLeggere('segreteria', $url), $this->daLeggere('docente.italiano', $url)]);
        $this->assertSame(10, $a->fresh()->giacenza);

        $this->post("$url/consegna")->assertSessionHasNoErrors();
        $this->assertSame([6, 1, 5], [$a->fresh()->giacenza, $b->fresh()->giacenza, $c->fresh()->giacenza]);
        $this->assertSame(0, $this->daLeggere('docente.italiano', $url));
        $this->post("$url/consegna")->assertSessionHasErrors('stato');
        $this->post("$url/respingi", ['risposta' => 'Tardi'])->assertSessionHasErrors('stato');
        $this->assertSame(6, $a->fresh()->giacenza);
        // Dal giornale la consegna non si annulla a pezzi.
        $m = Movimento::where('richiesta_id', $r->id)->first();
        $this->post("/magazzino/movimenti/{$m->id}/annulla", ['motivo' => 'x'])->assertSessionHasErrors('motivo');
        $this->post("$url/annulla-consegna", ['motivo' => 'Non ritirato'])->assertSessionHasNoErrors();
        $this->assertSame([10, 3, 'approvata'], [$a->fresh()->giacenza, $b->fresh()->giacenza, $r->fresh()->stato]);
        $this->post("$url/consegna")->assertSessionHasNoErrors();
        $this->post("$url/annulla-consegna", ['motivo' => 'Di nuovo'])->assertSessionHasNoErrors();
        $this->assertSame(10, $a->fresh()->giacenza);
        array_map($this->assertCoerente(...), [$a, $b, $c]);
        $this->come('docente.italiano');
        $this->get($url)->assertOk()->assertSee('Il resto la settimana prossima')->assertSee('in parte');
    }

    public function test_la_consegna_e_tutta_o_niente(): void
    {
        [$a, $b] = [$this->articolo(10), $this->articolo(1)];
        $r = $this->chiede('docente.italiano', [$a->id => 2, $b->id => 2]);
        $this->come('segreteria');
        $this->post("/magazzino/richieste/{$r->id}/approva", ['approvati' => $r->righe->mapWithKeys(fn ($x) => [$x->id => 2])->all(), 'consegna' => 1])->assertSessionHasErrors('quantita');
        $this->assertSame([10, 1, 'approvata'], [$a->fresh()->giacenza, $b->fresh()->giacenza, $r->fresh()->stato]);
        $this->assertSame(0, Movimento::where('richiesta_id', $r->id)->count());
        $this->assertTrue(Avviso::where('titolo', 'Materiale approvato')->where('url', "/magazzino/richieste/{$r->id}")->exists());
    }

    public function test_rifiuto_con_motivo_e_annullamento_di_chi_ha_chiesto(): void
    {
        $a = $this->articolo();
        $r = $this->chiede('docente.italiano', [$a->id => 1]);
        $this->come('segreteria');
        $this->post("/magazzino/richieste/{$r->id}/respingi")->assertSessionHasErrors('risposta');
        $this->post("/magazzino/richieste/{$r->id}/respingi", ['risposta' => 'Già consegnato ieri'])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->daLeggere('docente.italiano', "/magazzino/richieste/{$r->id}"));
        $this->come('docente.italiano');
        $this->get("/magazzino/richieste/{$r->id}")->assertSee('Già consegnato ieri');
        $this->post("/magazzino/richieste/{$r->id}/annulla")->assertSessionHasErrors('stato');
        $altra = $this->chiede('docente.italiano', [$a->id => 3]);
        $this->post("/magazzino/richieste/{$altra->id}/annulla")->assertSessionHasNoErrors();
        $this->assertSame('annullata', $altra->fresh()->stato);
        $this->assertSame(0, $this->daLeggere('segreteria', "/magazzino/richieste/{$altra->id}"));
    }

    public function test_si_chiede_solo_cio_che_e_nel_catalogo(): void
    {
        $riservato = $this->articolo(5, 0, ['richiedibile' => false]);
        $dismesso = $this->articolo(5, 0, ['attivo' => false]);
        $a = $this->articolo();
        $n = RichiestaMateriale::count();
        $this->come('docente.italiano');
        $this->get('/magazzino/richieste/nuova')->assertOk()->assertSee($a->nome)->assertDontSee($riservato->nome)->assertDontSee($dismesso->nome);
        foreach ([[$riservato->id => 1], [$dismesso->id => 1], [99999 => 1], [$a->id => 0], [$a->id => -1], [$a->id => 5000], []] as $q) {
            $this->post('/magazzino/richieste', ['quantita' => $q])->assertSessionHasErrors();
        }
        $this->assertSame($n, RichiestaMateriale::count());
        // Un doppio clic non crea due richieste.
        $this->post('/magazzino/richieste', ['quantita' => [$a->id => 1]]);
        $this->post('/magazzino/richieste', ['quantita' => [$a->id => 1]]);
        $this->assertSame($n + 1, RichiestaMateriale::count());
    }

    // --- Beni e affidamenti

    public function test_beni_numerati_e_avviso_oltre_duecento_euro(): void
    {
        $this->come('segreteria');
        $ultimo = Bene::max('numero');
        $this->post('/magazzino/beni', ['nome' => 'Calcolatrice', 'stato' => 'nuovo', 'valore' => 200, 'quanti' => 3])->assertSessionHasNoErrors()->assertSessionHas('ok', fn ($t) => ! str_contains($t, 'inventario'));
        $this->assertSame([$ultimo + 1, $ultimo + 2, $ultimo + 3], Bene::where('nome', 'Calcolatrice')->orderBy('numero')->pluck('numero')->all());
        $this->post('/magazzino/beni', ['nome' => 'Proiettore', 'stato' => 'nuovo', 'valore' => '200.01'])->assertSessionHas('ok', fn ($t) => str_contains($t, 'iscritto nell\'inventario'));
        $b = Bene::firstWhere('nome', 'Proiettore');
        $this->get("/magazzino/beni/{$b->id}")->assertOk()->assertSee('va iscritto nell\'inventario');
        $this->get('/magazzino/beni?mostra=inventario')->assertSee('Proiettore')->assertDontSee('Calcolatrice');
        // Dismesso, il bene conserva numero e scheda.
        $this->post("/magazzino/beni/{$b->id}/dismetti")->assertSessionHasErrors('motivo');
        $this->post("/magazzino/beni/{$b->id}/dismetti", ['motivo' => 'Rotto'])->assertSessionHasNoErrors();
        $this->get('/magazzino/beni')->assertDontSee('Proiettore');
        $this->post('/magazzino/affidamenti', ['beni' => [$b->id], 'user_id' => auth()->id(), 'dal' => '2026-12-10'])->assertSessionHasErrors('beni');
        $this->post('/magazzino/beni', ['nome' => 'Altro', 'stato' => 'nuovo'])->assertSessionHasNoErrors();
        $this->assertSame($b->numero + 1, Bene::firstWhere('nome', 'Altro')->numero);
        $this->post("/magazzino/beni/{$b->id}/riprendi")->assertSessionHasNoErrors();
        $this->assertNull($b->fresh()->dismesso_il);
    }

    public function test_affidamento_verbale_e_restituzione(): void
    {
        $this->come('segreteria');
        $beni = app(Magazzino::class)->registraBeni(['nome' => 'Tablet', 'stato' => 'nuovo', 'valore' => 150], 2);
        [$uno, $due] = [$beni[0], $beni[1]];
        $aula = Aula::where('tipo', 'laboratorio')->first();
        $docente = User::firstWhere('username', 'docente.arte');
        $dati = ['beni' => [$uno->id, $due->id], 'user_id' => $docente->id, 'aula_id' => $aula->id, 'dal' => '2026-12-09'];
        foreach (['studente1', 'genitore1'] as $chi) {
            $this->post('/magazzino/affidamenti', ['user_id' => User::firstWhere('username', $chi)->id] + $dati)->assertSessionHasErrors('user_id');
        }
        $this->post('/magazzino/affidamenti', ['dal' => '2026-12-11'] + $dati)->assertSessionHasErrors('dal');
        $this->get("/magazzino/affidamenti/nuovo?beni[]={$uno->id}&beni[]={$due->id}")->assertOk()->assertSee($docente->nominativo)->assertDontSee('Abate Alice');
        $this->post('/magazzino/affidamenti', $dati)->assertSessionHasNoErrors();
        $x = Affidamento::latest('id')->first();
        $url = "/magazzino/affidamenti/{$x->id}";
        $this->assertSame([$docente->id, $aula->nome, 2], [$x->user_id, $x->luogo, $x->righe->count()]);
        $this->assertSame($aula->id, $uno->fresh()->aula_id);
        $this->assertSame(1, $this->daLeggere('docente.arte', $url));
        $this->get("$url/verbale")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        // Un bene fuori non si affida a un altro e non si dismette.
        $this->post('/magazzino/affidamenti', ['beni' => [$uno->id]] + $dati)->assertSessionHasErrors('beni');
        $this->post("/magazzino/beni/{$uno->id}/dismetti", ['motivo' => 'Rotto'])->assertSessionHasErrors('motivo');

        $righe = $x->righe->pluck('id', 'bene_id');
        $torna = ['restituito_il' => '2026-12-10', 'stato' => 'guasto', 'note' => 'Schermo rotto', 'posto' => 'Armadio B'];
        $this->post("$url/restituisci", $torna)->assertSessionHasErrors('righe');
        $this->post("$url/restituisci", ['righe' => [$righe[$uno->id]], 'restituito_il' => '2026-12-01'] + $torna)->assertSessionHasErrors('restituito_il');
        $this->post("$url/restituisci", ['righe' => [BeneAffidato::where('affidamento_id', '!=', $x->id)->value('id')]] + $torna)->assertSessionHasErrors('righe');
        $this->post("$url/restituisci", ['righe' => [$righe[$uno->id]]] + $torna)->assertSessionHasNoErrors();
        $this->assertSame(['guasto', 'Armadio B', null], array_values($uno->fresh()->only(['stato', 'posto', 'aula_id'])));
        $this->assertSame(1, $this->daLeggere('docente.arte', $url));
        $this->assertSame(1, $x->righe()->whereNotNull('aperto_id')->count());
        $this->post("$url/restituisci", ['righe' => [$righe[$uno->id]]] + $torna)->assertSessionHasErrors('righe');
        $this->post("$url/restituisci", ['righe' => [$righe[$due->id]], 'stato' => 'buono'] + $torna)->assertSessionHasNoErrors();
        $this->assertSame(0, $this->daLeggere('docente.arte', $url));
        // Si può affidare di nuovo e lo storico resta.
        $this->post('/magazzino/affidamenti', ['beni' => [$uno->id], 'user_id' => User::firstWhere('username', 'docente.inglese')->id, 'dal' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->get("/magazzino/beni/{$uno->id}")->assertOk()->assertSee('Schermo rotto')->assertSee('Barone Irene')->assertSee($docente->nominativo);
    }

    public function test_i_beni_di_chi_non_e_piu_in_servizio_restano_visibili(): void
    {
        $this->come('segreteria');
        $m = app(Magazzino::class);
        $u = User::firstWhere('username', 'docente.supplente');
        $x = $m->affida($m->registraBeni(['nome' => 'Registratore', 'stato' => 'buono']), $u, ['dal' => '2026-12-01'], auth()->user());
        $this->get('/magazzino')->assertDontSee('Beni da farsi restituire');
        $u->docente->contratti()->update(['al' => '2026-12-09']);
        $this->get('/magazzino')->assertSee('Beni da farsi restituire')->assertSee($u->nominativo);
        $this->get('/magazzino/affidamenti?mostra=cessati')->assertSee($u->nominativo)->assertSee('Non più in servizio')->assertDontSee('Pace Silvia');
        $this->get('/magazzino/affidamenti/nuovo?beni[]='.Bene::doesntHave('aperto')->value('id'))->assertOk()->assertDontSee($u->nominativo);
        // Anche con l'utenza disattivata.
        User::firstWhere('username', 'docente.scienze')->update(['attivo' => false]);
        $this->get('/magazzino/affidamenti?mostra=cessati')->assertSee('Pace Silvia');
        $this->get("/magazzino/affidamenti/{$x->id}")->assertOk()->assertSee('non risulta più in servizio');
        $this->post("/magazzino/affidamenti/{$x->id}/restituisci", ['righe' => $x->righe()->pluck('id')->all(), 'restituito_il' => '2026-12-10', 'stato' => 'buono'])->assertSessionHasNoErrors();
        $this->get('/magazzino/affidamenti?mostra=cessati')->assertDontSee($u->nominativo);
    }

    public function test_il_nuovo_anno_e_le_aule_eliminate_non_tolgono_nulla(): void
    {
        $prima = [Articolo::sum('giacenza'), Movimento::count(), BeneAffidato::whereNotNull('aperto_id')->count(), RichiestaMateriale::count()];
        $x = Affidamento::first();
        anno_corrente()->update(['corrente' => false]);
        AnnoScolastico::create(['nome' => '2027/2028', 'inizio' => '2027-09-13', 'fine' => '2028-06-08', 'corrente' => true]);
        $x->aula->delete();
        $this->assertSame($prima, [Articolo::sum('giacenza'), Movimento::count(), BeneAffidato::whereNotNull('aperto_id')->count(), RichiestaMateriale::count()]);
        $this->come('segreteria');
        $this->get('/magazzino')->assertOk();
        $this->get("/magazzino/affidamenti/{$x->id}")->assertOk()->assertSee('Laboratorio di scienze');
        // L'addetto resta tale finché la dirigenza non chiude l'incarico.
        $this->assertContains('magazzino', Incarico::pluriennali());
    }

    // --- Ricerca, etichette, esportazioni

    public function test_la_ricerca_riconosce_i_codici_letti(): void
    {
        $this->come('segreteria');
        $a = $this->articolo(1, 0, ['codice_barre' => '8001234567890']);
        $b = Bene::orderBy('numero')->first();
        $b->update(['seriale' => 'SN-778899']);
        $this->get('/magazzino/cerca?q=8001234567890')->assertRedirect("/magazzino/articoli/{$a->id}");
        // Indirizzo del codice QR, anche storpiato dalla tastiera; numero dell'etichetta; matricola.
        foreach (["http://localhost/magazzino/beni/{$b->id}", "httpÇ--localhost-magazzino-beni-{$b->id}", $b->codice, 'b'.$b->numero, 'SN-778899'] as $q) {
            $this->get('/magazzino/cerca?'.http_build_query(['q' => $q]))->assertRedirect("/magazzino/beni/{$b->id}");
        }
        $this->get('/magazzino/cerca?q=microscopio')->assertOk()->assertSee($b->codice);
        $this->get('/magazzino/cerca?q=pace')->assertOk()->assertSee('affidato a Pace Silvia');
        $this->get('/magazzino/cerca?q=zzz')->assertOk()->assertSee('Nessun risultato');
        $this->post('/magazzino/articoli', ['nome' => 'Doppio', 'unita' => 'pezzi', 'codice_barre' => '8001234567890'])->assertSessionHasErrors('codice_barre');
    }

    public function test_etichette_ed_esportazioni(): void
    {
        $this->come('segreteria');
        $beni = app(Magazzino::class)->registraBeni(['nome' => 'Sedia pieghevole – città', 'stato' => 'nuovo'], 30);
        $pagine = fn (string $pdf) => preg_match_all('#/Type\s*/Page\b(?!s)#', $pdf);
        $this->assertSame(2, $pagine(Etichette::beni($beni, '24')));
        $this->assertSame(1, $pagine(Etichette::beni($beni, '40')));
        $this->assertSame(2, $pagine(Etichette::beni($beni->take(2), '24', 24)));
        $this->get('/magazzino/etichette?beni[]='.$beni[0]->id)->assertOk()->assertSee('Una etichetta');
        $this->assertStringStartsWith('%PDF', $this->get('/magazzino/etichette/pdf?formato=40&inizio=3&beni[]='.$beni[0]->id)->assertOk()->getContent());
        $this->get('/magazzino/etichette/pdf?formato=99')->assertSessionHasErrors('formato');
        $this->get('/magazzino/etichette/pdf?q=zzzz')->assertRedirect(route('magazzino.beni.index'));
        // Senza accesso il codice porta al login, non alla scheda.
        foreach (['articoli/esporta', 'movimenti/esporta', 'beni/esporta'] as $p) {
            foreach (['pdf', 'xlsx', 'csv'] as $f) {
                $this->get("/magazzino/$p/$f")->assertOk();
            }
        }
        $csv = $this->get('/magazzino/movimenti/esporta/csv?q=Gessi')->streamedContent();
        $this->assertStringContainsString('"Gessi bianchi";scatole;24;;24;"Cartoleria Esempio";"Bolla 102"', $csv);
        $this->assertStringNotContainsString('Penne', $csv);
        auth()->logout();
        $this->get('/magazzino/beni/'.$beni[0]->id)->assertRedirect('/login');
    }

    // --- Altri moduli

    public function test_modulo_spento(): void
    {
        $this->come('dirigente');
        $this->get('/impostazioni/moduli')->assertOk()->assertSee('2 beni sono affidati');
        $this->put('/impostazioni/moduli/magazzino', ['acceso' => 0])->assertSessionHasNoErrors();
        foreach (['', '/articoli', '/beni/1', '/affidamenti/1/verbale'] as $p) {
            $this->get("/magazzino$p")->assertNotFound();
        }
        $this->post('/magazzino/articoli', ['nome' => 'X', 'unita' => 'pezzi'])->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee(route('magazzino.index'))->assertDontSee('richiesta di materiale');
        $this->get('/incarichi/nuovo')->assertOk()->assertDontSee('Magazzino: cura');
        $this->get('/profilo')->assertOk()->assertDontSee('beni affidati');
        $this->come('docente.italiano');
        $this->get('/')->assertOk()->assertDontSee('Materiale e beni');
        Impostazione::scrivi('modulo_magazzino', '1');
        $this->get('/magazzino')->assertOk();
    }

    public function test_funziona_senza_aule_e_senza_protocollo(): void
    {
        Impostazione::scrivi('modulo_aule', '0');
        Impostazione::scrivi('modulo_protocollo', '0');
        $n = Registrazione::count();
        $b = Bene::doesntHave('aperto')->first();
        $this->come('segreteria');
        $this->assertContains('Magazzino', collect(VociMenu::gruppi(auth()->user()))->pluck('nome'));
        $this->get('/magazzino/affidamenti/nuovo?beni[]='.$b->id)->assertOk()->assertDontSee('Protocolla');
        $this->post('/magazzino/affidamenti', ['beni' => [$b->id], 'user_id' => User::firstWhere('username', 'docente.arte')->id, 'aula_id' => Aula::first()->id, 'dal' => '2026-12-10', 'protocolla' => 1])->assertSessionHasNoErrors();
        $x = Affidamento::latest('id')->first();
        $this->get("/magazzino/affidamenti/{$x->id}")->assertOk()->assertDontSee('Protocolla');
        $this->get("/magazzino/affidamenti/{$x->id}/verbale")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->post("/magazzino/affidamenti/{$x->id}/protocolla")->assertNotFound();
        $this->assertSame($n, Registrazione::count());
        $this->get('/magazzino/richieste/nuova')->assertOk();
    }

    public function test_con_il_protocollo_il_verbale_prende_un_numero_solo(): void
    {
        $this->come('segreteria');
        $b = Bene::doesntHave('aperto')->first();
        $u = User::firstWhere('username', 'docente.arte');
        $this->post('/magazzino/affidamenti', ['beni' => [$b->id], 'user_id' => $u->id, 'dal' => '2026-12-10', 'protocolla' => 1])->assertSessionHas('ok', fn ($t) => str_contains($t, 'Verbale protocollato'));
        $x = Affidamento::latest('id')->first();
        $r = Registrazione::where('tipo', 'verbale_affidamento')->firstOrFail();
        $this->assertStringContainsString("Verbale di consegna n. {$x->id}", $r->oggetto);
        $this->assertSame(['interno', $u->id], [$r->verso, $r->soggetti->first()->user_id]);
        // La restituzione e una correzione della scheda non cambiano il verbale: stesso numero.
        $b->update(['nome' => 'Nome corretto']);
        $this->post("/magazzino/affidamenti/{$x->id}/restituisci", ['righe' => $x->righe->pluck('id')->all(), 'restituito_il' => '2026-12-10', 'stato' => 'usurato'])->assertSessionHasNoErrors();
        $this->post("/magazzino/affidamenti/{$x->id}/protocolla")->assertSessionHasNoErrors();
        $this->assertSame(1, Registrazione::where('tipo', 'verbale_affidamento')->count());
        $this->get("/magazzino/affidamenti/{$x->id}")->assertOk()->assertSee($r->estremi);
        $this->come('docente.arte');
        $this->get("/magazzino/affidamenti/{$x->id}/verbale")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        // Senza la spunta non si protocolla, ma si può fare dopo.
        $this->come('segreteria');
        $this->post('/magazzino/affidamenti', ['beni' => [$b->id], 'user_id' => $u->id, 'dal' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->assertSame(1, Registrazione::where('tipo', 'verbale_affidamento')->count());
        $this->post('/magazzino/affidamenti/'.Affidamento::max('id').'/protocolla')->assertSessionHas('ok', 'Verbale protocollato.');
        $this->assertSame(2, Registrazione::where('tipo', 'verbale_affidamento')->count());
    }
}
