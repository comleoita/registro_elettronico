<?php

namespace Tests\Feature;

use App\Models\AssenzaDocente;
use App\Models\Autorizzazione;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Disposizione;
use App\Models\Docente;
use App\Models\Impostazione;
use App\Models\Modulo;
use App\Models\OraLezione;
use App\Models\OrarioLezione;
use App\Models\Richiesta;
use App\Models\SupplenzaOraria;
use App\Models\VariazioneOrario;
use App\Services\AssenzeDocenti;
use App\Services\Sostituzioni;
use App\Support\VociMenu;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Tests\TestCase;

/** Venerdì 11/12/2026: disposizioni, abbinamenti automatici, ore a pagamento, stampe e gite. */
class SostituzioniTest extends TestCase
{
    private const VENERDI = '2026-12-11';

    private function docente(string $cognome): Docente
    {
        return Docente::firstWhere('cognome', $cognome);
    }

    private function manca(string $cognome, array $altro = []): AssenzaDocente
    {
        return AssenzaDocente::create($altro + ['docente_id' => $this->docente($cognome)->id, 'dal' => self::VENERDI, 'al' => self::VENERDI, 'motivo' => 'malattia']);
    }

    private function righe(): Collection
    {
        $this->come('dirigente');

        return $this->get('/sostituzioni?data='.self::VENERDI)->assertOk()->viewData('righe');
    }

    /** Docenti senza lezione il venerdì a quell'ora. */
    private function liberi(int $ora): Collection
    {
        $occupati = app(AssenzeDocenti::class)->lezioni(Carbon::parse(self::VENERDI))->where('ora', $ora)->pluck('in_cattedra');

        return Docente::where('attivo', true)->whereNotIn('id', $occupati)->where('tempo_determinato', false)->orderBy('id')->get();
    }

    private function insegna(Docente $d, int $classe): bool
    {
        return Cattedra::where(['docente_id' => $d->id, 'classe_id' => $classe])->exists();
    }

    private function disponibile(Docente $d, int $ora): void
    {
        Disposizione::firstOrCreate(['docente_id' => $d->id, 'giorno' => 5, 'ora' => $ora]);
    }

    public function test_solo_la_dirigenza(): void
    {
        foreach (['segreteria', 'docente.italiano', 'genitore1', 'studente1'] as $u) {
            $this->come($u);
            $this->get('/sostituzioni')->assertForbidden();
            $this->post('/sostituzioni/genera')->assertForbidden();
            $this->get('/sostituzioni/stampa/esporre')->assertForbidden();
            $this->get('/sostituzioni/stampa/dirigenza')->assertForbidden();
        }
        $this->come('vicedirigente');
        $this->get('/sostituzioni')->assertOk()->assertSee('Docenti assenti tutto il giorno')->assertSee('Docenti assenti solo nelle ore');
        $this->come('segreteria');
        $this->get('/supplenze')->assertOk()->assertDontSee('Vai alle sostituzioni');
        $this->get('/orario/disposizioni')->assertOk();
        $this->come('docente.italiano');
        $this->get('/orario/disposizioni')->assertForbidden();
    }

