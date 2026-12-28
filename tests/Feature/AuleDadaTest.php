<?php

namespace Tests\Feature;

use App\Models\Aula;
use App\Models\Aule\Ambiente;
use App\Models\Aule\Edificio;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Impostazione;
use App\Models\Indisponibilita;
use App\Models\Materia;
use App\Services\Aule\Ambienti;
use App\Services\Aule\Disposizione;
use App\Services\Orario\Generatore;
use App\Services\Orario\Problema;
use App\Services\Orario\Risolutore;
use App\Services\Orario\Stanze;
use Tests\SenzaDisegno;
use Tests\TestCase;

class AuleDadaTest extends TestCase
{
    use SenzaDisegno;

    protected function setUp(): void
    {
        parent::setUp();
        $this->togliDisegno();
    }

    /** Materia insegnata in più classi, senza laboratori né gruppi paralleli. */
    private function materia(): Materia
    {
        $laboratori = Aula::with('materie')->get()->flatMap->materie->pluck('id');

        return Cattedra::whereIn('classe_id', Classe::correnti()->reorder()->select('id'))->where('tipo', 'titolare')->whereNull('gruppo_id')->whereNull('gruppo_parallelo')->whereNotIn('materia_id', $laboratori)->with('materia')->get()
            ->filter(fn ($c) => $c->materia->tipo === 'ordinaria')->groupBy('materia_id')->sortByDesc(fn ($g) => $g->pluck('classe_id')->unique()->count() * 100 + $g->sum('ore_settimanali'))->first()[0]->materia;
    }

    private function aula(string $nome, array $altro = []): Aula
    {
        return Aula::create($altro + ['nome' => $nome, 'tipo' => 'aula', 'classi_insieme' => 1, 'posti' => 30]);
    }

    private function dedica(Aula $a, Materia $m, array $chi = ['*'], bool $ripiego = false): void
    {
        Ambiente::create(['aula_id' => $a->id, 'materia_id' => $m->id, 'chi' => $chi]);
        Impostazione::scrivi('dada_attiva', '1');
        Impostazione::scrivi('dada_ripiego', $ripiego ? '1' : '0');
    }

    public function test_senza_dada_i_dati_dell_orario_non_cambiano(): void
    {
        $prima = [($p = new Problema)->dati(1), $p->impronta(), $p->controlli()];
        $a = $this->aula('Aula dedicata');
        $con = [($p = new Problema)->dati(1)['attivita'], $p->impronta()];
        $this->dedica($a, $this->materia());
        $this->assertNotSame($con[1], (new Problema)->impronta());
        Impostazione::scrivi('dada_attiva', '0');
        $this->assertSame($con, [($p = new Problema)->dati(1)['attivita'], $p->impronta()]);
        $a->delete();
        $this->assertSame($prima, [($p = new Problema)->dati(1), $p->impronta(), $p->controlli()]);
    }

    public function test_l_orario_usa_le_aule_della_materia_senza_sovrapposizioni(): void
    {
        $m = $this->materia();
        $aule = [$this->aula('Mat 1'), $this->aula('Mat 2')];
        foreach ($aule as $a) {
            $this->dedica($a, $m);
        }
        $this->assertSame([], array_filter((new Problema)->controlli(), fn ($c) => $c[0] === 'errore'));
        $v = app(Generatore::class)->genera('Prova', 25);
        $this->assertSame([], $v->esito['mancanti']);
        $this->assertSame(0, $v->esito['dada']['ripiego']);
        $ids = array_column($aule, 'id');
        $lezioni = $v->lezioni()->with('cattedra')->get();
        $sue = $lezioni->filter(fn ($l) => $l->cattedra->materia_id === $m->id && $l->cattedra->tipo === 'titolare');
        $this->assertNotEmpty($sue);
        $sue->each(fn ($l) => $this->assertContains($l->aula_id, $ids));
        $lezioni->whereIn('aula_id', $ids)->groupBy(fn ($l) => "$l->aula_id-$l->giorno-$l->ora")->each(fn ($g) => $this->assertCount(1, $g->pluck('cattedra.classe_id')->unique()));
        // Le altre materie restano nell'aula della classe.
        $this->assertTrue($lezioni->contains(fn ($l) => $l->aula_id === $l->cattedra->classe->aula_id));
        $this->come('segreteria');
        $this->get(route('orario.versione', $v))->assertOk()->assertSee('Mat 1')->assertSee('Aule per materia');
        app(Generatore::class)->pubblica($v);
        $this->get(route('orari'))->assertOk();
    }

    public function test_solo_certi_anni_o_certe_classi(): void
    {
        $m = $this->materia();
        $a = $this->aula('Mat 1');
        $this->dedica($a, $m, ['a1']);
        $p = new Problema;
        foreach ($p->attivita as $x) {
            foreach ($x['cattedre'] as $n => $k) {
                $c = $p->cattedre[$k];
                if ($c->materia_id === $m->id && $c->tipo === 'titolare') {
                    $this->assertSame($c->classe->anno === 1 ? [$a->id] : [$c->classe->aula_id], $x['stanze'][$n]['candidate']);
                }
            }
        }
        // Un'aula dell'altro plesso non si usa.
        $a->update(['sede' => 'Sud']);
        Classe::correnti()->get()->each->update(['sede' => 'Nord']);
        $this->assertSame([], (new Ambienti)->per($m->id, Classe::correnti()->where('anno', 1)->first()));
    }

