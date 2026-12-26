<?php

namespace Tests\Feature;

use App\Models\Aula;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\Impostazione;
use App\Models\Indisponibilita;
use App\Models\Materia;
use App\Models\OraLezione;
use App\Models\OrarioBozza;
use App\Models\OrarioLezione;
use App\Models\OrarioVersione;
use App\Services\Orario\Generatore;
use App\Services\Orario\Problema;
use Tests\TestCase;

class OrarioTest extends TestCase
{
    private function cattedra(string $sigla, int $anno): Cattedra
    {
        return Cattedra::whereRelation('materia', 'sigla', $sigla)->whereRelation('classe', 'anno', $anno)->firstOrFail();
    }

    private function genera(float $secondi = 4, iterable $fisse = []): OrarioVersione
    {
        return app(Generatore::class)->genera('Prova', $secondi, null, $fisse);
    }

    /** Controlla l'orario riga per riga, senza fidarsi del generatore. */
    private function verifica(OrarioVersione $v): void
    {
        $this->assertSame([], $v->esito['mancanti']);
        $lezioni = $v->lezioni()->with(['cattedra.classe', 'cattedra.docente', 'aulaAssegnata'])->get();
        foreach ($lezioni->groupBy('cattedra_id') as $l) {
            $this->assertCount($l[0]->cattedra->ore_settimanali, $l);
        }
        foreach ($lezioni->groupBy(fn ($l) => "$l->giorno-$l->ora") as $insieme) {
            $this->assertCount($insieme->count(), $insieme->pluck('cattedra.docente_id')->unique(), 'Un docente in due posti');
            foreach ($insieme->whereNotNull('aula_id')->groupBy('aula_id') as $in) {
                $this->assertLessThanOrEqual($in[0]->aulaAssegnata->classi_insieme, $in->pluck('cattedra.classe_id')->unique()->count(), $in[0]->aulaAssegnata->nome);
            }
        }
        foreach ($lezioni->groupBy(fn ($l) => $l->cattedra->classe_id.'-'.$l->giorno) as $giorno) {
            $ore = $giorno->pluck('ora')->unique()->sort()->values()->all();
            $this->assertSame(range(1, count($ore)), $ore, 'Una classe ha un buco');
        }
    }

    public function test_genera_un_orario_completo_che_rispetta_i_vincoli(): void
    {
        $arte = Docente::firstWhere('cognome', 'Donati');
        foreach (range(1, 6) as $o) {
            Indisponibilita::create(['tipo' => 'docente', 'soggetto_id' => $arte->id, 'giorno' => 3, 'ora' => $o]);
        }
        Docente::firstWhere('cognome', 'Pace')->update(['vincoli_orario' => ['giorno_libero' => 2, 'libero_tassativo' => true]]);
        $this->cattedra('MAT', 5)->update(['blocchi' => '2+1+1']);
        $this->assertSame([], array_filter((new Problema)->controlli(), fn ($c) => $c[0] === 'errore'));
        $v = $this->genera();
        $this->verifica($v);
        $di = fn ($cognome) => $v->lezioni()->whereRelation('cattedra.docente', 'cognome', $cognome)->pluck('giorno')->map(fn ($g) => (int) $g);
        $this->assertNotContains(3, $di('Donati'));
        $this->assertNotContains(2, $di('Pace'));
        $mate = $v->lezioni()->where('cattedra_id', $this->cattedra('MAT', 5)->id)->get()->groupBy('giorno');
        $this->assertSame([1, 1, 2], $mate->map->count()->sort()->values()->all());
        $doppia = $mate->first(fn ($g) => $g->count() === 2)->pluck('ora')->sort()->values();
        $this->assertSame(1, $doppia[1] - $doppia[0]);
        // Motoria sempre in palestra, scienze un'ora in laboratorio.
        $this->assertSame([Aula::firstWhere('nome', 'Palestra')->id], $v->lezioni()->whereRelation('cattedra.materia', 'sigla', 'MOT')->distinct()->pluck('aula_id')->all());
        $this->assertSame(3, $v->lezioni()->where('aula_id', Aula::firstWhere('nome', 'Laboratorio di scienze')->id)->count());
    }