    public function test_genera_con_priorita_ai_docenti_della_classe(): void
    {
        $this->manca('Manzi');
        $riga = $this->righe()->firstWhere('stato', 'scoperta');
        $ora = $riga->ora;
        [$sua, $altri] = $this->liberi($ora)->reject(fn ($d) => $d->cognome === 'Manzi')->partition(fn ($d) => $this->insegna($d, $riga->classe->id));
        $this->assertNotEmpty($sua);
        $altro = $altri->first() ?? Docente::create(['cognome' => 'Aaa', 'nome' => 'Primo']);
        $this->disponibile($altro, $ora);
        $this->disponibile($sua->first(), $ora);

        $this->post('/sostituzioni/genera', ['data' => self::VENERDI])->assertSessionHasNoErrors();
        $s = SupplenzaOraria::where('ora', $ora)->sole();
        $this->assertSame([$sua->first()->id, 'disposizione', true, $riga->cattedra_id], [$s->supplente_id, $s->tipo, $s->automatica, $s->cattedra_id]);
        // Ripetere non duplica e chi è già impegnato non si riusa.
        $n = SupplenzaOraria::count();
        $this->post('/sostituzioni/genera', ['data' => self::VENERDI]);
        $this->assertSame($n, SupplenzaOraria::count());

        // Se il sostituto si assenta, l'ora torna scoperta e passa all'altro.
        AssenzaDocente::create(['docente_id' => $sua->first()->id, 'dal' => self::VENERDI, 'al' => self::VENERDI, 'motivo' => 'malattia']);
        $this->assertSame('scoperta', $this->righe()->firstWhere('cattedra_id', $riga->cattedra_id)->stato);
        $this->post('/sostituzioni/genera', ['data' => self::VENERDI]);
        $this->assertSame($altro->id, SupplenzaOraria::where(['ora' => $ora, 'cattedra_id' => $riga->cattedra_id])->sole()->supplente_id);
        $this->post('/sostituzioni/azzera', ['data' => self::VENERDI])->assertSessionHasNoErrors();
        $this->assertSame(0, SupplenzaOraria::count());
    }

    public function test_abbinamento_accontenta_piu_classi(): void
    {
        // A può coprire entrambe le classi, B solo la prima: con un abbinamento ingenuo la seconda resterebbe a un estraneo.
        $s = app(Sostituzioni::class);
        $rif = new \ReflectionClass($s);
        $rif->getProperty('insegna')->setValue($s, [1 => [10 => true, 20 => true], 2 => [10 => true]]);
        $righe = collect([(object) ['classe' => (object) ['id' => 1]], (object) ['classe' => (object) ['id' => 2]]]);
        $di = $rif->getMethod('abbina')->invoke($s, $righe, [10, 20, 30]);
        ksort($di);
        $this->assertSame([10 => 1, 20 => 0], $di);
    }

