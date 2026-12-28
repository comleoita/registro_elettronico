<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\AssenzaDocente;
use App\Models\Aula;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\DocumentoDidattico;
use App\Models\EventoAgenda;
use App\Models\GruppoClasse;
use App\Models\Indirizzo;
use App\Models\Iscrizione;
use App\Models\Lezione;
use App\Models\Materia;
use App\Models\MateriaArticolata;
use App\Models\Nota;
use App\Models\OrarioLezione;
use App\Models\User;
use App\Services\Articolazione;
use App\Services\Documenti;
use App\Services\Orario\Generatore;
use App\Services\Orario\Problema;
use App\Services\Sostituzioni;
use Database\Seeders\ClasseArticolataSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Preparazione guidata delle classi articolate e uso dei gruppi in orario, note, agenda e documenti. */
class GruppiClasseTest extends TestCase
{
    private function indirizzo(string $codice): int
    {
        return Indirizzo::where('codice', $codice)->value('id');
    }

    private function classe(): Classe
    {
        return Classe::firstWhere('sezione', 'C');
    }

    private function gruppo(string $nome): GruppoClasse
    {
        return $this->classe()->gruppi()->firstWhere('nome', $nome);
    }

    private function cattedra(string $sigla, string $docente, ?string $gruppo = null): Cattedra
    {
        return $this->classe()->cattedre()->whereRelation('materia', 'sigla', $sigla)->whereRelation('docente', 'cognome', $docente)->when($gruppo, fn ($q) => $q->whereRelation('gruppo', 'nome', $gruppo))->firstOrFail();
    }

    private function nuova(array $altri, int $anno = 3): Classe
    {
        $this->come('segreteria');
        $this->post('/classi', ['anno' => $anno, 'sezione' => 'Z', 'ordine' => 'secondo_grado', 'indirizzo_id' => $this->indirizzo('LI-SCI'), 'ore_settimanali' => 30, 'altri_indirizzi' => $altri])->assertSessionHasNoErrors();

        return Classe::firstWhere('sezione', 'Z');
    }

    public function test_dalla_nuova_classe_ai_gruppi_con_la_proposta_dei_quadri(): void
    {
        $classe = $this->nuova([$this->indirizzo('LI-SCA'), '']);
        $this->assertSame(['Scientifico', 'Scienze applicate'], $classe->gruppi->pluck('nome')->all());
        $quadro = $classe->quadroArticolato();
        $this->assertEqualsCanonicalizing(['Lingua e cultura latina', 'Filosofia', 'Scienze naturali', 'Informatica'], $quadro->where('insieme', false)->pluck('materia')->all());
        $this->assertFalse($quadro['Informatica']->inTutti);
        $posti = app(Articolazione::class)->posti($classe);
        $this->assertSame(21, $posti->whereNull('gruppo')->sum('scoperte'));
        $this->assertSame([9, 9], $classe->gruppi->map(fn ($g) => $posti->filter(fn ($p) => $p->gruppo?->is($g))->sum('scoperte'))->all());
        $this->get("/classi/{$classe->id}/gruppi")->assertOk()->assertSee('39 ore senza docente')->assertSee('Classe di concorso ammessa');
        $this->get("/classi/{$classe->id}")->assertOk()->assertSee('Posti senza docente')->assertSee('Gruppi e materie');
        // Senza altri indirizzi la classe resta normale; due volte lo stesso non ha senso.
        $this->post('/classi', ['anno' => 3, 'sezione' => 'Y', 'ordine' => 'secondo_grado', 'indirizzo_id' => $this->indirizzo('LI-SCI'), 'ore_settimanali' => 30, 'altri_indirizzi' => ['', '']])->assertSessionHasNoErrors();
        $this->assertFalse(Classe::firstWhere('sezione', 'Y')->articolata());
        $this->post('/classi', ['anno' => 3, 'sezione' => 'X', 'ordine' => 'secondo_grado', 'indirizzo_id' => $this->indirizzo('LI-SCI'), 'ore_settimanali' => 30, 'altri_indirizzi' => [$this->indirizzo('LI-SCI')]])->assertSessionHasErrors();
        $this->assertNull(Classe::firstWhere('sezione', 'X'));
    }