    public function test_il_controllo_iniziale_dice_se_le_aule_bastano(): void
    {
        $m = $this->materia();
        $a = $this->aula('Mat 1');
        $this->dedica($a, $m);
        $ore = (new Problema)->caricoAmbienti()[0]['ore'];
        $this->assertGreaterThan(3, $ore);
        // L'aula è libera solo tre ore a settimana.
        $p = new Problema;
        foreach ($p->giorni as $g) {
            foreach ($p->ore as $o) {
                if ($g > 1 || $o > 3) {
                    Indisponibilita::create(['tipo' => 'aula', 'soggetto_id' => $a->id, 'giorno' => $g, 'ora' => $o, 'livello' => 'no']);
                }
            }
        }
        $trova = fn () => collect((new Problema)->controlli())->first(fn ($c) => str_contains($c[1], "servono $ore ore in Mat 1"));
        $this->assertSame('errore', $trova()[0]);
        Impostazione::scrivi('dada_ripiego', '1');
        $this->assertSame('avviso', $trova()[0]);
        $v = app(Generatore::class)->genera('Prova', 25);
        $this->assertSame([], $v->esito['mancanti']);
        $this->assertGreaterThanOrEqual($ore - 3, $v->esito['dada']['ripiego']);
        // Troppo piccola per tutte.
        Impostazione::scrivi('dada_ripiego', '0');
        $a->update(['posti' => 1]);
        $this->assertTrue(collect((new Problema)->controlli())->contains(fn ($c) => $c[0] === 'errore' && str_contains($c[1], 'troppo piccole')));
    }

    public function test_con_il_disegno_si_cammina_meno(): void
    {
        $e = Edificio::create(['nome' => 'Prova']);
        $piani = [$e->piani()->create(['nome' => 'Terra', 'livello' => 0]), $e->piani()->create(['nome' => 'Primo', 'livello' => 1])];
        $x = 0;
        $disegna = function (Aula $a, int $l) use ($piani, &$x) {
            $piani[$l]->spazi()->create(['tipo' => 'aula', 'aula_id' => $a->id, 'punti' => [[$x, 0], [$x + 8, 0], [$x + 8, 6], [$x, 6]]]);
            $x += 8;
        };
        Aula::all()->each(fn ($a) => $disegna($a, 0));
        $m = $this->materia();
        // La prima dell'elenco è lontana: senza riordino si userebbe sempre quella.
        foreach (['Lontana' => 1, 'Vicina' => 0] as $nome => $l) {
            $this->dedica($a = $this->aula($nome), $m);
            $disegna($a, $l);
        }
        $p = new Problema;
        $dati = $p->dati(1);
        $r = (new Risolutore($dati))->risolvi(20, 5);
        $this->assertSame([], $r['mancanti']);
        $prima = (new Stanze($p))->riordina($r['posti'], $r['stanze'], $dati['aulaNo'], 0);
        $dopo = (new Stanze($p))->riordina($r['posti'], $r['stanze'], $dati['aulaNo']);
        $this->assertLessThan($prima['metri'], $dopo['metri']);
        $occupate = [];
        foreach ($p->attivita as $i => $y) {
            foreach ($dopo['stanze'][$i] as $aula) {
                for ($s = $r['posti'][$i]; $aula && $s < $r['posti'][$i] + $y['durata']; $s++) {
                    $occupate["$aula-$s"][$i] = true;
                }
            }
        }
        foreach ($occupate as $k => $chi) {
            $this->assertLessThanOrEqual(Aula::find((int) $k)->classi_insieme, count($chi), $k);
        }
    }

    public function test_pagina_permessi_e_disposizione(): void
    {
        $m = $this->materia();
        $a = $this->aula('Mat 1');
        $classe = Classe::correnti()->first();
        $classe->update(['aula_id' => $a->id]);
        $this->come('segreteria');
        $this->get(route('aule.dada'))->assertOk();
        $dati = ['aule' => [$a->id], 'materie' => [$m->id], 'chi' => ['a1']];
        $this->post(route('aule.dada.salva'), $dati)->assertSessionHasErrors('aule');
        $this->post(route('aule.dada.salva'), ['chi' => ['boh']] + $dati)->assertSessionHasErrors();
        $this->post(route('aule.dada.salva'), $dati + ['libera' => 1])->assertSessionHasNoErrors();
        $this->assertNull($classe->refresh()->aula_id);
        $this->put(route('aule.dada.attiva'), ['attiva' => 1])->assertRedirect();
        $this->get(route('aule.dada'))->assertOk()->assertSee('Le aule bastano?')->assertSee($m->nome);
        $this->assertFalse((new Disposizione)->aule()->has($a->id));
        $this->assertTrue((new Disposizione)->classi()->has($classe->id));
        // Una classe con tutte le materie nelle aule dedicate non ha bisogno di un'aula fissa.
        foreach (Cattedra::where('classe_id', $classe->id)->pluck('materia_id')->unique() as $id) {
            Ambiente::updateOrCreate(['aula_id' => $a->id, 'materia_id' => $id], ['chi' => ['a1']]);
        }
        $d = new Disposizione;
        $this->assertTrue($d->itineranti()->has($classe->id));
        $this->assertFalse($d->classi()->has($classe->id));
        $this->get(route('aule.disposizione'))->assertOk()->assertSee('quindi qui non compaiono');
        $this->get(route('aule.stampe.elenco'))->assertOk();
        $this->delete(route('aule.dada.elimina', $a))->assertRedirect();
        $this->assertSame(0, Ambiente::count());
        $this->come('docente.italiano');
        $this->get(route('aule.dada'))->assertForbidden();
        $this->post(route('aule.dada.salva'), $dati)->assertForbidden();
    }
}
