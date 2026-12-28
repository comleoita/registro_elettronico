<?php

namespace Tests\Feature;

use App\Models\Aula;
use App\Models\Aule\Edificio;
use App\Models\Aule\Proposta;
use App\Models\Aule\Regola;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\GruppoClasse;
use App\Models\Indirizzo;
use App\Models\OrarioLezione;
use App\Services\Aule\Disposizione;
use App\Services\Aule\Selezione;
use Illuminate\Support\Collection;
use Tests\SenzaDisegno;
use Tests\TestCase;

class AuleDisposizioneTest extends TestCase
{
    use SenzaDisegno;

    private array $piani = [];

    /** @var Collection<int, Aula> */
    private Collection $aule;

    /** Scuola inventata con due piani, sei aule per piano da 8 metri, scala al centro e nessun ascensore. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->togliDisegno();
        Aula::query()->update(['attiva' => false]);
        $e = Edificio::create(['nome' => 'Edificio Prova']);
        $this->aule = collect();
        foreach ([0, 1] as $l) {
            $this->piani[$l] = $e->piani()->create(['nome' => "Livello $l", 'livello' => $l]);
            $this->piani[$l]->spazi()->create(['tipo' => 'scala', 'punti' => [[22, 6], [26, 6], [26, 9], [22, 9]]]);
            for ($i = 0; $i < 6; $i++) {
                $a = Aula::create(['nome' => "Prova $l$i", 'tipo' => 'aula', 'posti' => 30, 'classi_insieme' => 1]);
                $this->piani[$l]->spazi()->create(['tipo' => 'aula', 'aula_id' => $a->id, 'punti' => [[$i * 8, 0], [$i * 8 + 8, 0], [$i * 8 + 8, 6], [$i * 8, 6]]]);
                $this->aule->push($a);
            }
        }
        Classe::correnti()->get()->each->update(['aula_id' => null]);
        while (Classe::correnti()->count() < 8) {
            $n = Classe::correnti()->count();
            Classe::create(Classe::correnti()->first()->only(['anno_scolastico_id', 'ordine', 'indirizzo_id', 'indirizzo', 'ore_settimanali']) + ['anno' => $n % 2 ? 1 : 5, 'sezione' => "Z$n"]);
        }
    }

    private function regola(string $tipo, array $parametri, int $forza = 0): Regola
    {
        return Regola::create(['tipo' => $tipo, 'parametri' => $parametri, 'obbligatoria' => $forza === 0, 'peso' => $forza ?: 3]);
    }

    private function livello(?int $aula): ?int
    {
        return $aula ? Aula::find($aula)->spazio->piano->livello : null;
    }

    public function test_ogni_classe_ha_un_aula_diversa_e_le_regole_obbligatorie_valgono_sempre(): void
    {
        $prime = Classe::correnti()->where('anno', 1)->pluck('id');
        $quinte = Classe::correnti()->where('anno', 5)->pluck('id');
        $this->regola('dentro', ['chi' => ['a1'], 'dove' => ["p{$this->piani[0]->id}"]]);
        $this->regola('riservato', ['chi' => ['a1'], 'dove' => ["l{$this->aule[0]->id}"]]);
        $this->regola('fuori', ['chi' => ['a5'], 'dove' => ["l{$this->aule[1]->id}"]]);
        $this->regola('lontane', ['chi' => ['a1'], 'altri' => ['a5']]);
        $this->regola('vicine', ['chi' => ['a5']], 4);
        $d = new Disposizione;
        $r = $d->calcola();
        $this->assertCount(8, array_unique(array_filter($r)));
        $prime->each(fn ($c) => $this->assertSame(0, $this->livello($r[$c])));
        $quinte->each(fn ($c) => $this->assertSame(1, $this->livello($r[$c])));
        $esito = $d->valuta($r);
        $this->assertSame([0, 0, 0], [$esito['obbligatorie'], $esito['preferenze'], $esito['fuori']]);
        // Mettendo una prima di sopra e una quinta tra le prime, ognuna sa che cosa non va.
        [$a, $b] = [$prime[0], $quinte[0]];
        $r = array_fill_keys(array_keys($r), null);
        [$r[$a], $r[$b], $r[$prime[1]]] = [$this->aule[8]->id, $this->aule[1]->id, $this->aule[2]->id];
        $esito = $d->valuta($r);
        $this->assertGreaterThan(0, $esito['obbligatorie']);
        $this->assertStringContainsString('Livello 0', json_encode($esito['classi'][$a]));
        $this->assertStringContainsString('metri da', json_encode($esito['classi'][$b]));
    }

    public function test_capienza_plesso_e_accessibilita(): void
    {
        [$a, $b] = Classe::correnti()->withCount('iscrizioni')->orderByDesc('iscrizioni_count')->get()->take(2)->all();
        $quanti = (new Disposizione)->alunni($a->id);
        $this->assertGreaterThan(1, $quanti);
        Aula::whereIn('id', $this->aule->pluck('id'))->update(['posti' => $quanti - 1]);
        $this->aule[8]->update(['posti' => $quanti]);
        $r = (new Disposizione)->calcola();
        $this->assertSame($this->aule[8]->id, $r[$a->id]);
        // Senza ascensore il primo piano non va bene: la classe resta fuori e si dice perché.
        $this->regola('accessibile', ['chi' => ["c{$a->id}"]]);
        $d = new Disposizione;
        $r = $d->calcola();
        $this->assertNull($r[$a->id]);
        $this->assertStringContainsString('nessuna aula va bene', $d->valuta($r)['classi'][$a->id][0]['testo']);
        $this->piani[1]->spazi()->create(['tipo' => 'ascensore', 'punti' => [[26, 6], [28, 6], [28, 9], [26, 9]]]);
        $this->assertSame($this->aule[8]->id, (new Disposizione)->calcola()[$a->id]);
        // Due plessi: ognuno nel suo.
        Regola::where('tipo', 'accessibile')->delete();
        Aula::whereIn('id', $this->aule->pluck('id'))->update(['posti' => null]);
        Aula::whereIn('id', $this->aule->take(6)->pluck('id'))->update(['sede' => 'Nord']);
        Aula::whereIn('id', $this->aule->skip(6)->pluck('id'))->update(['sede' => 'Sud']);
        $a->update(['sede' => 'Nord']);
        $b->update(['sede' => 'Sud']);
        $r = (new Disposizione)->calcola();
        $this->assertSame([0, 1], [$this->livello($r[$a->id]), $this->livello($r[$b->id])]);
    }

    public function test_le_classi_articolate_seguono_gli_indirizzi_dei_gruppi(): void
    {
        $c = Classe::correnti()->where('anno', 1)->first();
        $altro = Indirizzo::where('gruppo', '!=', $c->indirizzoStudio->gruppo)->where('ordine', 'secondo_grado')->first();
        GruppoClasse::create(['classe_id' => $c->id, 'nome' => 'Uno', 'indirizzo_id' => $c->indirizzo_id]);
        GruppoClasse::create(['classe_id' => $c->id, 'nome' => 'Due', 'indirizzo_id' => $altro->id]);
        $c = Selezione::classi()[$c->id];
        $this->assertTrue(Selezione::comprende(["t:{$altro->gruppo}"], $c));
        $this->assertTrue(Selezione::comprende(['a1', "i{$altro->id}"], $c));
        $this->assertFalse(Selezione::comprende(['a5', "i{$altro->id}"], $c));
        $this->assertFalse(Selezione::comprende([], $c));
        $this->assertFalse(Selezione::comprende(['c999999'], $c));
        $this->regola('dentro', ['chi' => ["t:{$altro->gruppo}"], 'dove' => ["l{$this->aule[7]->id}"]]);
        $this->assertSame($this->aule[7]->id, (new Disposizione)->calcola()[$c->id]);
    }

    public function test_si_ritocca_si_conferma_e_si_torna_indietro(): void
    {
        $classe = Cattedra::whereIn('id', OrarioLezione::select('cattedra_id'))->first()->classe;
        $prima = $this->aule[0];
        $classe->update(['aula_id' => $prima->id]);
        $laboratorio = Aula::create(['nome' => 'Lab prova', 'tipo' => 'laboratorio', 'classi_insieme' => 1]);
        $ore = OrarioLezione::whereIn('cattedra_id', $classe->cattedre()->select('id'));
        (clone $ore)->update(['aula_id' => $prima->id, 'aula' => $prima->nome]);
        (clone $ore)->limit(1)->update(['aula_id' => $laboratorio->id]);
        $quante = (clone $ore)->count();

        $this->come('segreteria');
        $this->get(route('aule.disposizione'))->assertOk()->assertSee('Regole');
        $this->post(route('aule.disposizione.proponi'), ['attuale' => 1])->assertRedirect();
        $p = Proposta::sole();
        $this->get(route('aule.disposizione.proposta', $p))->assertOk()->assertSee('Senza aula')->assertSee($classe->nome);
        $nuova = $this->aule[9];
        $altra = Classe::correnti()->whereKeyNot($classe->id)->first();
        $this->put(route('aule.disposizione.sposta', $p), ['classe' => $altra->id, 'aula' => $nuova->id])->assertRedirect();
        $this->put(route('aule.disposizione.sposta', $p), ['classe' => $classe->id, 'aula' => $nuova->id], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('data-classe', false);
        // Aula occupata: le due classi si scambiano.
        $this->assertSame([$nuova->id, $prima->id], [$p->refresh()->assegnazioni[$classe->id], $p->assegnazioni[$altra->id]]);
        $this->assertSame($prima->id, $classe->refresh()->aula_id);
        $this->put(route('aule.disposizione.sposta', $p), ['classe' => $classe->id, 'blocca' => 1])->assertRedirect();
        $this->post(route('aule.disposizione.ricalcola', $p))->assertRedirect();
        $this->assertSame($nuova->id, $p->refresh()->assegnazioni[$classe->id]);
        $this->assertCount(8, array_unique(array_filter($p->assegnazioni)));

        $regola = $this->regola('fuori', ['chi' => ["c{$classe->id}"], 'dove' => ["l{$nuova->id}"]]);
        $this->post(route('aule.disposizione.conferma', $p))->assertSessionHasErrors('conferma');
        $this->assertSame($prima->id, $classe->refresh()->aula_id);
        $this->put(route('aule.disposizione.regola.aggiorna', $regola), ['forza' => 2])->assertSessionHasNoErrors();
        $this->post(route('aule.disposizione.conferma', $p))->assertSessionHasNoErrors();
        $this->assertSame($nuova->id, $classe->refresh()->aula_id);
        $this->assertSame([$quante - 1, 1, 0], [(clone $ore)->where('aula_id', $nuova->id)->where('aula', $nuova->nome)->count(), (clone $ore)->where('aula_id', $laboratorio->id)->count(), (clone $ore)->where('aula_id', $prima->id)->count()]);
        $this->get(route('aule.disposizione.proposta', $p))->assertOk()->assertSee('In uso')->assertDontSee('data-tavola', false);
        $this->put(route('aule.disposizione.sposta', $p), ['classe' => $classe->id])->assertStatus(422);
        $this->delete(route('aule.disposizione.elimina', $p))->assertStatus(422);

        $this->post(route('aule.disposizione.ripristina', $p))->assertRedirect();
        $this->assertSame($prima->id, $classe->refresh()->aula_id);
        $this->assertSame($quante - 1, (clone $ore)->where('aula_id', $prima->id)->count());
        $this->delete(route('aule.disposizione.elimina', $p))->assertRedirect();
    }

    public function test_regole_personalizzate_e_permessi(): void
    {
        $this->come('segreteria');
        $crea = fn (array $d) => $this->post(route('aule.disposizione.regola.crea'), $d);
        $crea(['tipo' => 'lontane', 'chi' => ['a1'], 'forza' => 3])->assertSessionHasErrors('altri');
        $crea(['tipo' => 'dentro', 'chi' => ['a1'], 'forza' => 0])->assertSessionHasErrors('dove');
        $crea(['tipo' => 'dentro', 'chi' => ['inventata'], 'dove' => ["p{$this->piani[0]->id}"], 'forza' => 0])->assertSessionHasErrors();
        $crea(['tipo' => 'dentro', 'chi' => ['a1'], 'altri' => ['a5'], 'dove' => ["p{$this->piani[0]->id}"], 'forza' => 0])->assertSessionHasNoErrors();
        $r = Regola::latest('id')->first();
        $this->assertSame([true, ['chi' => ['a1'], 'dove' => ["p{$this->piani[0]->id}"]]], [$r->obbligatoria, $r->parametri]);
        $this->get(route('aule.disposizione'))->assertSee('Tutte le prime: in Livello 0');
        $base = Regola::firstWhere('tipo', 'capienza');
        $this->delete(route('aule.disposizione.regola.elimina', $base))->assertNotFound();
        $this->put(route('aule.disposizione.regola.aggiorna', $base), ['forza' => -1]);
        $this->assertFalse($base->refresh()->attiva);
        $this->delete(route('aule.disposizione.regola.elimina', $r))->assertRedirect();
        foreach (['docente.italiano', 'studente1', 'genitore1'] as $u) {
            $this->come($u);
            $this->get(route('aule.disposizione'))->assertForbidden();
            $this->post(route('aule.disposizione.proponi'))->assertForbidden();
        }
    }
}
