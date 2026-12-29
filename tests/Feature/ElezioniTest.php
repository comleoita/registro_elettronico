<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\Avviso;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\Elezioni\Candidato;
use App\Models\Elezioni\Collegio;
use App\Models\Elezioni\Elettore;
use App\Models\Elezioni\Elezione;
use App\Models\Elezioni\Lista;
use App\Models\Elezioni\Nomina;
use App\Models\Genitore;
use App\Models\Incarico;
use App\Models\Iscrizione;
use App\Models\LogAttivita;
use App\Models\Protocollo\Registrazione;
use App\Models\User;
use App\Services\Elezioni;
use App\Services\SpoglioElezioni;
use App\Services\StampeElezioni;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class ElezioniTest extends TestCase
{
    private function servizio(): Elezioni
    {
        return app(Elezioni::class);
    }

    private function da(string $u): static
    {
        $this->come($u);

        return $this;
    }

    private function utente(string $u): User
    {
        return User::firstWhere('username', $u);
    }

    /** Elezione indetta che si apre tra venti giorni. */
    private function indetta(string $tipo, array $posti, ?array $classi = null, array $altro = []): Elezione
    {
        $apre = now()->addDays(20)->setTime(8, 0);
        $e = $this->servizio()->crea($altro + ['tipo' => $tipo, 'titolo' => 'Prova', 'apre' => $apre, 'chiude' => $apre->copy()->setTime(18, 0), 'liste_dal' => $tipo === 'classe' ? null : now()->subHour(), 'liste_fino' => $tipo === 'classe' ? null : now()->addDays(5)], $posti, $classi, $this->utente('dirigente'));
        $this->servizio()->indici($e, $this->utente('dirigente'));

        return $e->fresh();
    }

    private function apri(Elezione $e): Elezione
    {
        Carbon::setTestNow($e->apre->copy()->addMinutes(5));
        $this->servizio()->apri($e);

        return $e->fresh();
    }

    private function chiudi(Elezione $e): Elezione
    {
        Carbon::setTestNow($e->chiude->copy()->addMinute());

        return $e->fresh();
    }

    private function elettore(Collegio $c, string $u): Elettore
    {
        return Elettore::with('collegio')->where('collegio_id', $c->id)->where('user_id', $this->utente($u)->id)->firstOrFail();
    }

    private function candidato(Collegio $c, string $u): Candidato
    {
        return Candidato::where('collegio_id', $c->id)->where('elettore_id', $this->elettore($c, $u)->id)->firstOrFail();
    }

    private function lista(Collegio $c, string $motto, array $utenti): Lista
    {
        $l = $c->liste()->create(['motto' => $motto, 'numero' => $c->liste()->count() + 1, 'stato' => 'ammessa']);
        foreach ($utenti as $i => $u) {
            $l->candidati()->create(['collegio_id' => $c->id, 'elettore_id' => $this->elettore($c, $u)->id, 'ordine' => $i + 1, 'stato' => 'ammessa']);
        }

        return $l;
    }

    // --- Calcoli

    /** Esempio calcolato a mano: cifre 340, 280, 160, 60 per 7 posti. Quozienti: 340 280 170 160 140 113,3 93,3 (85, 80). */
    public function test_dhondt_calcolato_a_mano(): void
    {
        $r = (new SpoglioElezioni)->dhondt([1 => ['cifra' => 340, 'candidati' => 9], 2 => ['cifra' => 280, 'candidati' => 9], 3 => ['cifra' => 160, 'candidati' => 9], 4 => ['cifra' => 60, 'candidati' => 9]], 7);
        $this->assertSame([1 => 3, 2 => 3, 3 => 1, 4 => 0], $r['posti']);
        $this->assertSame([1, 2, 1, 3, 2, 1, 2], array_column($r['passi'], 'lista'));
        $this->assertSame([1, 1, 2, 1, 2, 3, 3], array_column($r['passi'], 'divisore'));
    }

    public function test_dhondt_parita_liste_esaurite_e_senza_voti(): void
    {
        $ultima = new SpoglioElezioni(fn ($v) => array_reverse($v));
        // 60:2 = 30:1. A parità di quoziente vince la cifra maggiore, senza sorteggio.
        $r = $ultima->dhondt([1 => ['cifra' => 30, 'candidati' => 5], 2 => ['cifra' => 60, 'candidati' => 5]], 2);
        $this->assertSame([1 => 0, 2 => 2], $r['posti']);
        $this->assertSame([], $r['passi'][1]['sorteggio']);
        // Stesse cifre e un posto solo: si sorteggia.
        $r = $ultima->dhondt([1 => ['cifra' => 20, 'candidati' => 5], 2 => ['cifra' => 20, 'candidati' => 5]], 1);
        $this->assertSame([1 => 0, 2 => 1], $r['posti']);
        $this->assertSame([1, 2], $r['passi'][0]['sorteggio']);
        // La lista con un solo candidato cede gli altri posti; quella senza voti non ne prende.
        $r = $ultima->dhondt([1 => ['cifra' => 90, 'candidati' => 1], 2 => ['cifra' => 10, 'candidati' => 2], 3 => ['cifra' => 0, 'candidati' => 9]], 5);
        $this->assertSame([1 => 1, 2 => 2, 3 => 0], $r['posti']);
    }

    public function test_graduatorie(): void
    {
        $s = new SpoglioElezioni(fn ($v) => array_reverse($v));
        $g = $s->graduatoria([1 => 3, 2 => 5, 3 => 3, 4 => 0, 5 => 1], 2);
        $this->assertSame([2, 3, 1, 5], $g['ordine']);
        $this->assertSame([['ordine' => [3, 1], 'voti' => 3, 'decisivo' => true]], $g['sorteggi']);
        // In lista a parità di preferenze vale l'ordine della lista.
        $this->assertSame([7, 5, 9], $s->inLista([5 => 1, 9 => 1, 7 => 4]));
    }

    // --- Elettori

    public function test_genitori_con_piu_figli(): void
    {
        $io = $this->utente('genitore1');
        [$prima, $terza] = [Alunno::find(1)->iscrizioneCorrente->classe, Alunno::find(13)->iscrizioneCorrente->classe];
        // Un secondo figlio nella stessa classe non dà un secondo voto.
        $io->genitore->alunni()->attach(Iscrizione::where('classe_id', $prima->id)->where('alunno_id', '!=', 1)->first()->alunno_id, ['parentela' => 'genitore']);
        $e = $this->indetta('classe', ['genitori' => 1, 'studenti' => 1], Classe::correnti()->pluck('id')->all());
        $miei = Elettore::di($io)->whereIn('collegio_id', $e->collegi()->pluck('id'))->with('collegio')->get();
        $this->assertEqualsCanonicalizing([$prima->id, $terza->id], $miei->pluck('collegio.classe_id')->all());
        $this->apri($e);
        $this->assertCount(2, $this->servizio()->daVotare($io));

        Carbon::setTestNow(self::OGGI);
        $i = $this->indetta('istituto', ['genitori' => 3]);
        $this->assertSame(1, Elettore::di($io)->whereIn('collegio_id', $i->collegi()->pluck('id'))->count());
    }

    public function test_chi_vota(): void
    {
        User::where('username', 'dsga')->update(['attivo' => false]); // resta un solo elettore ATA
        $supplente = Docente::whereHas('user', fn ($q) => $q->where('username', 'docente.supplente'))->first();
        Iscrizione::where('alunno_id', 5)->update(['al' => now()->subDay()->format('Y-m-d')]);
        $e = $this->indetta('istituto', Elezioni::postiPrevisti('istituto'));
        $n = fn (string $c) => $e->collegi()->firstWhere('componente', $c)->elettori()->count();
        $this->assertSame(['docenti' => 6, 'ata' => 1, 'genitori' => 3, 'studenti' => 3], $e->collegi->pluck('seggi', 'componente')->all());
        $this->assertSame(['docenti' => 2, 'ata' => 1, 'genitori' => 1, 'studenti' => 1], $e->collegi->pluck('preferenze', 'componente')->all());
        $this->assertSame(43, $n('studenti')); // lo studente ritirato non vota
        $this->assertSame(43, $n('genitori')); // né il suo genitore
        $this->assertSame(1, $n('ata'));
        $prima = $n('docenti');
        $this->assertFalse(Elettore::di($this->utente('dirigente'))->exists());
        $this->assertTrue(Elettore::di($this->utente('vicedirigente'))->exists());
        // Da supplente temporaneo non vota più: l'elenco si aggiorna fino all'apertura.
        $supplente->contratti()->update(['tipo' => 'breve']);
        $e = $this->apri($e);
        $this->assertSame($prima - 1, $n('docenti'));
        $this->assertTrue($e->collegi->firstWhere('componente', 'ata')->diDiritto());
        // Aperto il voto l'elenco è fermo.
        $supplente->contratti()->update(['tipo' => 'annuale']);
        $this->servizio()->apri($e);
        $this->assertSame($prima - 1, $n('docenti'));
    }

    // --- Segretezza

    public function test_il_voto_non_si_ricollega_all_elettore(): void
    {
        $e = $this->apri($this->indetta('classe', ['studenti' => 1], [1]));
        $c = $e->collegi->first();
        $log = LogAttivita::count();
        $candidato = $this->candidato($c, 'studente12');
        $avvisi = Avviso::whereIn('user_id', array_map(fn ($n) => $this->utente("studente$n")->id, range(1, 6)))->where('titolo', 'Si vota: Prova');
        $this->assertSame(6, $avvisi->clone()->toBase()->update(['created_at' => now()->subHour()]));
        foreach (range(1, 6) as $n) {
            $x = $this->elettore($c, "studente$n");
            $this->da("studente$n")->get(route('elezioni.vota', $x))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
            $this->post(route('elezioni.vota.invia', $x), ['preferenze' => [$candidato->id]])->assertRedirect(route('elezioni.ricevuta', $x));
            $this->get(route('elezioni.ricevuta', $x))->assertOk()->assertSee('conferma che hai votato')->assertDontSee($candidato->nome);
            $this->assertStringNotContainsString((string) $candidato->nome, json_encode(session()->all()));
            $this->assertArrayNotHasKey('_old_input', session()->all());
        }
        $this->assertSame($log, LogAttivita::count());
        // L'avviso si spegne, ma senza l'ora del voto.
        $this->assertCount(6, $avvisi->clone()->whereColumn('letto_il', 'created_at')->get());
        // L'urna ha solo identificativo casuale, elenco e busta chiusa: niente date, elettori o numeri d'ordine.
        $this->assertSame(['id', 'collegio_id', 'busta'], Schema::getColumnListing('elezioni_schede'));
        $this->assertEmpty(array_intersect(Schema::getColumnListing('elezioni_elettori'), ['created_at', 'updated_at', 'votato_il']));
        if (DB::getDriverName() === 'sqlite') {
            $this->assertStringContainsString('WITHOUT ROWID', DB::scalar("select sql from sqlite_master where name = 'elezioni_schede'"));
        }
        $schede = $c->schede()->get();
        $this->assertCount(6, $schede);
        $this->assertCount(6, $schede->pluck('busta')->unique());
        $this->assertCount(1, $schede->map(fn ($s) => strlen($s->busta))->unique());
        // La chiave è cifrata nel database.
        $this->assertStringNotContainsString($e->chiave_segreta, DB::table('elezioni')->where('id', $e->id)->value('chiave_segreta'));
    }

    public function test_nessun_risultato_prima_della_chiusura(): void
    {
        $e = $this->apri($this->indetta('classe', ['studenti' => 1], [1]));
        $c = $e->collegi->first();
        foreach ([1, 2, 3] as $n) {
            $this->servizio()->vota($this->elettore($c, "studente$n"), ['preferenze' => [$this->candidato($c, 'studente4')->id]]);
        }
        $this->da('dirigente')->get(route('elezioni.show', $e))->assertOk()->assertSee('25%')->assertDontSee('Votanti 3')->assertDontSee('Abate');
        $this->get(route('elezioni.elettori', $e))->assertOk()->assertSee('Ha già votato');
        $this->post(route('elezioni.scrutina', $e))->assertSessionHasErrors();
        $this->assertSame('indetta', $e->fresh()->stato);
        $this->chiudi($e);
        $this->get(route('elezioni.elettori', $e))->assertSee('Ha votato')->assertSee('Non ha votato');
    }

    public function test_un_voto_solo_e_solo_a_urne_aperte(): void
    {
        $e = $this->indetta('classe', ['studenti' => 1], [1]);
        $c = $e->collegi->first();
        $x = $this->elettore($c, 'studente1');
        $this->da('studente1')->get(route('elezioni.vota', $x))->assertForbidden();
        $e = $this->apri($e);
        $scelta = ['preferenze' => [$this->candidato($c, 'studente2')->id]];
        $this->post(route('elezioni.vota.invia', $x), $scelta)->assertRedirect(route('elezioni.ricevuta', $x));
        $this->post(route('elezioni.vota.invia', $x), $scelta)->assertSessionHasErrors();
        $this->assertFalse($this->servizio()->vota($x->load('collegio'), $scelta)); // copia rimasta "non ha votato"
        $this->assertSame(1, $c->schede()->count());
        // Dopo la chiusura no, e il segno di voto non resta.
        $tardi = $this->elettore($c, 'studente2');
        $this->chiudi($e);
        $this->da('studente2')->post(route('elezioni.vota.invia', $tardi), $scelta)->assertForbidden();
        try {
            $this->servizio()->vota($tardi, $scelta);
            $this->fail();
        } catch (LogicException) {
        }
        $this->assertFalse($tardi->fresh()->ha_votato);
        $this->assertSame(1, $c->schede()->count());
    }

    public function test_schede_non_valide(): void
    {
        $e = $this->indetta('istituto', ['genitori' => 4]);
        $c = $e->collegi->first();
        [$a, $b] = [$this->lista($c, 'Alfa', ['genitore3', 'genitore4', 'genitore5']), $this->lista($c, 'Beta', ['genitore6'])];
        $e = $this->apri($e);
        $id = fn (string $u) => $this->candidato($c, $u)->id;
        $c->refresh();
        $this->assertSame(['l' => $a->id, 'p' => [$id('genitore3')]], $this->servizio()->leggi($c, ['preferenze' => [$id('genitore3')]])); // la preferenza vale anche per la lista
        $this->assertSame(['l' => $b->id, 'p' => []], $this->servizio()->leggi($c, ['lista' => $b->id]));
        $this->assertSame(['l' => null, 'p' => []], $this->servizio()->leggi($c, ['bianca' => 1]));
        foreach ([[], ['bianca' => 1, 'lista' => $a->id], ['lista' => $b->id, 'preferenze' => [$id('genitore3')]], ['preferenze' => [$id('genitore3'), $id('genitore4'), $id('genitore5')]], ['preferenze' => [999999]], ['lista' => 999999], ['preferenze' => [$id('genitore3'), $id('genitore6')]]] as $scelta) {
            try {
                $this->servizio()->leggi($c, $scelta);
                $this->fail(json_encode($scelta));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        // Via web l'errore non riporta la scelta nella sessione.
        $x = $this->elettore($c, 'genitore1');
        $this->da('genitore1')->post(route('elezioni.vota.invia', $x), ['bianca' => 1, 'lista' => $a->id])->assertRedirect(route('elezioni.vota', $x))->assertSessionHasErrors();
        $this->assertArrayNotHasKey('_old_input', session()->all());
        $this->assertFalse($x->fresh()->ha_votato);
        $this->post(route('elezioni.vota.invia', $x), ['bianca' => ['x'], 'preferenze' => 'x', 'lista' => ['y']])->assertRedirect();
    }

    // --- Dal voto alle nomine

    public function test_consiglio_di_classe_dall_indizione_alla_surroga(): void
    {
        $this->da('dirigente')->post(route('elezioni.store'), ['tipo' => 'classe', 'titolo' => 'Consigli di classe', 'apre' => '2026-12-20T08:00', 'chiude' => '2026-12-20T18:00', 'posti' => ['studenti' => 1, 'genitori' => 1], 'classi' => [1, 2], 'regolamento' => 'Delibera n. 5'])->assertSessionHasNoErrors();
        $e = Elezione::latest('id')->first();
        $this->assertCount(4, $e->collegi);
        $this->get(route('elezioni.show', $e))->assertOk()->assertSee('Indici');
        $this->post(route('elezioni.indici', $e))->assertSessionHasNoErrors();
        $this->assertNotNull($e->fresh()->manifesto_il);
        $this->assertTrue(Registrazione::where('tipo', 'manifesto_elezione')->where('origine_id', $e->id)->exists());
        $prima = Avviso::where('evento', 'elezione')->count();
        $e = $this->apri($e->fresh());
        $avvisi = Avviso::where('evento', 'elezione')->count();
        $this->assertSame(24 + 24, $avvisi - $prima); // genitore1 è in due classi ma riceve un solo avviso
        $this->artisan('registro:elezioni')->assertSuccessful();
        $this->get(route('elezioni.index'));
        $this->assertSame($avvisi, Avviso::where('evento', 'elezione')->count());

        $c = $e->collegi->first(fn ($c) => $c->classe_id === 1 && $c->componente === 'studenti');
        foreach ([1 => 3, 2 => 3, 4 => 3, 5 => 4, 6 => 4, 3 => 5, 7 => 0] as $chi => $per) {
            $this->assertTrue($this->servizio()->vota($this->elettore($c, "studente$chi"), $per ? ['preferenze' => [$this->candidato($c, "studente$per")->id]] : ['bianca' => 1]));
        }
        $e = $this->chiudi($e);
        $this->post(route('elezioni.scrutina', $e))->assertSessionHasNoErrors();
        $this->post(route('elezioni.scrutina', $e))->assertSessionHasErrors();
        $c->refresh();
        $this->assertSame([12, 7, 7, 1, 0], [$c->aventi, $c->votanti, $c->schede, $c->bianche, $c->nulle]);
        $this->assertSame([3, 2], $c->candidati()->where('eletto', true)->reorder('posizione')->pluck('voti')->all());
        $verbale = $e->fresh()->verbale;
        $this->assertStringContainsString('il numero delle schede coincide con quello dei votanti', $verbale);
        $this->assertStringContainsString('Nessun eletto', $verbale); // le altre componenti, con zero votanti
        $this->put(route('elezioni.osservazioni', $e), ['osservazioni' => 'Nessuna contestazione <b>x</b>'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('Nessuna contestazione &lt;b&gt;', $e->fresh()->verbale);
        $this->get(route('elezioni.show', $e))->assertOk()->assertSee('Proclama gli eletti');

        $this->post(route('elezioni.proclama', $e))->assertSessionHasNoErrors();
        $this->post(route('elezioni.proclama', $e))->assertSessionHasErrors();
        $rappresentanti = fn () => Incarico::attivi()->where('tipo', 'rappresentante_studenti')->where('classe_id', 1)->with('user')->get()->pluck('user.username')->sort()->values()->all();
        $this->assertSame(['studente3', 'studente4'], $rappresentanti());
        // Dove nessuno è stato eletto restano i rappresentanti di prima.
        $this->assertSame(2, Incarico::attivi()->where('tipo', 'rappresentante_genitori')->where('classe_id', 1)->count());
        foreach (['verbale_elezione', 'eletti_elezione'] as $t) {
            $this->assertTrue(Registrazione::where('tipo', $t)->where('origine_id', $e->id)->exists(), $t);
        }
        $n = Nomina::where('user_id', $this->utente('studente3')->id)->sole();
        $r = Registrazione::where('tipo', 'nomina_elezione')->where('origine_id', $n->id)->sole();
        $this->assertTrue($r->fascicoli->contains('oggetto', mb_strtoupper($n->nome)));
        $this->assertStringContainsString($n->nome, $n->decreto);
        $this->assertTrue(Avviso::where('user_id', $n->user_id)->where('titolo', 'La tua nomina')->exists());
        $this->da('studente3')->get(route('elezioni.index'))->assertOk()->assertSee('Le tue nomine');
        $this->get(route('elezioni.nomine.decreto', $n))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->da('studente4')->get(route('elezioni.nomine.decreto', $n))->assertForbidden();

        // Rinuncia: subentra chi ha avuto un voto; poi non resta nessuno.
        $this->da('dirigente')->post(route('elezioni.nomine.sostituisci', $n), ['stato' => 'rinuncia'])->assertSessionHasNoErrors();
        $this->assertSame(['studente4', 'studente5'], $rappresentanti());
        $nuova = Nomina::where('user_id', $this->utente('studente5')->id)->sole();
        $this->assertSame($n->id, $nuova->al_posto_di_id);
        $this->assertStringContainsString('può subentrare', $nuova->decreto);
        $this->post(route('elezioni.nomine.sostituisci', $n), ['stato' => 'rinuncia'])->assertSessionHasErrors();
        $this->post(route('elezioni.nomine.sostituisci', $nuova), ['stato' => 'decaduta'])->assertSessionHas('ok', fn ($m) => str_contains($m, 'suppletive'));
        $this->assertSame(['studente4'], $rappresentanti());

        // Suppletive: solo il posto rimasto libero, senza far cessare chi è in carica.
        $s = $this->servizio()->crea(['tipo' => 'classe', 'titolo' => 'Suppletive', 'apre' => now()->addDays(9), 'chiude' => now()->addDays(9)->addHours(3), 'suppletiva' => true], ['studenti' => 1, 'genitori' => 1], [1], null);
        $this->assertSame(['studenti' => 1], $s->collegi()->pluck('seggi', 'componente')->all());

        // Le schede si eliminano dopo i ricorsi.
        $this->delete(route('elezioni.schede.elimina', $e))->assertSessionHasErrors();
        Carbon::setTestNow(now()->addDays(7));
        $this->delete(route('elezioni.schede.elimina', $e))->assertSessionHasNoErrors();
        $this->assertSame(0, $c->schede()->count());
        $this->assertNull($e->fresh()->chiave_segreta);
    }

    public function test_surroga_salta_chi_ha_lasciato_la_classe(): void
    {
        $e = $this->apri($this->indetta('classe', ['studenti' => 1], [1]));
        $c = $e->collegi->first();
        foreach ([1 => 3, 2 => 3, 4 => 3, 5 => 3, 3 => 4, 6 => 4, 7 => 4, 8 => 5, 9 => 5, 10 => 6] as $chi => $per) {
            $this->servizio()->vota($this->elettore($c, "studente$chi"), ['preferenze' => [$this->candidato($c, "studente$per")->id]]);
        }
        $e = $this->chiudi($e);
        $this->servizio()->scrutina($e, null);
        $this->servizio()->proclama($e, $this->utente('dirigente'));
        Iscrizione::where('alunno_id', $this->utente('studente5')->alunno->id)->update(['al' => now()->subDay()->format('Y-m-d')]);
        $nuova = $this->servizio()->sostituisci(Nomina::where('user_id', $this->utente('studente3')->id)->sole(), 'rinuncia', null, $this->utente('dirigente'));
        $this->assertSame($this->utente('studente6')->id, $nuova->user_id);
    }

    public function test_consiglio_di_istituto_con_liste(): void
    {
        User::where('username', 'dsga')->update(['attivo' => false]); // resta un solo elettore ATA
        $e = $this->indetta('istituto', ['ata' => 1, 'genitori' => 3, 'studenti' => 3]);
        $c = $e->collegi->firstWhere('componente', 'genitori');
        $alfa = $this->lista($c, 'Alfa', ['genitore3', 'genitore4', 'genitore5']);
        $beta = $this->lista($c, 'Beta', ['genitore6', 'genitore7']);
        $e = $this->apri($e);
        // Alfa 6, Beta 3. Quozienti: 6, 3 (Alfa:2), 3 (Beta): il secondo e il terzo posto vanno uno a testa.
        $id = fn (string $u) => $this->candidato($c, $u)->id;
        foreach ([10 => 'genitore4', 11 => 'genitore4', 12 => 'genitore5', 13 => null, 14 => null, 15 => 'genitore4'] as $n => $per) {
            $this->servizio()->vota($this->elettore($c, "genitore$n"), $per ? ['preferenze' => [$id($per)]] : ['lista' => $alfa->id]);
        }
        foreach ([16, 17, 18] as $n) {
            $this->servizio()->vota($this->elettore($c, "genitore$n"), ['lista' => $beta->id]);
        }
        $e = $this->chiudi($e);
        $this->servizio()->scrutina($e, $this->utente('dirigente'));
        $this->assertSame([[6, 2], [3, 1]], $c->liste()->get()->map(fn ($l) => [$l->voti, $l->posti])->all());
        $eletti = $c->candidati()->where('eletto', true)->get()->map(fn ($x) => $x->elettore->user->username)->sort()->values()->all();
        $this->assertSame(['genitore4', 'genitore5', 'genitore6'], $eletti); // Beta senza preferenze: vale l'ordine di lista
        $this->servizio()->proclama($e, $this->utente('dirigente'));
        $attivi = Incarico::attivi()->where('tipo', 'consiglio_istituto')->with('user')->get()->pluck('user.username')->sort()->values()->all();
        // Il docente resta (la sua componente non ha votato), il genitore di prima cessa, l'ATA entra di diritto.
        $this->assertSame(['docente.scienze', 'genitore4', 'genitore5', 'genitore6', 'segreteria'], $attivi);
        // Surroga nella stessa lista.
        $n = Nomina::where('user_id', $this->utente('genitore6')->id)->sole();
        $this->assertSame($this->utente('genitore7')->id, $this->servizio()->sostituisci($n, 'rinuncia', null, $this->utente('dirigente'))->user_id);
        $this->assertNull($this->servizio()->sostituisci(Nomina::where('user_id', $this->utente('genitore7')->id)->sole(), 'rinuncia', null, $this->utente('dirigente')));
    }

    public function test_liste_firme_accettazione_e_convalida(): void
    {
        $e = $this->indetta('istituto', ['studenti' => 3, 'docenti' => 6]);
        $e->commissione()->sync([$this->utente('docente.arte')->id => ['ruolo' => 'presidente']]);
        $c = $e->collegi->firstWhere('componente', 'studenti');
        $id = fn (string $u) => $this->elettore($c, $u)->id;
        $this->assertSame(5, $c->firmeNecessarie()); // un decimo di 44, per eccesso
        $this->da('genitore1')->get(route('elezioni.liste.nuova', $c))->assertForbidden();
        $this->da('studente1')->get(route('elezioni.liste.nuova', $c))->assertOk();
        $this->getJson(route('elezioni.elettori.cerca', $c).'?q=ab')->assertOk()->assertJsonStructure([['valore', 'nome', 'nota']]);
        $this->post(route('elezioni.liste.store', $c), ['motto' => 'Alfa', 'candidati' => [$id('studente1'), $id('studente2')], 'carta' => 1, 'firme_carta' => 50])->assertSessionHasNoErrors();
        $l = Lista::latest('id')->first();
        $this->assertSame(0, $l->firme_carta); // solo la commissione registra firme su carta
        $this->assertTrue(Avviso::where('user_id', $this->utente('studente2')->id)->where('titolo', 'Ti hanno proposto come candidato')->exists());
        $this->post(route('elezioni.liste.presenta', $l))->assertSessionHasErrors();
        $x = $l->candidati()->firstWhere('elettore_id', $id('studente2'));
        $this->post(route('elezioni.candidati.risposta', $x), ['accetta' => 1])->assertForbidden();
        $this->da('studente2')->post(route('elezioni.candidati.risposta', $x), ['accetta' => 1])->assertSessionHasNoErrors();
        $this->post(route('elezioni.liste.store', $c), ['motto' => 'Beta', 'candidati' => [$id('studente2')]])->assertSessionHasErrors(); // già in Alfa
        $this->post(route('elezioni.liste.store', $c), ['motto' => 'Beta', 'candidati' => [$id('studente9')]])->assertSessionHasNoErrors();
        $b = Lista::latest('id')->first();
        $this->post(route('elezioni.liste.firma', $l))->assertSessionHasErrors(); // ha già firmato Beta creandola
        foreach ([3, 4, 5, 6] as $n) {
            $this->da("studente$n")->post(route('elezioni.liste.firma', $l))->assertSessionHasNoErrors();
        }
        $this->post(route('elezioni.liste.presenta', $l))->assertForbidden();
        $this->da('studente1')->get(route('elezioni.show', $e))->assertOk()->assertSee('Presenta')->assertDontSee('Ammetti');
        $this->post(route('elezioni.liste.presenta', $l))->assertSessionHasNoErrors();
        $this->assertSame('Lista I - Alfa', $l->fresh()->nome);
        $this->post(route('elezioni.liste.convalida', $l), ['ammessa' => 1])->assertForbidden();
        $this->da('docente.arte')->get(route('elezioni.show', $e))->assertOk()->assertSee('Ammetti')->assertDontSee('Annulla l\'elezione');
        $this->post(route('elezioni.liste.convalida', $l), ['ammessa' => 0])->assertSessionHasErrors();
        $this->post(route('elezioni.liste.convalida', $l), ['ammessa' => 1])->assertSessionHasNoErrors();
        $this->post(route('elezioni.manifesto', $e))->assertSessionHasErrors(); // le candidature sono ancora aperte
        Carbon::setTestNow($e->liste_fino->copy()->addHour());
        $this->da('studente7')->get(route('elezioni.liste.nuova', $c))->assertForbidden();
        $this->da('docente.arte')->post(route('elezioni.manifesto', $e))->assertSessionHasNoErrors();
        $this->post(route('elezioni.liste.convalida', $l), ['ammessa' => 0, 'motivo' => 'x'])->assertForbidden();
        // La lista non presentata non arriva sulla scheda.
        $this->apri($e->fresh());
        $io = $this->elettore($c, 'studente20');
        $this->da('studente20')->get(route('elezioni.vota', $io))->assertOk()->assertSee('Alfa')->assertDontSee('Beta');
        $this->assertSame('raccolta', $b->fresh()->stato);
        // I docenti non hanno candidati: niente voto.
        $this->assertTrue($this->servizio()->daVotare($this->utente('docente.arte'))->isEmpty());
    }

    public function test_commissione_e_candidati_incompatibili(): void
    {
        $e = $this->indetta('istituto', ['docenti' => 6]);
        $c = $e->collegi->first();
        $id = $this->utente('docente.arte')->id;
        $this->da('dirigente')->getJson(route('elezioni.persone').'?q=manzi')->assertOk()->assertJsonCount(1);
        $this->put(route('elezioni.commissione', $e), ['persone' => [$id => 'presidente', $this->utente('genitore2')->id => 'presidente']])->assertSessionHasErrors();
        $this->put(route('elezioni.commissione', $e), ['persone' => [$id => 'presidente', $this->utente('genitore2')->id => 'membro']])->assertSessionHasNoErrors();
        $dati = ['motto' => 'Gamma', 'candidati' => [$this->elettore($c, 'docente.arte')->id], 'carta' => 1, 'firme_carta' => 9];
        $this->post(route('elezioni.liste.store', $c), $dati)->assertSessionHasErrors();
        $this->put(route('elezioni.commissione', $e), ['persone' => []])->assertSessionHasNoErrors();
        $this->post(route('elezioni.liste.store', $c), $dati)->assertSessionHasNoErrors();
        $this->put(route('elezioni.commissione', $e), ['persone' => [$id => 'membro']])->assertSessionHasErrors();
    }

    public function test_pochi_votanti_e_nessun_votante(): void
    {
        $e = $this->apri($this->indetta('classe', ['studenti' => 1, 'genitori' => 1], [1]));
        $c = $e->collegi->firstWhere('componente', 'studenti');
        foreach ([1, 2] as $n) {
            $this->servizio()->vota($this->elettore($c, "studente$n"), ['preferenze' => [$this->candidato($c, 'studente3')->id]]);
        }
        $e = $this->chiudi($e);
        $this->servizio()->scrutina($e, null);
        $c->refresh();
        $this->assertTrue($c->votiNascosti());
        $this->assertSame([2, 2, null], [$c->votanti, $c->schede, $c->bianche]);
        $this->assertSame(0, $c->candidati()->whereNotNull('voti')->count());
        $this->assertSame(1, $c->candidati()->where('eletto', true)->count());
        $this->assertStringContainsString('meno di 3', $e->fresh()->verbale);
        $vuoto = $e->collegi()->firstWhere('componente', 'genitori');
        $this->assertSame([0, 0, false], [$vuoto->votanti, $vuoto->schede, $vuoto->votiNascosti()]);
        $this->servizio()->proclama($e, $this->utente('dirigente'));
        $this->assertSame(1, Nomina::whereIn('collegio_id', $e->collegi->pluck('id'))->count());
        $this->assertStringStartsWith('%PDF', app(StampeElezioni::class)->pdf('eletti', $e->fresh())->output());
    }

    public function test_senza_coincidenza_non_si_proclama(): void
    {
        $e = $this->apri($this->indetta('classe', ['studenti' => 1], [1]));
        $c = $e->collegi->first();
        foreach ([1, 2, 3] as $n) {
            $this->servizio()->vota($this->elettore($c, "studente$n"), ['bianca' => 1]);
        }
        // Una scheda in più messa a mano, che oltretutto non si apre.
        DB::table('elezioni_schede')->insert(['id' => str_repeat('a', 32), 'collegio_id' => $c->id, 'busta' => 'falsa']);
        $e = $this->chiudi($e);
        $this->servizio()->scrutina($e, null);
        $this->assertSame([3, 4, 1], [$c->fresh()->votanti, $c->fresh()->schede, $c->fresh()->nulle]);
        $this->da('dirigente')->get(route('elezioni.show', $e))->assertSee('non coincide');
        $this->post(route('elezioni.proclama', $e))->assertSessionHasErrors();
        $this->assertSame('scrutinata', $e->fresh()->stato);
    }

    public function test_sorteggio_se_gli_elettori_sono_uno_in_piu_dei_posti(): void
    {
        User::where('username', 'dsga')->update(['attivo' => false]); // resta un solo elettore ATA
        $e = $this->indetta('istituto', ['ata' => 1]);
        $c = $e->collegi->first();
        $this->da('dirigente')->post(route('elezioni.elettori.aggiungi', $c), ['nome' => 'Bidello Mario'])->assertSessionHasNoErrors();
        $e = $this->chiudi($this->apri($e));
        $this->servizio()->scrutina($e, null);
        $this->assertSame(1, $c->candidati()->where('eletto', true)->count());
        $this->assertStringContainsString('sorteggio', $e->fresh()->verbale);
        $this->assertStringNotContainsString('Nessun posto è stato assegnato per sorteggio', $e->fresh()->verbale);
        $this->servizio()->proclama($e, $this->utente('dirigente'));
        $this->assertSame(1, Nomina::where('collegio_id', $c->id)->count());
    }

    public function test_voto_a_scuola_con_il_codice(): void
    {
        $e = $this->indetta('istituto', ['ata' => 2]);
        $c = $e->collegi->first();
        $this->come('dirigente');
        foreach (['Bianchi Anna', 'Bidello Mario', 'Verdi Ugo'] as $nome) {
            $this->post(route('elezioni.elettori.aggiungi', $c), ['nome' => $nome])->assertSessionHasNoErrors();
        }
        $this->post(route('elezioni.elettori.aggiungi', $c), ['nome' => 'Verdi Ugo'])->assertSessionHasErrors();
        $l = $c->liste()->create(['motto' => 'Personale', 'numero' => 1, 'stato' => 'ammessa']);
        $x = $c->elettori()->firstWhere('nome', 'Bidello Mario');
        $l->candidati()->create(['collegio_id' => $c->id, 'elettore_id' => $x->id, 'ordine' => 1, 'stato' => 'ammessa']);
        $this->post(route('elezioni.elettori.codice', $x))->assertForbidden(); // il voto non è aperto
        $e = $this->apri($e);
        $this->post(route('elezioni.elettori.codice', $x))->assertSessionHas('codice_voto');
        $codice = session('codice_voto')[1];
        $this->get(route('elezioni.elettori', $e))->assertSee($codice);
        $this->assertStringNotContainsString(str_replace('-', '', $codice), $x->fresh()->codice);
        auth()->logout();
        session()->flush();
        $this->get(route('elezioni.seggio'))->assertOk()->assertSee('Scrivi il codice')->assertSee('BRESCIA-5003');
        $this->post(route('elezioni.seggio.codice'), ['codice' => 'AAAAA-AAAAA'])->assertSessionHasErrors();
        $this->post(route('elezioni.seggio.codice'), ['codice' => ['x']])->assertSessionHasErrors();
        $this->post(route('elezioni.seggio.vota'), ['lista' => $l->id])->assertSessionHasErrors();
        $this->post(route('elezioni.seggio.codice'), ['codice' => mb_strtolower($codice)])->assertSessionHasNoErrors();
        $this->get(route('elezioni.seggio'))->assertOk()->assertSee('Personale');
        $this->post(route('elezioni.seggio.vota'), ['lista' => $l->id])->assertOk()->assertSee('conferma che hai votato');
        $this->assertTrue($x->fresh()->ha_votato);
        $this->assertNull($x->fresh()->codice);
        $this->post(route('elezioni.seggio.codice'), ['codice' => $codice])->assertSessionHasErrors();
        $this->assertSame(1, $c->schede()->count());
        $this->da('dirigente')->post(route('elezioni.elettori.codice', $x))->assertSessionHasErrors();
    }

    public function test_seggio_commissione_codici_e_tagliando(): void
    {
        $e = $this->indetta('classe', ['studenti' => 1], [1]);
        $c = $e->collegi->first();
        $e->commissione()->sync([$this->utente('docente.arte')->id => ['ruolo' => 'presidente'], $this->utente('segreteria')->id => ['ruolo' => 'segretario'], $this->utente('genitore1')->id => ['ruolo' => 'membro']]);
        $e = $this->apri($e);
        [$x, $altro] = $c->elettori()->take(2)->get();
        // Al primo ingresso si scelgono le impostazioni.
        $this->da('docente.arte')->get(route('elezioni.elettori', $e))->assertOk()->assertSeeInOrder(['id="modale-seggio"', 'data-apri', 'BRESCIA-5003'], false);
        $this->put(route('elezioni.seggio.opzioni', $e), ['codice' => 'voce', 'carta' => 20])->assertSessionHasErrors('carta');
        $this->put(route('elezioni.seggio.opzioni', $e), ['codice' => 'voce', 'carta' => 80, 'stampa' => 1])->assertSessionHasNoErrors();
        foreach (['docente.arte', 'segreteria', 'genitore1', 'dirigente'] as $u) {
            $this->da($u)->post(route('elezioni.elettori.codice', $x))->assertSessionHasNoErrors();
            $this->assertMatchesRegularExpression('/^[A-Z]+-[1-9]\d{3}$/', $codice = session('codice_voto')[1]);
        }
        $this->get(route('elezioni.elettori', $e))->assertSeeInOrder(['data-carta="80"', 'data-subito', 'ELEZIONI', $e->apre->format('d/m/Y'), 'Votazione per il Consiglio di classe della '.$c->classe->nome, $x->nome, 'Studente', $codice, 'Inserisci questo codice'], false);
        $this->da('docente.italiano')->post(route('elezioni.elettori.codice', $x))->assertForbidden();
        $this->put(route('elezioni.seggio.opzioni', $e), ['codice' => 'voce', 'carta' => 58])->assertForbidden();
        // Il codice a voce scade, scritto con lo spazio vale lo stesso.
        auth()->logout();
        Carbon::setTestNow(now()->addMinutes(31));
        $this->post(route('elezioni.seggio.codice'), ['codice' => $codice])->assertSessionHasErrors();
        Carbon::setTestNow(now()->subMinutes(5));
        $this->post(route('elezioni.seggio.codice'), ['codice' => mb_strtolower(str_replace('-', ' ', $codice))])->assertSessionHasNoErrors();
        $this->post(route('elezioni.seggio.vota'), ['bianca' => 1])->assertOk();
        $this->assertNull($x->fresh()->codice_scade);
        $this->da('segreteria')->get(route('elezioni.elettori', $e))->assertSee("<em>{$x->nome}</em>", false)->assertSee('disabled>Ha già votato', false)->assertDontSee(route('elezioni.elettori.codice', $x))->assertSee(route('elezioni.elettori.codice', $altro));
        // Codice casuale: non scade.
        $this->put(route('elezioni.seggio.opzioni', $e), ['codice' => 'casuale', 'carta' => 58])->assertSessionHasNoErrors();
        $this->post(route('elezioni.elettori.codice', $altro));
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{5}-[A-Z2-9]{5}$/', session('codice_voto')[1]);
        $this->assertNull($altro->fresh()->codice_scade);
        auth()->logout();
        session()->flush();
        $this->get(route('elezioni.seggio'))->assertSee('tagliando-esempio', false)->assertSee('K7MPQ-4XR9T')->assertDontSee('BRESCIA-5003')->assertDontSee('oppure');
        // Due elezioni aperte con codici diversi: due esempi separati da una O.
        $altra = $e->replicate(['seggio']);
        $altra->fill(['seggio' => ['codice' => 'voce', 'carta' => 58, 'stampa' => false]])->save();
        $this->get(route('elezioni.seggio'))->assertSeeInOrder(['BRESCIA-5003', '<span class="oppure">O</span>', 'K7MPQ-4XR9T'], false);
        $altra->update(['modo_voto' => 'online']);
        $this->get(route('elezioni.seggio'))->assertDontSee('BRESCIA-5003');
    }

    public function test_solo_online_solo_a_scuola_o_entrambi(): void
    {
        $dati = ['tipo' => 'classe', 'titolo' => 'Prova', 'apre' => '2026-12-20T08:00', 'chiude' => '2026-12-20T18:00', 'posti' => ['studenti' => 1], 'classi' => [1]];
        $this->da('dirigente')->get(route('elezioni.create', ['tipo' => 'classe']))->assertSeeInOrder(['Solo online', 'Online e a scuola', 'Solo a scuola']);
        $this->post(route('elezioni.store'), $dati + ['modo_voto' => 'posta'])->assertSessionHasErrors('modo_voto');
        $crea = function (string $modo) use ($dati) {
            Carbon::setTestNow('2026-12-10 09:00');
            $this->da('dirigente')->post(route('elezioni.store'), $dati + ['modo_voto' => $modo])->assertSessionHasNoErrors();
            $e = Elezione::latest('id')->first();
            $this->assertSame($modo, $e->modo_voto);

            return $e;
        };

        // Solo online: niente seggio né codici, e un avviso se qualcuno non ha le credenziali.
        $e = $crea('online');
        $c = $e->collegi->first();
        $this->get(route('elezioni.show', $e))->assertDontSee('non ha le credenziali');
        Alunno::where('user_id', $this->utente('studente3')->id)->update(['user_id' => null]);
        $this->get(route('elezioni.show', $e))->assertSee('Un elettore non ha le credenziali');
        $this->servizio()->indici($e->fresh(), $this->utente('dirigente'));
        $this->assertStringContainsString('Si vota solo online', app(StampeElezioni::class)->manifesto($e->fresh()));
        $e = $this->apri($e->fresh());
        $x = $this->elettore($c, 'studente1');
        $this->get(route('elezioni.show', $e))->assertSee('Si vota solo online')->assertDontSee('Apri il seggio');
        $this->get(route('elezioni.elettori', $e))->assertOk()->assertDontSee('Impostazioni del seggio')->assertDontSee(route('elezioni.elettori.codice', $x));
        $this->post(route('elezioni.elettori.codice', $x))->assertSessionHasErrors();
        $this->post(route('elezioni.elettori.aggiungi', $c), ['nome' => 'Verdi Ugo'])->assertSessionHasErrors();
        $this->put(route('elezioni.seggio.opzioni', $e), ['codice' => 'voce', 'carta' => 58])->assertForbidden();
        $this->da('studente1')->get(route('elezioni.vota', $x))->assertOk();
        $this->servizio()->annulla($e, 'Prova');

        // Solo a scuola: dal registro non si vota, al seggio sì.
        $e = $crea('scuola');
        $c = $e->collegi->first();
        $this->servizio()->indici($e, $this->utente('dirigente'));
        $this->assertStringContainsString('Si vota solo a scuola', app(StampeElezioni::class)->manifesto($e->fresh()));
        $e = $this->apri($e->fresh());
        $x = $this->elettore($c, 'studente1');
        $this->da('studente1')->get(route('elezioni.index'))->assertSee('Si vota a scuola, al seggio')->assertDontSee(route('elezioni.vota', $x));
        $this->get(route('elezioni.show', $e))->assertSee('Si vota a scuola, al seggio')->assertDontSee(route('elezioni.vota', $x));
        $this->get(route('elezioni.vota', $x))->assertForbidden();
        $this->post(route('elezioni.vota.invia', $x), ['bianca' => 1])->assertForbidden();
        $this->da('dirigente')->get(route('elezioni.show', $e))->assertSee('Apri il seggio');
        $this->post(route('elezioni.elettori.codice', $x))->assertSessionHasNoErrors();
        $codice = session('codice_voto')[1];
        auth()->logout();
        $this->post(route('elezioni.seggio.codice'), ['codice' => $codice])->assertSessionHasNoErrors();
        $this->post(route('elezioni.seggio.vota'), ['bianca' => 1])->assertOk();
        $this->assertTrue($x->fresh()->ha_votato);
        $this->chiudi($e);
        $this->servizio()->scrutina($e->fresh(), null);
        $this->assertStringContainsString('si sono svolte al seggio allestito a scuola, ', $e->fresh()->verbale);
    }

    public function test_ricerca_al_seggio_e_genitori_con_piu_figli(): void
    {
        $e = $this->indetta('classe', ['studenti' => 1, 'genitori' => 1], [1, 2]);
        $g = $this->utente('genitore1')->genitore;
        $g->update(['codice_fiscale' => 'RSSMRA80A01H501U', 'cognome' => 'De Santis', 'nome' => 'Maria']);
        // Un altro figlio nella stessa classe e uno in un'altra.
        $classi = $g->alunni->map->classe->pluck('id');
        $prima = $classi->first();
        $seconda = $prima === 1 ? 2 : 1;
        $fratello = fn (int $classe) => Iscrizione::whereNull('al')->where('classe_id', $classe)->whereNotIn('alunno_id', $g->alunni()->pluck('alunni.id'))->first()->alunno;
        $g->alunni()->attach($gemello = $fratello($prima), ['parentela' => 'madre']);
        $g->alunni()->attach($altro = $fratello($seconda), ['parentela' => 'madre']);
        $e = $this->apri($e);
        $sue = Elettore::with('collegio')->whereIn('collegio_id', $e->collegi()->reorder()->select('id'))->where('chiave', "g:{$g->id}")->get();
        $this->assertCount(2, $sue); // una volta per classe, non per figlio
        $stessa = $sue->firstWhere('collegio.classe_id', $prima);
        $this->assertStringContainsString($gemello->nominativo, $stessa->nota);

        $url = route('elezioni.elettori', $e);
        $trova = fn (array $dati) => $this->post(route('elezioni.elettori.trova', $e), $dati)->assertRedirect($url);
        $this->da('segreteria');
        // Tessera sanitaria: anche in minuscolo o nella casella sbagliata; il codice fiscale non finisce nell'indirizzo.
        foreach ([['fiscale' => 'rssmra80a01h501u'], ['cognome' => 'RSSMRA80A01H501U'], ['fiscale' => 'RSSMRA80A01H501U', 'cognome' => 'Altro']] as $dati) {
            $trova($dati);
            $this->get($url)->assertOk()->assertSee('Trovata una persona')->assertSee('Vota 2 volte')->assertSee($altro->nominativo)->assertSee($gemello->nominativo)->assertSee('rowspan="2"', false);
        }
        // Il codice vale per una classe sola e la ricerca resta.
        $this->from($url)->post(route('elezioni.elettori.codice', $stessa))->assertRedirect($url);
        $this->get($url)->assertSee('Trovata una persona')->assertSee($stessa->collegio->nome);
        $this->servizio()->vota($stessa, ['bianca' => 1]);
        $this->assertFalse($sue->firstWhere('id', '!=', $stessa->id)->fresh()->ha_votato);
        $this->get($url)->assertSee('Ha già votato')->assertSee(route('elezioni.elettori.codice', $sue->firstWhere('id', '!=', $stessa->id)));
        // Per nome, senza sapere la classe.
        $trova(['cognome' => 'de san', 'nome' => 'mar']);
        $this->get($url)->assertSee('De Santis Maria')->assertSee('RSSMRA80A01H501U');
        $trova(['cognome' => 'de san', 'nome' => 'zzz']);
        $this->get($url)->assertSee('Nessun elettore con questi dati');
        $this->post(route('elezioni.elettori.trova', $e), ['fiscale' => 'RSSMRA80A01'])->assertSessionHasErrors();
        $this->get(route('elezioni.elettori', [$e, 'tutti' => 1]))->assertSee('Tutti gli elettori');
        $this->get($url)->assertSee('Tutti gli elettori');
        // Aggiunto a mano: si trova con il codice fiscale.
        $c = $e->collegi()->first();
        $this->post(route('elezioni.elettori.aggiungi', $c), ['nome' => 'Neri Ugo', 'codice_fiscale' => 'XX'])->assertSessionHasErrors('codice_fiscale');
        $this->post(route('elezioni.elettori.aggiungi', $c), ['nome' => 'Neri Ugo', 'codice_fiscale' => 'bncgvn85t10f205g'])->assertSessionHasNoErrors();
        $trova(['fiscale' => 'BNCGVN85T10F205G']);
        $this->get($url)->assertSee('Neri Ugo');
        // Stesso nome senza codice fiscale: potrebbe essere un doppione.
        $doppione = Genitore::create(['cognome' => 'De Santis', 'nome' => 'Maria']);
        Elettore::create(['collegio_id' => $stessa->collegio_id, 'chiave' => "g:{$doppione->id}", 'nome' => 'De Santis Maria']);
        $trova(['cognome' => 'De Santis']);
        $this->get($url)->assertSee('Persone trovate: 2')->assertSee('controlla che non sia la stessa persona');
        $this->da('docente.italiano')->post(route('elezioni.elettori.trova', $e), ['cognome' => 'De'])->assertForbidden();
    }

    public function test_documento_di_identita_prima_del_codice(): void
    {
        $dati = ['tipo' => 'classe', 'titolo' => 'Prova', 'apre' => '2026-12-20T08:00', 'chiude' => '2026-12-20T18:00', 'posti' => ['studenti' => 1], 'classi' => [1], 'chiede_documento' => 1];
        $this->da('dirigente')->get(route('elezioni.create', ['tipo' => 'classe']))->assertSee('Richiedere, per il voto in presenza, il numero di un documento di identità?');
        // Solo online non c'è nessuno a cui chiederlo.
        $this->post(route('elezioni.store'), $dati + ['modo_voto' => 'online'])->assertSessionHasNoErrors();
        $this->assertFalse(Elezione::latest('id')->first()->chiede_documento);
        $this->post(route('elezioni.store'), $dati + ['modo_voto' => 'entrambi'])->assertSessionHasNoErrors();
        $e = Elezione::latest('id')->first();
        $this->assertTrue($e->chiede_documento);
        $this->servizio()->indici($e, $this->utente('dirigente'));
        $e = $this->apri($e->fresh());
        $x = $this->elettore($e->collegi->first(), 'studente1');
        $elenco = route('elezioni.elettori', $e);
        $codice = route('elezioni.elettori.codice', $x);
        $this->get($elenco)->assertSee('modale-documento')->assertSee('Permesso di soggiorno')->assertSee('art. 35 D.P.R. 445/2000');

        // Senza un documento completo il codice non esce.
        foreach ([[], ['documento_tipo' => 'patente'], ['documento_tipo' => 'tessera', 'documento_numero' => 'AB123'], ['documento_tipo' => 'altro', 'documento_numero' => 'AB123'], ['documento_tipo' => 'cie', 'documento_numero' => '<b>']] as $errati) {
            $this->from($elenco)->post($codice, $errati)->assertSessionHasErrors()->assertSessionMissing('codice_voto');
        }
        $this->assertNull($x->fresh()->codice);
        try {
            $this->servizio()->codice($x);
            $this->fail('Il codice è uscito senza documento.');
        } catch (LogicException) {
        }
        $this->post($codice, ['documento_tipo' => 'altro', 'documento_altro' => 'Passaporto', 'documento_numero' => 'ya1234567'])->assertSessionHasNoErrors();
        $this->assertNotEmpty(session('codice_voto')[1]);
        $this->assertSame('Passaporto YA1234567', $x->fresh()->documento());
        // Il numero è cifrato e non finisce nel registro delle attività.
        $this->assertStringNotContainsString('YA1234567', (string) $x->fresh()->getRawOriginal('documento_numero'));
        $this->assertStringNotContainsString('YA1234567', json_encode(\DB::table('log_attivita')->get()));
        $this->get($elenco)->assertSee('Passaporto YA1234567');
        $this->post($codice, ['documento_tipo' => 'cie', 'documento_altro' => 'Passaporto', 'documento_numero' => 'CA12345AB'])->assertSessionHasNoErrors();
        $this->assertSame('Carta d\'identità elettronica CA12345AB', $x->fresh()->documento());
        // Tagliandi vuoti da ritagliare, in A4 e A3.
        $this->get($elenco)->assertSee('Stampa schede monouso vuote')->assertSee('Foglio A4, 10 schede')->assertSee('Foglio A3, 21 schede');
        foreach (['a4', 'a3'] as $formato) {
            $pdf = $this->get(route('elezioni.tagliandi', [$e, $formato]))->assertOk()->assertHeader('content-type', 'application/pdf')->getContent();
            $this->assertSame(1, preg_match_all('#/Type /Page\b#', $pdf));
        }
        $this->da('studente1')->get(route('elezioni.tagliandi', [$e, 'a4']))->assertForbidden();
        // I documenti si cancellano insieme alle schede.
        $this->servizio()->annulla($e->fresh(), 'Prova');
        $this->assertNull($x->fresh()->documento_numero);
    }

    // --- Permessi e scelte

    public function test_permessi(): void
    {
        $e = $this->indetta('classe', ['studenti' => 1], [1]);
        $c = $e->collegi->first();
        $this->assertTrue($e->commissario($this->utente('segreteria'))); // la commissione dura due anni e si ripropone
        $e->commissione()->detach();
        foreach (['segreteria', 'docente.italiano', 'studente1', 'genitore1'] as $u) {
            $this->da($u)->get(route('elezioni.create'))->assertForbidden();
            $this->post(route('elezioni.store'), ['tipo' => 'classe'])->assertForbidden();
            $this->post(route('elezioni.annulla', $e), ['motivo' => 'x'])->assertForbidden();
            $this->post(route('elezioni.proclama', $e))->assertForbidden();
            $this->post(route('elezioni.scrutina', $e))->assertForbidden();
            $this->get(route('elezioni.elettori', $e))->assertForbidden();
            $this->post(route('elezioni.elettori.aggiungi', $c), ['nome' => 'x'])->assertForbidden();
            $this->post(route('elezioni.elettori.codice', $c->elettori()->first()))->assertForbidden();
            $this->get(route('elezioni.documento', [$e, 'verbale']))->assertForbidden();
            $this->getJson(route('elezioni.persone').'?q=ab')->assertForbidden();
            $this->post(route('elezioni.attiva', 'garanzia'), ['attiva' => 1])->assertForbidden();
        }
        // Chi non vota in questa elezione non la vede.
        $this->da('genitore1')->get(route('elezioni.show', $e))->assertForbidden();
        $this->da('studente20')->get(route('elezioni.show', $e))->assertForbidden();
        $this->da('studente1')->get(route('elezioni.show', $e))->assertOk()->assertDontSee('Commissione elettorale');
        $this->get(route('elezioni.documento', [$e, 'manifesto']))->assertOk();
        $this->get(route('elezioni.documento', [$e, 'eletti']))->assertForbidden();
        // Una bozza la vede solo chi la prepara.
        $b = $this->servizio()->crea(['tipo' => 'classe', 'titolo' => 'Bozza', 'apre' => now()->addDays(9), 'chiude' => now()->addDays(10)], ['studenti' => 1], [1], null);
        $this->get(route('elezioni.show', $b))->assertForbidden();
        $this->get(route('elezioni.index'))->assertOk()->assertDontSee('Bozza');
        // Non si vota al posto di un altro, nemmeno da dirigente.
        $e = $this->apri($e);
        $x = $this->elettore($c, 'studente2');
        foreach (['studente1', 'dirigente'] as $u) {
            $this->da($u)->get(route('elezioni.vota', $x))->assertForbidden();
            $this->post(route('elezioni.vota.invia', $x), ['bianca' => 1])->assertForbidden();
            $this->get(route('elezioni.ricevuta', $x))->assertForbidden();
        }
        $this->da('studente2')->get('/')->assertSee('Si vota');
        // L'elenco non cambia più durante il voto.
        $this->da('dirigente')->post(route('elezioni.elettori.escludi', $x), ['motivo' => 'x'])->assertForbidden();
    }

    public function test_sospeso_non_vota(): void
    {
        $e = $this->indetta('classe', ['studenti' => 1], [1]);
        $x = $this->elettore($e->collegi->first(), 'studente2');
        $this->da('dirigente')->post(route('elezioni.elettori.escludi', $x), ['motivo' => 'Sospeso'])->assertSessionHasNoErrors();
        $e = $this->apri($e);
        $this->assertSame('Sospeso', $x->fresh()->escluso);
        $this->assertFalse(Candidato::where('elettore_id', $x->id)->exists());
        $this->da('studente2')->get(route('elezioni.vota', $x))->assertForbidden();
        $this->assertFalse($this->servizio()->vota($x->fresh()->load('collegio'), ['bianca' => 1]));
        $this->assertSame(0, DB::table('elezioni_schede')->where('collegio_id', $x->collegio_id)->count());
    }

    public function test_consulta_e_garanzia_vanno_attivate(): void
    {
        $this->da('vicedirigente')->post(route('elezioni.attiva', 'garanzia'), ['attiva' => 1])->assertForbidden();
        $this->da('dirigente')->get(route('elezioni.create', ['tipo' => 'garanzia']))->assertForbidden();
        $this->get(route('elezioni.index'))->assertSee('Obbligatorio in tutte le scuole secondarie')->assertSee('Obbligatoria per le scuole secondarie di secondo grado');
        foreach (['garanzia', 'consulta'] as $t) {
            $this->post(route('elezioni.attiva', $t), ['attiva' => 1])->assertSessionHasNoErrors();
            $this->get(route('elezioni.create', ['tipo' => $t]))->assertOk();
        }
        // Organo di garanzia: ci si candida da soli.
        $e = $this->indetta('garanzia', Elezioni::postiPrevisti('garanzia'));
        $c = $e->collegi->firstWhere('componente', 'studenti');
        $this->assertSame(['studenti' => 1, 'genitori' => 1], $e->collegi->pluck('seggi', 'componente')->all());
        $this->da('studente5')->get(route('elezioni.show', $e))->assertOk()->assertSee('Mi candido');
        $this->post(route('elezioni.candidature.store', $c))->assertSessionHasNoErrors();
        $x = $this->candidato($c, 'studente5');
        $this->assertSame('presentata', $x->stato);
        $this->da('dirigente')->get(route('elezioni.show', $e))->assertOk();
        $this->post(route('elezioni.candidati.convalida', $x), ['ammessa' => 1])->assertSessionHasNoErrors();
        $e = $this->apri($e);
        foreach ([1, 2, 3] as $n) {
            $this->servizio()->vota($this->elettore($c, "studente$n"), ['preferenze' => [$x->id]]);
        }
        $e = $this->chiudi($e);
        $this->servizio()->scrutina($e, null);
        $this->servizio()->proclama($e, $this->utente('dirigente'));
        $this->assertSame('studente5', Incarico::attivi()->where('tipo', 'organo_garanzia')->sole()->user->username);
        $this->post(route('elezioni.attiva', 'consulta'), ['attiva' => 0]);
        $this->assertFalse(Elezioni::attiva('consulta'));
    }

    public function test_date_e_annullamento(): void
    {
        $base = ['tipo' => 'classe', 'titolo' => 'X', 'posti' => ['studenti' => 1], 'classi' => [1]];
        $this->come('dirigente');
        foreach ([['2026-12-01T08:00', '2026-12-01T18:00'], ['2026-12-20T08:00', '2026-12-20T09:00'], ['2026-12-20T08:00', '2026-12-19T08:00']] as [$a, $b]) {
            $this->post(route('elezioni.store'), $base + ['apre' => $a, 'chiude' => $b])->assertSessionHasErrors();
        }
        $this->post(route('elezioni.store'), ['classi' => []] + $base + ['apre' => '2026-12-20T08:00', 'chiude' => '2026-12-20T18:00'])->assertSessionHasErrors('classi');
        $e = $this->apri($this->indetta('classe', ['studenti' => 1], [1]));
        $this->put(route('elezioni.update', $e), $base)->assertForbidden();
        $this->servizio()->vota($this->elettore($e->collegi->first(), 'studente1'), ['bianca' => 1]);
        $this->post(route('elezioni.proroga', $e), ['chiude' => $e->chiude->copy()->subHour()->format('Y-m-d H:i')])->assertSessionHasErrors();
        $this->post(route('elezioni.proroga', $e), ['chiude' => $e->chiude->copy()->addHour()->format('Y-m-d H:i')])->assertSessionHasNoErrors();
        $this->assertSame(2, Registrazione::where('tipo', 'manifesto_elezione')->where('origine_id', $e->id)->count());
        $this->post(route('elezioni.annulla', $e), ['motivo' => 'Errore nelle classi'])->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('elezioni_schede')->where('collegio_id', $e->collegi->first()->id)->count());
        $this->da('studente2')->get(route('elezioni.show', $e))->assertForbidden();
        $this->assertTrue($this->servizio()->daVotare($this->utente('studente2'))->isEmpty());
    }

    public function test_stampe_senza_data_di_stampa(): void
    {
        $e = Elezione::firstWhere('stato', 'proclamata');
        // I file dei dati dimostrativi non esistono durante le prove: qui si protocolla di nuovo.
        DB::table('protocollo_registrazioni')->pluck('id')->each(fn ($id) => DB::table('protocollo_registrazioni')->where('id', $id)->update(['chiave' => "prova-$id"]));
        DB::table('protocollo_attese')->delete();
        $this->come('dirigente');
        foreach ([['manifesto', 'a3'], ['manifesto', 'a4'], ['verbale', 'a4'], ['eletti', 'a3'], ['eletti', 'a4']] as [$d, $f]) {
            $this->get(route('elezioni.documento', [$e, $d, 'formato' => $f]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
        $this->assertNotNull($e->fresh()->ultimoProtocollo('eletti_elezione'));
        $this->get(route('elezioni.documento', [$e, 'altro']))->assertNotFound();
        $this->get(route('elezioni.show', $e))->assertOk()->assertSee('Abate')->assertSee('Decreto');
        $h = view('pdf.elezioni.decreto', ['n' => Nomina::first()])->render();
        $this->assertStringNotContainsString('Stampato il', $h);
    }
}