    public function test_compresenza_sostegno_gruppi_paralleli_e_ore_bloccate(): void
    {
        $scienze = $this->cattedra('SCI', 3);
        $supplente = Docente::firstWhere('cognome', 'Rizzi');
        $comune = ['classe_id' => $scienze->classe_id, 'classe_concorso_id' => $scienze->classe_concorso_id];
        $itp = Cattedra::create($comune + ['docente_id' => $supplente->id, 'materia_id' => $scienze->materia_id, 'tipo' => 'compresenza', 'ore_settimanali' => 1]);
        $sostegno = Cattedra::create($comune + ['docente_id' => Docente::create(['cognome' => 'Aiuto', 'nome' => 'Leo'])->id, 'materia_id' => $scienze->materia_id, 'tipo' => 'sostegno', 'ore_settimanali' => 6]);
        $motoria = [$this->cattedra('MOT', 1), $this->cattedra('MOT', 3)];
        // Religione di prima e quinta insieme, come per una classe articolata.
        $religione = [$this->cattedra('IRC', 1), $this->cattedra('IRC', 5)];
        $religione[1]->update(['docente_id' => Docente::create(['cognome' => 'Nuovo', 'nome' => 'Ada'])->id]);
        array_map(fn ($c) => $c->update(['gruppo_parallelo' => 'irc']), $religione);
        $fissa = OrarioLezione::where('cattedra_id', $motoria[0]->id)->first();
        $fissa->update(['giorno' => 5, 'ora' => 2, 'bloccata' => true]);
        $v = $this->genera(5, [$fissa]);
        $this->assertSame([], $v->esito['mancanti']);
        $quando = fn ($c) => $v->lezioni()->where('cattedra_id', $c->id)->get()->map(fn ($l) => "$l->giorno-$l->ora")->sort()->values()->all();
        $this->assertContains($quando($itp)[0], $quando($scienze));
        $this->assertSame(Aula::firstWhere('tipo', 'laboratorio')->id, $v->lezioni()->firstWhere('cattedra_id', $itp->id)->aula_id);
        $this->assertCount(6, $quando($sostegno));
        $this->assertSame($quando($religione[0]), $quando($religione[1]));
        $this->assertContains('5-2', $quando($motoria[0]));
        $this->verifica($v);
    }

    public function test_palestra_e_posti_limitano_la_generazione(): void
    {
        $palestra = Aula::firstWhere('tipo', 'palestra');
        $palestra->update(['posti' => 5]);
        $this->assertStringContainsString('nessun locale adatto', implode(' ', array_column((new Problema)->controlli(), 1)));
        $this->come('segreteria');
        $this->post('/orario/genera', ['secondi' => 10])->assertSessionHasErrors();
        $this->assertSame(0, OrarioVersione::count());
        // Quattro classi per due ore in una palestra da una classe disponibile solo cinque ore.
        $palestra->update(['posti' => 60, 'classi_insieme' => 1]);
        for ($g = 1; $g <= 5; $g++) {
            for ($o = 2; $o <= 6; $o++) {
                Indisponibilita::create(['tipo' => 'aula', 'soggetto_id' => $palestra->id, 'giorno' => $g, 'ora' => $o]);
            }
        }
        $this->assertStringContainsString('servono 8 ore ma la capienza è 5', implode(' ', array_column((new Problema)->controlli(), 1)));
        Indisponibilita::where('ora', 2)->delete();
        $this->verifica($this->genera());
    }