    public function test_ora_scoperta_a_pagamento_e_stampe(): void
    {
        $this->manca('Manzi');
        $riga = $this->righe()->firstWhere('stato', 'scoperta');
        $this->post('/sostituzioni/genera', ['data' => self::VENERDI]);
        $this->assertSame(0, SupplenzaOraria::count());
        $this->get('/sostituzioni?data='.self::VENERDI)->assertSee('stato-sost-scoperta', false)->assertSee('riga-scoperta', false);
        $dati = ['data' => self::VENERDI, 'ora' => $riga->ora, 'cattedra_id' => $riga->cattedra_id];
        $occupato = app(AssenzeDocenti::class)->lezioni(Carbon::parse(self::VENERDI))->first(fn ($o) => $o->ora === $riga->ora && $o->in_cattedra !== $riga->docente_assente_id);
        if ($occupato) {
            $this->post('/sostituzioni/ore', $dati + ['supplente_id' => $occupato->in_cattedra])->assertSessionHasErrors();
        }
        $this->post('/sostituzioni/ore', $dati + ['supplente_id' => $riga->docente_assente_id])->assertSessionHasErrors();
        $chi = $this->liberi($riga->ora)->first(fn ($d) => $d->id !== $riga->docente_assente_id);
        $this->post('/sostituzioni/ore', $dati + ['supplente_id' => $chi->id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('supplenze_orarie', ['supplente_id' => $chi->id, 'tipo' => 'eccedente', 'automatica' => false]);
        $this->post('/sostituzioni/ore', $dati + ['supplente_id' => $chi->id])->assertSessionHasErrors();
        $this->get('/sostituzioni?data='.self::VENERDI)->assertSee('riga-pagamento', false)->assertSee('A pagamento');

        foreach (['esporre', 'dirigenza'] as $quale) {
            $this->get("/sostituzioni/stampa/$quale?data=".self::VENERDI)->assertOk()->assertHeader('content-type', 'application/pdf');
        }
        $q = app(Sostituzioni::class)->del(Carbon::parse(self::VENERDI));
        $ore = OraLezione::get()->keyBy('numero');
        $pubblico = view('pdf.sostituzioni', compact('q', 'ore'))->render();
        $this->assertStringContainsString($chi->nominativo, $pubblico);
        $this->assertStringContainsString('Firma per presa visione', $pubblico);
        foreach (['Manzi', 'Malattia', 'agamento', 'coperta', 'ccedente'] as $vietato) {
            $this->assertStringNotContainsString($vietato, $pubblico);
        }
        // Ogni ora è scritta una volta sola, in una cella unita, e i fogli contengono tutte le righe.
        $finto = clone $q;
        $finto->righe = collect([1 => 3, 2 => 30, 4 => 1])->flatMap(fn ($n, $o) => collect()->pad($n, 0)->map(fn () => (object) ['ora' => $o, 'nome' => '3ª A', 'locale' => 'Laboratorio di informatica 1', 'supplenza' => (object) ['supplente' => $chi]]))->values();
        $fogli = $finto->fogli();
        $this->assertSame([[1, 2], [2], [4]], array_map(fn ($f) => array_map(fn ($g) => $g[0]->ora, $f), $fogli));
        $this->assertSame(34, collect($fogli)->flatten(1)->sum(fn ($g) => $g->count()));
        $html = view('pdf.sostituzioni', ['q' => $finto, 'ore' => $ore])->render();
        $this->assertSame([1, 2, 1], [substr_count($html, '<b>1ª</b>'), substr_count($html, '<b>2ª</b>'), substr_count($html, '<b>4ª</b>')]);
        $this->assertStringContainsString('rowspan="3"', $html);
        $interno = view('pdf.sostituzioni-dirigenza', compact('q', 'ore'))->render();
        foreach (['Manzi', 'Malattia', 'A pagamento', $chi->nominativo] as $serve) {
            $this->assertStringContainsString($serve, $interno);
        }

        $this->post('/sostituzioni/avvisa', ['data' => self::VENERDI])->assertSessionHasNoErrors();
        $this->assertNotNull(SupplenzaOraria::first()->avvisato_il);
        foreach (['pdf', 'xlsx', 'csv'] as $f) {
            $this->get("/sostituzioni/esporta/$f?data=".self::VENERDI)->assertOk();
        }
    }

    public function test_disposizioni_in_orario(): void
    {
        $this->come('segreteria');
        $barone = $this->docente('Barone');
        $this->put('/orario/disposizioni', ['ore_cattedra' => 18, 'ore' => [$barone->id => 4]])->assertSessionHasNoErrors();
        $this->assertSame(4, $barone->disposizioni()->count());
        $occupate = OrarioLezione::correnti()->whereRelation('cattedra', 'docente_id', $barone->id)->get()->map(fn ($l) => "$l->giorno-$l->ora");
        $this->assertEmpty($barone->disposizioni()->get()->map(fn ($l) => "$l->giorno-$l->ora")->intersect($occupate));
        $this->get("/orari?tipo=docente&id={$barone->id}")->assertOk()->assertSee('DISPOSIZIONE');
        $classe = Cattedra::firstWhere('docente_id', $barone->id)->classe_id;
        $this->get("/orari?tipo=classe&id=$classe")->assertOk()->assertDontSee('DISPOSIZIONE');
        $this->get("/orari/stampa/docente/{$barone->id}")->assertOk();
        $this->get('/orario/disposizioni')->assertOk()->assertSee('Barone');

        // Una nuova lezione nella stessa ora toglie la disposizione.
        $d = $barone->disposizioni()->first();
        OrarioLezione::create(['cattedra_id' => Cattedra::firstWhere('docente_id', $barone->id)->id, 'giorno' => $d->giorno, 'ora' => $d->ora]);
        $this->assertDatabaseMissing('disposizioni', ['id' => $d->id]);
        $this->put("/orario/disposizioni/{$barone->id}", ['celle' => ["$d->giorno-$d->ora"]])->assertSessionHasNoErrors();
        $this->assertSame(0, $barone->disposizioni()->count());
        $this->post('/orario/disposizioni/proponi')->assertSessionHasNoErrors();
    }

    private function uscita(array $dati = [], bool $pubblica = true): Autorizzazione
    {
        $this->come('dirigente');
        $this->post('/moduli/autorizzazioni', $dati + ['tipo' => 'uscita', 'titolo' => 'Teatro', 'dal' => '2026-12-18', 'scadenza' => '2026-12-16', 'inizio' => '08:00', 'fine' => '10:00', 'testo' => 'Testo', 'classi' => [Classe::firstWhere('anno', 1)->id], 'accompagnatori' => [$this->docente('Manzi')->id]])->assertSessionHasNoErrors();
        $a = Autorizzazione::latest('id')->first();
        if ($pubblica) {
            $this->post("/moduli/autorizzazioni/{$a->id}/pubblica")->assertSessionHasNoErrors();
        }

        return $a->refresh();
    }

    public function test_accompagnatore_non_in_due_uscite(): void
    {
        $manzi = $this->docente('Manzi');
        $quinta = Classe::firstWhere('anno', 5)->id;
        $a = $this->uscita();
        // Pubblicando, il docente risulta assente solo nelle ore dell'uscita.
        $x = AssenzaDocente::where('autorizzazione_id', $a->id)->sole();
        $this->assertSame([$manzi->id, 'gita', 1], [$x->docente_id, $x->motivo, (int) $x->ora_da]);

        $dati = ['tipo' => 'uscita', 'titolo' => 'Museo', 'dal' => '2026-12-18', 'scadenza' => '2026-12-16', 'testo' => 'Testo', 'classi' => [$quinta], 'accompagnatori' => [$manzi->id]];
        $this->post('/moduli/autorizzazioni', ['inizio' => '09:00', 'fine' => '12:00'] + $dati)->assertSessionHasErrors('accompagnatori');
        $this->assertDatabaseMissing('autorizzazioni', ['titolo' => 'Museo']);
        // Orario successivo: si può.
        $this->post('/moduli/autorizzazioni', ['inizio' => '10:00', 'fine' => '12:00'] + $dati)->assertSessionHasNoErrors();
        // Stessi studenti in due uscite: no.
        $this->post('/moduli/autorizzazioni', ['inizio' => '09:00', 'fine' => '12:00', 'classi' => [Classe::firstWhere('anno', 1)->id], 'accompagnatori' => []] + $dati)->assertSessionHasErrors('accompagnatori');

        // Chi accompagna non può chiedere ferie quel giorno.
        $this->come('docente.italiano');
        $this->post('/moduli/richieste/nuova/'.Modulo::firstWhere('codice', 'ferie')->id, ['dal' => '2026-12-18'])->assertSessionHasErrors('dal');
        $this->assertSame(0, Richiesta::where('codice', 'ferie')->count());

        $this->come('segreteria');
        $this->delete("/supplenze/assenze/{$x->id}")->assertSessionHasErrors();
        $this->come('dirigente');
        $this->post("/moduli/autorizzazioni/{$a->id}/annulla")->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('assenze_docenti', ['autorizzazione_id' => $a->id]);
    }

    public function test_bozze_ricontrollate_alla_pubblicazione_e_assenti_esclusi(): void
    {
        $a = $this->uscita(pubblica: false);
        $this->assertDatabaseMissing('assenze_docenti', ['autorizzazione_id' => $a->id]);
        $b = $this->uscita(['titolo' => 'Museo', 'classi' => [Classe::firstWhere('anno', 5)->id]], false);
        $this->post("/moduli/autorizzazioni/{$a->id}/pubblica")->assertSessionHasNoErrors();
        $this->post("/moduli/autorizzazioni/{$b->id}/pubblica")->assertSessionHasErrors('accompagnatori');
        $this->assertNull($b->refresh()->pubblicata_il);

        $volpi = $this->docente('Volpi');
        AssenzaDocente::create(['docente_id' => $volpi->id, 'dal' => '2026-12-17', 'al' => '2026-12-19', 'motivo' => 'malattia']);
        $dati = ['scadenza' => '2026-12-16'];
        $this->post("/moduli/autorizzazioni/{$a->id}/organizza", $dati + ['accompagnatori' => [$volpi->id]])->assertSessionHasErrors('accompagnatori');
        $this->assertTrue($a->accompagnatori()->where('docenti.id', $this->docente('Manzi')->id)->exists());
        $pace = $this->docente('Pace');
        $this->post("/moduli/autorizzazioni/{$a->id}/organizza", $dati + ['accompagnatori' => [$pace->id]])->assertSessionHasNoErrors();
        $this->assertSame([$pace->id], AssenzaDocente::where('autorizzazione_id', $a->id)->pluck('docente_id')->all());
    }

    public function test_classe_in_uscita_non_si_copre_e_libera_il_docente(): void
    {
        $quinta = Classe::firstWhere('anno', 5);
        $a = $this->uscita(['dal' => self::VENERDI, 'scadenza' => '2026-12-11', 'inizio' => null, 'fine' => null, 'classi' => [$quinta->id]]);
        $righe = $this->righe();
        $this->assertSame(['uscita'], $righe->where('classe.id', $quinta->id)->pluck('stato')->unique()->values()->all());
        $scoperta = $righe->firstWhere('stato', 'scoperta');
        if ($scoperta) {
            $libero = app(AssenzeDocenti::class)->lezioni(Carbon::parse(self::VENERDI))->first(fn ($o) => $o->ora === $scoperta->ora && $o->cattedra->classe_id === $quinta->id && $o->in_cattedra !== $this->docente('Manzi')->id);
            if ($libero) {
                $this->post('/sostituzioni/ore', ['data' => self::VENERDI, 'ora' => $scoperta->ora, 'cattedra_id' => $scoperta->cattedra_id, 'supplente_id' => $libero->in_cattedra])->assertSessionHasNoErrors();
                $this->assertDatabaseHas('supplenze_orarie', ['supplente_id' => $libero->in_cattedra, 'tipo' => 'liberato']);
            }
        }
        $this->assertNotNull($a->pubblicata_il);
    }

    public function test_stesso_docente_non_assente_due_volte(): void
    {
        [$d, $altro] = Docente::where('attivo', true)->take(2)->get()->all();
        $this->come('segreteria');
        $base = ['docente_id' => $d->id, 'dal' => '2026-12-14', 'al' => '2026-12-16', 'motivo' => 'malattia'];
        $this->post('/supplenze/assenze', $base)->assertSessionHasNoErrors();
        foreach ([[], ['motivo' => 'permesso'], ['dal' => '2026-12-16', 'al' => '2026-12-18'], ['dal' => '2026-12-15', 'al' => '2026-12-15', 'ora_da' => 2]] as $x) {
            $this->post('/supplenze/assenze', $x + $base)->assertSessionHasErrors();
        }
        $this->assertSame(1, AssenzaDocente::where('docente_id', $d->id)->count());
        // Un collega, un altro giorno e ore diverse dello stesso giorno restano possibili.
        $this->post('/supplenze/assenze', ['docente_id' => $altro->id] + $base)->assertSessionHasNoErrors();
        $ore = ['dal' => '2026-12-17', 'al' => '2026-12-17'] + $base;
        $this->post('/supplenze/assenze', $ore + ['ora_da' => 1, 'ora_a' => 2])->assertSessionHasNoErrors();
        $this->post('/supplenze/assenze', $ore + ['ora_da' => 3])->assertSessionHasNoErrors();
        $this->post('/supplenze/assenze', $ore + ['ora_da' => 2, 'ora_a' => 4])->assertSessionHasErrors();
        $this->post('/supplenze/assenze', $ore)->assertSessionHasErrors();
        // Chi ha ceduto un'ora si può ammalare per l'intera giornata, ma non due volte per la stessa ora.
        AssenzaDocente::create(['docente_id' => $d->id, 'dal' => '2026-12-18', 'al' => '2026-12-18', 'ora_da' => 3, 'ora_a' => 3, 'motivo' => 'scambio']);
        $venerdi = ['dal' => '2026-12-18', 'al' => '2026-12-18'] + $base;
        $this->post('/supplenze/assenze', $venerdi + ['ora_da' => 3])->assertSessionHasErrors();
        $this->post('/supplenze/assenze', $venerdi)->assertSessionHasNoErrors();

        // Una richiesta di ferie negli stessi giorni non si può inviare.
        $manzi = $this->docente('Manzi');
        $r = new Richiesta(['autore_id' => $manzi->user_id, 'codice' => 'ferie', 'dal' => '2026-12-15', 'al' => '2026-12-15']);
        $this->assertStringContainsString('risulta già assente', (string) app(AssenzeDocenti::class)->impedimento($r));
        $r->dal = $r->al = '2026-12-21';
        $this->assertNull(app(AssenzeDocenti::class)->impedimento($r));
    }

    public function test_ultima_ora_scoperta_diventa_uscita_anticipata_in_agenda(): void
    {
        $data = Carbon::parse(self::VENERDI);
        $classe = Classe::firstWhere('anno', 5);
        Disposizione::query()->delete();
        $ultima = app(AssenzeDocenti::class)->lezioni($data)->filter(fn ($o) => $o->cattedra->classe_id === $classe->id && ! $o->cattedra->sostegno());
        $ora = $ultima->max('ora');
        foreach ($ultima->where('ora', $ora) as $o) {
            AssenzaDocente::create(['docente_id' => $o->in_cattedra, 'dal' => $data, 'al' => $data, 'ora_da' => $ora, 'ora_a' => $ora, 'motivo' => 'permesso']);
        }
        $this->come('dirigente');
        $this->get('/sostituzioni?data='.self::VENERDI)->assertOk()->assertSee('Conferma e comunica')->assertSee('Uscita anticipata');
        $dati = ['data' => self::VENERDI, 'classe_id' => $classe->id, 'tipo' => 'uscita'];
        $this->post('/sostituzioni/orario-ridotto', ['tipo' => 'entrata'] + $dati)->assertSessionHasErrors();
        $this->post('/sostituzioni/orario-ridotto', $dati)->assertSessionHasNoErrors();
        $v = VariazioneOrario::sole();
        $this->assertSame([$ora, $ora, 'comunicazione'], [$v->ora_da, $v->ora_a, $v->evento->tipo]);
        $this->assertSame(['orario'], $this->righe()->where('classe.id', $classe->id)->where('ora', $ora)->pluck('stato')->unique()->values()->all());
        $this->post('/sostituzioni/orario-ridotto', $dati)->assertSessionHasErrors();
        $this->get('/sostituzioni/stampa/esporre?data='.self::VENERDI)->assertOk();
        $this->get("/registro/{$classe->id}")->assertOk();
        $this->delete("/sostituzioni/orario-ridotto/{$v->id}")->assertSessionHasNoErrors();
        $this->assertDatabaseEmpty('variazioni_orario');
        $this->assertDatabaseMissing('eventi_agenda', ['titolo' => $v->testo]);
    }

    public function test_foglio_del_giorno_per_docenti_e_studenti(): void
    {
        Carbon::setTestNow(self::VENERDI.' 07:30');
        $this->manca('Manzi');
        $riga = $this->righe()->firstWhere('stato', 'scoperta');
        $chi = $this->liberi($riga->ora)->first(fn ($d) => $d->id !== $riga->docente_assente_id);
        $this->post('/sostituzioni/ore', ['data' => self::VENERDI, 'ora' => $riga->ora, 'cattedra_id' => $riga->cattedra_id, 'supplente_id' => $chi->id])->assertSessionHasNoErrors();
        $chiamano = fn (array $attesi) => collect($attesi)->each(function ($stato, $u) {
            $this->come($u);
            $this->assertSame([$stato, $stato], [$this->get('/sostituzioni-del-giorno')->status(), $this->get('/sostituzioni-del-giorno/pdf')->status()], $u);
            $this->assertSame($stato === 200 && $u !== 'dirigente', str_contains(json_encode(VociMenu::per(auth()->user())), 'sostituzioni-del-giorno'), "menu $u");
        });
        // Di partenza lo vede solo la dirigenza.
        $chiamano(['dirigente' => 200, 'docente.italiano' => 403, 'studente1' => 403, 'genitore1' => 403, 'segreteria' => 403]);
        Impostazione::scrivi('sostituzioni_docenti', '1');
        $chiamano(['docente.italiano' => 200, 'studente1' => 403, 'genitore1' => 403]);
        Impostazione::scrivi('sostituzioni_docenti', '0');
        Impostazione::scrivi('sostituzioni_studenti', '1');
        $chiamano(['docente.italiano' => 403, 'studente1' => 200, 'genitore1' => 403, 'segreteria' => 403]);

        $this->come('studente1');
        $r = $this->get('/sostituzioni-del-giorno')->assertSee($chi->nominativo);
        $pdf = view('pdf.sostituzioni', $r->original->getData() + ['a4' => true])->render();
        $this->assertStringContainsString($chi->nominativo, $pdf);
        foreach (['Manzi', 'alattia', 'agamento', 'ccedente', 'Firma per presa'] as $vietato) {
            $r->assertDontSee($vietato);
            $this->assertStringNotContainsString($vietato, $pdf);
        }
        // Niente giorni passati né troppo lontani, e niente pannello della dirigenza.
        foreach (['2026-12-10', '2026-12-19', 'x'] as $d) {
            $this->getJson("/sostituzioni-del-giorno?data=$d")->assertUnprocessable();
        }
        $this->get('/sostituzioni')->assertForbidden();
        $this->get('/sostituzioni/stampa/esporre')->assertForbidden();

        // Il sostegno e i giorni di sciopero restano fuori.
        $q = app(Sostituzioni::class)->del(Carbon::parse(self::VENERDI));
        $this->assertCount(1, $q->pubblico()->righe);
        $q->righe->firstWhere('supplenza', '!=', null)->supplenza->setRelation('cattedra', Cattedra::whereRelation('materia', 'tipo', 'sostegno')->firstOrFail());
        $this->assertCount(0, $q->pubblico()->righe);
        Carbon::setTestNow();
    }

    public function test_solo_la_dirigenza_sceglie_chi_vede_il_foglio(): void
    {
        $this->come('dirigente');
        $this->get('/impostazioni/istituto')->assertOk()->assertSee('Sostituzioni del giorno');
        $dati = ['istituto_nome' => 'Esempio', 'istituto_dirigente' => impostazione('istituto_dirigente')];
        $this->put('/impostazioni/istituto', $dati + ['sostituzioni_docenti' => 1, 'sostituzioni_studenti' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['1', '1'], [impostazione('sostituzioni_docenti'), impostazione('sostituzioni_studenti')]);
        $this->put('/impostazioni/istituto', $dati)->assertSessionHasNoErrors();
        $this->assertSame('0', impostazione('sostituzioni_studenti'));
        $this->come('segreteria');
        $this->put('/impostazioni/istituto', ['sostituzioni_studenti' => 1]);
        $this->assertSame('0', impostazione('sostituzioni_studenti'));
    }
}