    public function test_una_classe_esistente_diventa_articolata(): void
    {
        $classe = Classe::firstWhere(['anno' => 3, 'sezione' => 'A']);
        $url = "/classi/{$classe->id}/gruppi";
        $dati = ['indirizzi' => [$this->indirizzo('LI-SCI'), $this->indirizzo('LI-SCA')]];
        $this->come('docente.lettere');
        $this->post("$url/articola", $dati)->assertForbidden();
        $this->put("$url/materia", ['materia' => 'Storia', 'insieme' => 0])->assertForbidden();
        $this->post("$url/cattedre", ['posti' => ['1-0' => 1]])->assertForbidden();
        $this->come('segreteria');
        $this->get("/classi/{$classe->id}")->assertSee('Rendi articolata');
        $this->get($url)->assertOk()->assertSee('Quali indirizzi ci sono nella classe?');
        $this->post("$url/articola", ['indirizzi' => [$this->indirizzo('LI-SCI')]])->assertSessionHasErrors();
        $this->post("$url/articola", $dati)->assertSessionHasNoErrors();
        $classe = $classe->fresh();
        $this->assertCount(2, $classe->gruppi);
        // La cattedra di una materia ora separata va passata al gruppo giusto con un clic.
        $fuori = app(Articolazione::class)->fuori($classe)->first(fn ($f) => ! $f->cattedra->gruppo_id);
        $this->assertNotNull($fuori);
        $this->get($url)->assertOk()->assertSee('ma la materia è separata');
        $gruppo = $fuori->gruppi->first();
        $this->put("/cattedre/{$fuori->cattedra->id}/gruppo", ['gruppo_id' => $gruppo->id])->assertSessionHasNoErrors();
        $this->assertSame($gruppo->id, $fuori->cattedra->fresh()->gruppo_id);
        $this->put("/cattedre/{$fuori->cattedra->id}/gruppo", ['gruppo_id' => $this->gruppo('Scientifico')->id])->assertSessionHasErrors();
        // Tutti gli studenti in un gruppo, poi uno spostato e i mancanti sistemati insieme.
        [$sci, $sca] = $classe->gruppi->all();
        $this->put("$url/studenti", ['mancanti' => $sci->id])->assertSessionHasNoErrors();
        $ids = $classe->alunniIl()->pluck('id');
        $this->assertSame($ids->count(), Iscrizione::where('gruppo_id', $sci->id)->count());
        $this->put("$url/studenti", ['gruppi' => [$ids[0] => null, $ids[1] => $sci->id], 'mancanti' => $sca->id]);
        $this->assertSame([$sca->id, $sci->id], [Alunno::find($ids[0])->gruppo->id, Alunno::find($ids[1])->gruppo->id]);
    }