    public function test_bozza_scambio_e_pubblicazione(): void
    {
        $this->come('segreteria');
        $prima = OrarioLezione::orderBy('id')->get(['cattedra_id', 'giorno', 'ora'])->toArray();
        $this->post('/orario/copia')->assertRedirect();
        $v = OrarioVersione::latest('id')->first();
        $this->assertSame($prima, OrarioLezione::orderBy('id')->get(['cattedra_id', 'giorno', 'ora'])->toArray());
        $classe = Classe::correnti()->first();
        $this->get("/orario/bozze/{$v->id}?tipo=classe&id={$classe->id}")->assertOk()->assertSee('data-scambio', false);
        // Cerca uno scambio lecito e uno che manda un docente in due classi.
        $l = $v->lezioni()->with('cattedra')->get();
        $mie = $l->filter(fn ($x) => $x->cattedra->classe_id === $classe->id);
        $impegni = $l->map(fn ($x) => "{$x->cattedra->docente_id}-$x->giorno-$x->ora")->flip();
        $lecito = $vietato = null;
        foreach ($mie as $a) {
            foreach ($mie as $b) {
                if ($a->id === $b->id || $a->cattedra->docente_id === $b->cattedra->docente_id) {
                    continue;
                }
                $urto = isset($impegni["{$a->cattedra->docente_id}-$b->giorno-$b->ora"]) || isset($impegni["{$b->cattedra->docente_id}-$a->giorno-$a->ora"]);
                $urto ? $vietato ??= [$a, $b] : $lecito ??= [$a, $b];
            }
        }
        $manda = fn ($c) => $this->post("/orario/bozze/{$v->id}/scambia", ['classe' => $classe->id, 'da' => "{$c[0]->giorno}-{$c[0]->ora}", 'a' => "{$c[1]->giorno}-{$c[1]->ora}"]);
        $manda($vietato)->assertSessionHasErrors();
        $this->assertEquals([$vietato[0]->giorno, $vietato[0]->ora], array_values($vietato[0]->fresh()->only(['giorno', 'ora'])));
        $manda($lecito)->assertSessionHasNoErrors();
        $this->assertEquals([$lecito[1]->giorno, $lecito[1]->ora], array_values($lecito[0]->fresh()->only(['giorno', 'ora'])));
        $this->post("/orario/bozze/{$v->id}/pubblica")->assertRedirect('/orari');
        $this->assertSame(OrarioBozza::count(), OrarioLezione::count());
        $this->assertTrue(OrarioLezione::where(['cattedra_id' => $lecito[0]->cattedra_id, 'giorno' => $lecito[1]->giorno, 'ora' => $lecito[1]->ora])->exists());
        $manda($lecito)->assertStatus(422);
        $this->come('docente.matematica');
        $this->post("/orario/bozze/{$v->id}/pubblica")->assertForbidden();
        $this->get("/orari/stampa/classe?versione={$v->id}")->assertForbidden();
    }

    public function test_consultazione_aperta_ricerca_e_stampe(): void
    {
        $palestra = Aula::firstWhere('tipo', 'palestra');
        $this->get('/orari')->assertOk()->assertDontSee('Gestisci');
        $this->get('/orari?q=palestra')->assertRedirect(route('orari', ['tipo' => 'aula', 'id' => $palestra->id]));
        $this->get('/orari?q=3A')->assertRedirect(route('orari', ['tipo' => 'classe', 'id' => Classe::firstWhere('anno', 3)->id]));
        $this->get('/orari?q=volpi')->assertRedirect();
        $this->get('/orari?q=aula')->assertOk()->assertSee('Aula 1')->assertSee('Aula 2');
        $this->get('/orari?q=zzz')->assertOk()->assertSee('Nessun docente');
        $this->get("/orari?tipo=aula&id={$palestra->id}")->assertOk()->assertSee('Sorrentino');
        foreach (['classe/1', 'docente', 'aula', 'quadro'] as $s) {
            $r = $this->get("/orari/stampa/$s")->assertOk();
            $this->assertStringStartsWith('%PDF', $r->getContent());
        }
        $this->get('/orari/stampa/classe/999')->assertNotFound();
        $this->get('/orario/generatore')->assertRedirect('/login');
        Impostazione::scrivi('orario_pubblico', '0');
        $this->get('/orari')->assertRedirect('/login');
        $this->get('/orari/stampa/classe')->assertRedirect('/login');
        $this->come('genitore1');
        $this->get('/orari')->assertOk()->assertSee(Classe::firstWhere('anno', 1)->nome);
        $this->get('/orario/generatore')->assertForbidden();
    }