    public function test_la_scelta_insieme_o_separata_resta_salvata(): void
    {
        $classe = $this->classe();
        $url = "/classi/{$classe->id}/gruppi";
        $this->come('segreteria');
        $this->put("$url/materia", ['materia' => 'Storia', 'insieme' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($classe->fresh()->quadroArticolato()['Storia']->insieme);
        $this->assertTrue(app(Articolazione::class)->fuori($classe->fresh())->contains(fn ($f) => $f->cattedra->materia->sigla === 'STO'));
        $this->get($url)->assertOk()->assertSee('scelta della scuola');
        // Tornando alla proposta non resta nessuna scelta.
        $this->put("$url/materia", ['materia' => 'Storia', 'insieme' => 1]);
        $this->assertSame(0, MateriaArticolata::count());
        // Una materia con ore diverse messa insieme: le ore comuni sono quelle di chi ne ha meno.
        $this->put("$url/materia", ['materia' => 'Scienze naturali', 'insieme' => 1])->assertSessionHasNoErrors();
        $classe = $classe->fresh();
        $this->assertSame(3, $classe->quadroComune()->firstWhere('materia', 'Scienze naturali')->oreProposte(3));
        $ore = app(Articolazione::class)->posti($classe)->where('materia', 'Scienze naturali');
        $this->assertSame([[null, 3], ['Scienze applicate', 2]], $ore->map(fn ($p) => [$p->gruppo?->nome, $p->ore])->values()->all());
        $this->put("$url/materia", ['materia' => 'Informatica', 'insieme' => 1])->assertStatus(422);
    }

    public function test_cattedre_dai_posti_scoperti(): void
    {
        $classe = $this->nuova([$this->indirizzo('LI-SCA')]);
        $url = "/classi/{$classe->id}/gruppi/cattedre";
        [$sci, $sca] = $classe->gruppi->all();
        $m = Materia::pluck('id', 'sigla');
        $lettere = Docente::firstWhere('cognome', 'Grassi');
        $filosofia = $this->classe()->cattedre()->whereRelation('materia', 'sigla', 'FIL')->first()->docente;
        $this->post($url, ['posti' => ["{$m['ITA']}-0" => '']])->assertSessionHasErrors();
        $this->post($url, ['posti' => ["{$m['ITA']}-0" => $lettere->id, "{$m['LAT']}-{$sci->id}" => $lettere->id, "{$m['FIL']}-{$sci->id}" => $filosofia->id, "{$m['FIL']}-{$sca->id}" => $filosofia->id]])->assertSessionHasNoErrors();
        $fatte = $classe->cattedre()->with('materia')->get()->reject->civica()->map(fn ($c) => [$c->materia->sigla, $c->gruppo_id, $c->ore_settimanali])->values()->all();
        $this->assertEqualsCanonicalizing([['ITA', null, 4], ['LAT', $sci->id, 3], ['FIL', $sci->id, 3], ['FIL', $sca->id, 2]], $fatte);
        $posti = app(Articolazione::class)->posti($classe->fresh());
        $this->assertSame(39 - 12, $posti->sum('scoperte'));
        // Ripetere l'invio non aggiunge ore.
        $this->post($url, ['posti' => ["{$m['ITA']}-0" => $lettere->id]])->assertSessionHasErrors();
        $this->assertSame(4, (int) $classe->cattedre()->where('materia_id', $m['ITA'])->sum('ore_settimanali'));
        // Dalla pagina delle cattedre valgono le stesse scelte.
        $dati = ['docente_id' => $filosofia->id, 'tipo' => 'titolare', 'ore_settimanali' => 2];
        $this->post('/cattedre', $dati + ['materia_id' => $m['STO'], 'classi' => ["g{$sci->id}"]])->assertSessionHasErrors('materia_id');
        $this->post('/cattedre', $dati + ['materia_id' => $m['SCI'], 'classi' => [$classe->id]])->assertSessionHasErrors('materia_id');
        $this->get('/cattedre?classe=g'.$sca->id)->assertOk()->assertViewHas('cattedre', fn ($c) => $c->reject->civica()->count() === 2);
    }

    public function test_orario_manuale_senza_sovrapposizioni_fra_classe_e_gruppi(): void
    {
        $classe = $this->classe();
        $this->come('segreteria');
        $lat = $this->cattedra('LAT', 'Grassi');
        $fil = $this->cattedra('FIL', $this->filosofo(), 'Scienze applicate');
        OrarioLezione::whereIn('cattedra_id', $classe->cattedre()->pluck('id'))->where('giorno', 1)->delete();
        $aule = Aula::whereIn('nome', ['Aula 4', 'Aula 5'])->pluck('id', 'nome');
        $metti = fn (Cattedra $c, int $ora, ?int $aula = null) => $this->post("/orario/manuale/{$classe->id}", ['cattedra_id' => $c->id, 'giorno' => 1, 'ora' => $ora, 'aula_id' => $aula]);
        $metti($lat, 6, $aule['Aula 4'])->assertSessionHasNoErrors();
        $metti($fil, 6, $aule['Aula 4'])->assertSessionHasErrors();
        $metti($fil, 6, $aule['Aula 5'])->assertSessionHasNoErrors();
        // Una materia comune non entra dove un gruppo ha già lezione, né due materie dello stesso gruppo.
        $metti($this->cattedra('MAT', 'Zanetti'), 6)->assertSessionHasErrors();
        $metti($this->cattedra('INF', 'Conte'), 6)->assertSessionHasErrors();
        // Il docente dei due gruppi non può essere in entrambi.
        $metti($this->cattedra('FIL', $this->filosofo(), 'Scientifico'), 6)->assertSessionHasErrors();
        // La capienza si confronta con il gruppo, non con la classe.
        Aula::whereKey($aule['Aula 5'])->update(['posti' => 4]);
        $this->assertStringNotContainsString('Attenzione', $metti($this->cattedra('INF', 'Conte'), 5, $aule['Aula 5'])->getSession()->get('ok'));
        $this->assertStringContainsString('4 posti per 8 studenti', $metti($this->cattedra('ITA', 'Grassi'), 4, $aule['Aula 5'])->getSession()->get('ok'));
        $this->get("/orario/manuale/{$classe->id}")->assertOk();
    }

    private function filosofo(): string
    {
        return $this->classe()->cattedre()->whereRelation('materia', 'sigla', 'FIL')->first()->docente->cognome;
    }

    public function test_ogni_studente_consulta_l_orario_del_proprio_gruppo(): void
    {
        $classe = $this->classe();
        $sigle = fn ($r) => $r->assertOk()->viewData('lezioni')->pluck('cattedra.materia.sigla')->unique();
        $this->come('studente37');
        $mie = $sigle($this->get('/orari'));
        $this->assertTrue($mie->contains('LAT') && $mie->contains('ITA') && ! $mie->contains('INF'));
        $this->come('genitore41');
        $mie = $sigle($this->get("/orari?tipo=classe&id={$classe->id}"));
        $this->assertTrue($mie->contains('INF') && ! $mie->contains('LAT'));
        $tutte = $sigle($this->get("/orari?tipo=classe&id={$classe->id}&gruppo=0"));
        $this->assertTrue($tutte->contains('INF') && $tutte->contains('LAT'));
        $g = $this->gruppo('Scientifico')->id;
        $this->get("/orari?tipo=classe&id={$classe->id}&gruppo=$g")->assertSee("orari/stampa/classe/{$classe->id}?gruppo=$g", false);
        $this->get("/orari/stampa/classe/{$classe->id}?gruppo=$g")->assertOk()->assertHeader('content-disposition', 'attachment; filename=orario-3a-c-scientifico.pdf');
        $this->come('dirigente');
        $this->assertCount(2, $this->get("/orari?tipo=classe&id={$classe->id}")->viewData('gruppi'));
        $this->get('/orari/stampa/quadro')->assertOk();
    }

    public function test_note_e_comunicazioni_al_solo_gruppo(): void
    {
        $classe = $this->classe();
        $nota = ['data' => '2026-12-10', 'tipo' => array_key_first(config('registro.tipi_nota'))];
        $this->come('docente.biologia');
        $this->post("/registro/{$classe->id}/note", $nota + ['testo' => 'Laboratorio lasciato in disordine'])->assertSessionHasNoErrors();
        $this->assertSame($this->gruppo('Scienze applicate')->id, Nota::latest('id')->first()->gruppo_id);
        $this->post("/registro/{$classe->id}/note", $nota + ['testo' => 'X', 'gruppo_id' => $this->gruppo('Scientifico')->id])->assertForbidden();
        $this->come('docente.fisica');
        $this->get("/registro/{$classe->id}?data=2026-12-10")->assertOk()->assertSee('Gruppo Scienze applicate')->assertSee('Senza studenti scelti, riguarda');
        $this->post("/registro/{$classe->id}/note", $nota + ['testo' => 'Nota per tutti'])->assertSessionHasNoErrors();
        $this->assertNull(Nota::latest('id')->first()->gruppo_id);
        $s = $this->gruppo('Scientifico');
        $this->post('/agenda', ['tipo' => 'comunicazione', 'data' => '2026-12-15', 'titolo' => 'Uscita del gruppo', 'classi' => ["g{$s->id}"]])->assertSessionHasNoErrors();
        $this->assertSame([$classe->id, $s->id], array_values(EventoAgenda::firstWhere('titolo', 'Uscita del gruppo')->only(['classe_id', 'gruppo_id'])));
        // Scegliere la classe e un suo gruppo non raddoppia la comunicazione.
        $this->post('/agenda', ['tipo' => 'comunicazione', 'data' => '2026-12-15', 'titolo' => 'A tutti', 'classi' => [$classe->id, "g{$s->id}"]]);
        $this->assertSame(1, EventoAgenda::where('titolo', 'A tutti')->count());
        $this->get('/agenda')->assertOk()->assertSee('3ª C Scientifico');
        $this->come('genitore37');
        $this->get('/famiglia/37/note')->assertOk()->assertSee('Nota per tutti')->assertDontSee('disordine');
        $this->get('/famiglia/37/agenda')->assertSee('Uscita del gruppo');
        $this->come('genitore41');
        $this->get('/famiglia/41/note')->assertOk()->assertSee('Nota per tutti')->assertSee('disordine');
        $this->get('/famiglia/41/agenda')->assertDontSee('Uscita del gruppo');
    }

    public function test_programma_e_argomenti_del_solo_gruppo(): void
    {
        $classe = $this->classe();
        $sci = $this->cattedra('SCI', 'Lupi');
        $altra = $this->cattedra('SCI', 'Pace');
        Lezione::where('classe_id', $classe->id)->where('materia_id', $sci->materia_id)->delete();
        foreach ([[$sci, 'Genetica'], [$altra, 'Chimica organica']] as [$c, $t]) {
            Lezione::create(['classe_id' => $classe->id, 'docente_id' => $c->docente_id, 'materia_id' => $c->materia_id, 'gruppo_id' => $c->gruppo_id, 'data' => '2026-12-09', 'ora' => 3, 'tipo' => 'ordinaria', 'argomento' => $t]);
        }
        $d = app(Documenti::class)->crea('programma_svolto', $classe, $sci, $sci->docente->user_id);
        $this->assertStringContainsString('Genetica', $d->testo);
        $this->assertStringNotContainsString('Chimica organica', $d->testo);
        $this->assertStringNotContainsString('Chimica organica', (string) app(Documenti::class)->argomenti($classe, $sci->materia_id));
        $this->assertInstanceOf(DocumentoDidattico::class, $d);
        $this->come('dirigente');
        $g = $sci->gruppo_id;
        $this->get("/registro/{$classe->id}/argomenti?gruppo=$g&materia={$sci->materia_id}")->assertOk()->assertSee('Genetica')->assertDontSee('Chimica organica');
        $this->get("/voti/classe/{$classe->id}")->assertOk()->assertSee('una materia che lo studente non segue');
        $this->get("/studenti/esporta/pdf?classe={$classe->id}")->assertOk();
    }

    public function test_il_gruppo_piu_numeroso_resta_nell_aula_della_classe(): void
    {
        $classe = Classe::firstWhere(['anno' => 3, 'sezione' => 'C']);
        [$sci, $app] = [$classe->gruppi->firstWhere('nome', 'Scientifico'), $classe->gruppi->firstWhere('nome', 'Scienze applicate')];
        // Aula del gruppo indicato e dell'altro nelle ore in cui la classe si divide e nessuno è in laboratorio.
        $aule = function (GruppoClasse $g) {
            $p = new Problema;
            $prime = [];
            foreach ($p->attivita as $a) {
                $gruppi = array_map(fn ($k) => $p->cattedre[$k]->gruppo_id, $a['cattedre']);
                if ($a['classi'] === [$g->classe_id] && count(array_filter($gruppi)) === 2 && collect($a['stanze'])->every(fn ($s) => $p->aule[$s['candidate'][0]]->tipo === 'aula')) {
                    $prime[] = $a['stanze'][array_search($g->id, $gruppi, true)]['candidate'][0];
                }
            }

            return array_values(array_unique($prime));
        };
        $sposta = fn (GruppoClasse $da, GruppoClasse $a) => $da->iscrizioni()->first()->update(['gruppo_id' => $a->id]);
        $sposta($sci, $app);
        $this->assertSame([$classe->aula_id], $aule($app));
        $this->assertNotContains($classe->aula_id, $aule($sci));
        $sposta($app, $sci);
        $sposta($app, $sci);
        $this->assertSame([$classe->aula_id], $aule($sci));

        // La scuola sceglie l'aula del gruppo che si sposta.
        $scelta = Aula::create(['nome' => 'Zeta', 'tipo' => 'aula', 'posti' => 30, 'classi_insieme' => 1]);
        $dati = ['nome' => $app->nome, 'indirizzo_id' => $app->indirizzo_id];
        $this->come('segreteria');
        $this->put("/gruppi/{$app->id}", $dati + ['aula_id' => $classe->aula_id])->assertSessionHasErrors('aula_id');
        $this->put("/gruppi/{$app->id}", $dati + ['aula_id' => $scelta->id])->assertSessionHasNoErrors();
        $this->get(route('gruppi.index', $classe))->assertOk()->assertSee('Aula quando la classe si divide');
        $this->assertSame([$scelta->id], $aule($app->fresh()));
        $v = app(Generatore::class)->genera('Prova', 8);
        $this->assertSame([], $v->esito['mancanti']);
        $this->assertTrue($v->lezioni()->where('aula_id', $scelta->id)->exists());
    }

    public function test_l_ora_di_un_solo_gruppo_va_a_fine_giornata(): void
    {
        $inf = $this->cattedra('INF', 'Conte');
        $inf->update(['ore_settimanali' => 1]);
        $this->assertNotEmpty(array_filter((new Problema)->attivita, fn ($a) => isset($a['fondo'])));
        $v = app(Generatore::class)->genera('Prova', 8);
        $this->assertSame([], $v->esito['mancanti']);
        $righe = $v->lezioni()->with('cattedra.materia')->get()->filter(fn ($l) => $l->cattedra->classe_id === $inf->classe_id && ! $l->cattedra->sostegno());
        $sole = $righe->groupBy(fn ($l) => "$l->giorno-$l->ora")->filter(fn ($c) => $c->pluck('cattedra.gruppo_id')->unique()->count() === 1 && $c[0]->cattedra->gruppo_id);
        $this->assertCount(1, $sole);
        $l = $sole->first()[0];
        $this->assertSame($righe->where('giorno', $l->giorno)->max('ora'), $l->ora);
    }

    public function test_seeder_ripetibile_che_aggiunge_solo_dati_nuovi(): void
    {
        $impronta = fn () => collect(['alunni', 'docenti', 'classi', 'cattedre', 'orario', 'iscrizioni', 'voti', 'lezioni', 'aule', 'users'])->mapWithKeys(fn ($t) => [$t => DB::table($t)->orderBy('id')->get()]);
        $prima = $impronta();
        $this->seed(ClasseArticolataSeeder::class);
        $dopo = $impronta();
        foreach ($prima as $t => $righe) {
            $this->assertEquals($righe->all(), $dopo[$t]->whereIn('id', $righe->pluck('id'))->values()->all(), "La tabella $t è cambiata");
        }
        $this->seed(ClasseArticolataSeeder::class);
        $this->assertEquals($dopo, $impronta());
        $classe = Classe::latest('id')->first();
        $this->assertSame([24, 13, 11], [$classe->alunniIl()->count(), ...$classe->gruppi->map(fn ($g) => $g->iscrizioni()->count())->all()]);
        $this->assertSame(0, app(Articolazione::class)->posti($classe)->sum('scoperte'));
        $this->assertTrue(app(Articolazione::class)->fuori($classe)->isEmpty());
        $this->assertTrue(User::where('username', 'irene.albanese')->exists());
        // Nessun docente in due posti e nessun locale oltre la capienza.
        $orario = OrarioLezione::correnti()->with(['cattedra', 'aulaAssegnata'])->get();
        foreach ($orario->groupBy(fn ($o) => "$o->giorno-$o->ora") as $ora) {
            $nuove = $ora->where('cattedra.classe_id', $classe->id);
            $this->assertSame($nuove->count(), $nuove->pluck('cattedra.docente_id')->unique()->count());
            foreach ($nuove->whereNotNull('aula_id') as $o) {
                $this->assertLessThanOrEqual($o->aulaAssegnata->classi_insieme, $ora->where('aula_id', $o->aula_id)->unique(fn ($x) => $x->cattedra->classe_id.'-'.$x->cattedra->gruppo_id)->count());
            }
        }
        $this->assertSame([], array_filter((new Problema)->controlli(), fn ($c) => $c[0] === 'errore'));
        $this->come('dirigente');
        $this->get("/classi/{$classe->id}/gruppi")->assertOk()->assertSee('Cattedre complete')->assertSee('Studenti assegnati');
    }

    public function test_sostituzione_di_un_solo_gruppo(): void
    {
        $classe = $this->classe();
        $separata = $classe->cattedre()->whereNotNull('gruppo_id')->get()->reject->sostegno()->first(fn ($c) => OrarioLezione::where('cattedra_id', $c->id)->where('giorno', 4)->exists())
            ?? tap($classe->cattedre()->whereNotNull('gruppo_id')->firstOrFail(), fn ($c) => OrarioLezione::where('cattedra_id', $c->id)->firstOrFail()->update(['giorno' => 4, 'ora' => 6]));
        $ora = OrarioLezione::where('cattedra_id', $separata->id)->where('giorno', 4)->value('ora');
        AssenzaDocente::create(['docente_id' => $separata->docente_id, 'dal' => '2026-12-10', 'al' => '2026-12-10', 'motivo' => 'malattia']);
        $q = app(Sostituzioni::class)->del(today());
        $riga = $q->righe->first(fn ($r) => $r->cattedra_id === $separata->id);
        $this->assertSame([$separata->classe_gruppo, 'scoperta', $ora], [$riga->nome, $riga->stato, $riga->ora]);

        $u = Docente::whereNotNull('user_id')->where('attivo', true)->whereDoesntHave('cattedre', fn ($c) => $c->where('classe_id', $classe->id))
            ->whereNotIn('id', OrarioLezione::with('cattedra')->where('giorno', 4)->where('ora', $ora)->get()->pluck('cattedra.docente_id'))->firstOrFail()->user;
        $this->assertNull($q->assegna(['ora' => $ora, 'cattedra_id' => $separata->id, 'supplente_id' => $u->docente->id]));
        $visti = $u->fresh()->alunniVisibili($classe)->pluck('id')->sort()->values()->all();
        $this->assertSame($separata->alunniIl(today())->pluck('id')->sort()->values()->all(), $visti);
        $this->assertLessThan($classe->alunniIl(today())->count(), count($visti));
        $this->come('dirigente');
        $this->get('/sostituzioni?data=2026-12-10')->assertOk()->assertSee($separata->classe_gruppo);
    }
}