    public function test_aule_vincoli_e_suddivisione(): void
    {
        $this->come('segreteria');
        $classe = Classe::firstWhere('anno', 1);
        $this->post('/orario/aule', ['nome' => 'Aula 9', 'tipo' => 'aula', 'posti' => 30, 'classi_insieme' => 1, 'classi' => [$classe->id]])->assertSessionHasNoErrors();
        $this->assertSame('Aula 9', $classe->fresh()->aula->nome);
        $this->post('/orario/aule', ['nome' => 'Aula 9', 'tipo' => 'aula', 'classi_insieme' => 1])->assertSessionHasErrors('nome');
        $this->get('/orario/aule/esporta/csv')->assertOk();
        $d = Docente::firstWhere('cognome', 'Volpi');
        $this->put('/orario/vincoli', ['tipo' => 'docente', 'id' => $d->id, 'celle' => ['1-1' => 'no', '1-2' => 'evita', '1-3' => null], 'giorno_libero' => 5, 'libero_tassativo' => 1, 'max_giorno' => 4])->assertSessionHasNoErrors();
        $this->assertSame(2, Indisponibilita::where('soggetto_id', $d->id)->count());
        $this->assertSame(['giorno_libero' => 5, 'max_giorno' => 4, 'libero_tassativo' => true], $d->fresh()->vincoli_orario);
        $ita = $this->cattedra('ITA', 1);
        $this->put("/orario/attivita/{$classe->id}", ['righe' => [$ita->id => ['blocchi' => '2, 2']]])->assertSessionHasNoErrors();
        $this->assertSame('2+2', $ita->fresh()->blocchi);
        $this->put("/orario/attivita/{$classe->id}", ['righe' => [$ita->id => ['blocchi' => '2+1']]])->assertSessionHasErrors();
    }

    public function test_indirizzi_con_giornate_di_durata_diversa(): void
    {
        OraLezione::query()->delete();
        foreach (range(1, 8) as $o) {
            OraLezione::create(['numero' => $o, 'inizio' => sprintf('%02d:00', 7 + $o), 'fine' => sprintf('%02d:00', 8 + $o)]);
        }
        // Una classe fa 32 ore con due pomeriggi lunghi; le altre non superano la sesta ora.
        $lunga = $this->cattedra('MAT', 3)->classe;
        $ore = (int) $lunga->cattedre()->where('tipo', 'titolare')->whereRelation('materia', 'tipo', '!=', 'civica')->sum('ore_settimanali');
        $prof = Docente::create(['cognome' => 'Officina', 'nome' => 'Pia']);
        $materia = Materia::create(['nome' => 'Laboratori tecnici di prova', 'sigla' => 'LAB']);
        Cattedra::create(['classe_id' => $lunga->id, 'docente_id' => $prof->id, 'materia_id' => $materia->id, 'tipo' => 'titolare', 'ore_settimanali' => 32 - $ore]);
        $prof->update(['vincoli_orario' => ['max_giorno' => 8, 'max_consecutive' => 8]]);
        $this->come('segreteria');
        $this->get("/orario/vincoli?tipo=classe&id={$lunga->id}")->assertOk()->assertSee('Ore di lezione al giorno');
        $this->put('/orario/vincoli', ['tipo' => 'classe', 'id' => $lunga->id, 'ore_giorni' => [1 => 5, 2 => 8, 3 => 6, 4 => 8, 5 => 5]])->assertSessionHasNoErrors();
        Classe::correnti()->whereKeyNot($lunga->id)->get()->each->update(['ore_giorni' => [1 => 6, 2 => 6, 3 => 6, 4 => 6, 5 => 6]]);
        $this->assertSame([], array_filter((new Problema)->controlli(), fn ($c) => $c[0] === 'errore'));
        $v = $this->genera(8);
        $this->verifica($v);
        $conta = fn ($l) => $l->pluck('ora')->unique()->count();
        $perGiorno = $v->lezioni()->with('cattedra')->get()->groupBy(fn ($l) => $l->cattedra->classe_id);
        $this->assertEquals([1 => 5, 2 => 8, 3 => 6, 4 => 8, 5 => 5], $perGiorno[$lunga->id]->groupBy('giorno')->map($conta)->sortKeys()->all());
        $this->assertLessThanOrEqual(6, $v->lezioni()->whereRelation('cattedra', 'classe_id', '!=', $lunga->id)->max('ora'));

        $lunga->update(['ore_giorni' => [1 => 5, 2 => 5, 3 => 5, 4 => 5, 5 => 5]]);
        $this->assertStringContainsString('32 ore da collocare ma solo 25', implode(' ', array_column((new Problema)->controlli(), 1)));
    }
}
