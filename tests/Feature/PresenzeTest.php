<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Docente;
use App\Models\EventoPresenza;
use App\Models\Lezione;
use App\Models\PresenzaOra;
use App\Services\Frequenza;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PresenzeTest extends TestCase
{
    private const GIORNO = '2026-12-10';

    private Classe $classe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->classe = Classe::firstWhere('anno', 1);
        $this->classe->update(['coordinatore_id' => null]);
        EventoPresenza::query()->delete();
        Lezione::where('data', self::GIORNO)->delete();
        foreach (['docente.italiano' => ['ITA', 1], 'docente.matematica' => ['MAT', 2]] as $u => [$sigla, $ora]) {
            $c = $this->classe->cattedre()->whereHas('materia', fn ($q) => $q->where('sigla', $sigla))->first();
            Lezione::create(['classe_id' => $this->classe->id, 'docente_id' => $c->docente_id, 'materia_id' => $c->materia_id, 'data' => self::GIORNO, 'ora' => $ora]);
        }
    }

    private function giorno(array $alunni, string $stato, array $altro = []): TestResponse
    {
        return $this->post("/registro/{$this->classe->id}/presenza", $altro + ['data' => self::GIORNO, 'alunni' => $alunni, 'stato' => $stato]);
    }

    private function ora(int $alunno, int $ora, string $stato): TestResponse
    {
        return $this->post("/registro/{$this->classe->id}/presenza-ora", ['data' => self::GIORNO, 'alunno_id' => $alunno, 'ora' => $ora, 'stato_ora' => $stato]);
    }

    private function docenteDi(string $sigla): string
    {
        return $this->classe->cattedre()->whereHas('materia', fn ($q) => $q->where('sigla', $sigla))->first()->docente->user->username;
    }

    private function ore(int $alunno): int
    {
        return app(Frequenza::class)->riepilogo($this->classe, $this->classe->alunniIl())[$alunno]['ore'];
    }

    public function test_tabella_con_nascita_e_ore_firmate(): void
    {
        $this->come($this->docenteDi('ITA'));
        $a = $this->classe->alunniIl()->first();
        $this->get("/registro/{$this->classe->id}?data=".self::GIORNO)->assertOk()->assertSee($a->nominativo)->assertSee($a->data_nascita->format('d/m/Y'))->assertSee('1ª ora')->assertSee('cambia-presenza');
        $this->come('segreteria');
        $this->get("/registro/{$this->classe->id}?data=".self::GIORNO)->assertOk()->assertDontSee('data-modale="#cambia-ora"', false)->assertDontSee('data-modale="#cambia-presenza"', false);
        $this->giorno([1], 'assente')->assertForbidden();
    }

    public function test_giornata_gita_e_giustificazione(): void
    {
        $this->come($this->docenteDi('ITA'));
        $this->giorno([1, 2], 'gita', ['motivazione' => 'Museo'])->assertSessionHasNoErrors();
        $this->assertSame([2, 0], [EventoPresenza::where('tipo', 'gita')->count(), EventoPresenza::whereNull('giustificata_il')->count()]);
        $this->assertSame(0, $this->ore(1));
        $this->giorno([1], 'assente', ['giustifica' => 1])->assertSessionHasErrors('motivazione');
        $this->giorno([1], 'assente', ['giustifica' => 1, 'motivazione' => 'Visita'])->assertSessionHasNoErrors();
        $this->assertSame(['assenza'], EventoPresenza::where('alunno_id', 1)->pluck('tipo')->all());
        $this->assertTrue(EventoPresenza::firstWhere('alunno_id', 1)->giustificata());
        $this->giorno([1, 2], 'presente')->assertSessionHasNoErrors();
        $this->assertSame(0, EventoPresenza::count());
        $this->giorno([1], 'assente', ['data' => '2026-12-11'])->assertSessionHasErrors('data');
    }

    public function test_ritardo_e_uscita_nello_stesso_giorno(): void
    {
        $this->come('dirigente');
        $this->giorno([1], 'ritardo', ['ora' => 2, 'orario' => '09:10'])->assertSessionHasNoErrors();
        $this->giorno([1], 'uscita', ['ora' => 4])->assertSessionHasNoErrors();
        $this->assertSame(['ritardo' => 2, 'uscita' => 4], EventoPresenza::where('alunno_id', 1)->orderBy('tipo')->pluck('ora', 'tipo')->all());
        $this->get("/registro/{$this->classe->id}?data=".self::GIORNO)->assertOk()->assertSee('Entra alla 2ª (09:10), esce dopo la 4ª')->assertSee('Ritardo e Uscita');
        $this->giorno([1], 'assente')->assertSessionHasNoErrors();
        $this->assertSame(['assenza'], EventoPresenza::where('alunno_id', 1)->pluck('tipo')->all());
    }

    public function test_singola_ora_solo_a_chi_spetta(): void
    {
        $italiano = $this->docenteDi('ITA');
        $this->come($italiano);
        $this->ora(1, 1, 'assente')->assertSessionHasNoErrors();
        $this->ora(1, 2, 'assente')->assertForbidden();
        $this->ora(1, 3, 'assente')->assertForbidden();
        $this->ora(99, 1, 'assente')->assertForbidden();
        $this->come('segreteria');
        $this->ora(1, 1, 'fuori')->assertForbidden();
        $this->come($this->docenteDi('MAT'));
        $this->ora(1, 1, 'fuori')->assertForbidden();
        foreach (['dirigente', 'vicedirigente'] as $u) {
            $this->come($u);
            $this->ora(2, 1, 'fuori')->assertSessionHasNoErrors();
            $this->ora(2, 2, 'assente')->assertSessionHasNoErrors();
        }
        $this->classe->update(['coordinatore_id' => Docente::whereHas('user', fn ($q) => $q->where('username', $italiano))->first()->id]);
        $this->come($italiano);
        $this->ora(2, 2, 'fuori')->assertSessionHasNoErrors();
        $this->assertSame(['fuori'], PresenzaOra::where('alunno_id', 2)->where('ora', 2)->pluck('stato')->all());
    }

    public function test_ore_perse_e_materia(): void
    {
        $this->come('dirigente');
        $materia = Lezione::where(['classe_id' => $this->classe->id, 'data' => self::GIORNO, 'ora' => 1])->first()->materia_id;
        $perse = fn (int $id) => app(Frequenza::class)->orePerMateria($this->classe, $materia, Carbon::parse(self::GIORNO), Carbon::parse(self::GIORNO))[$id] ?? 0;
        $this->ora(1, 1, 'assente');
        $this->assertSame([1, 1], [$this->ore(1), $perse(1)]);
        $this->ora(1, 1, 'fuori');
        $this->assertSame([0, 0], [$this->ore(1), $perse(1)]);
        $this->ora(1, 1, 'giornata');
        $this->assertSame(0, PresenzaOra::count());
        // Assente tutto il giorno, ma presente in un'ora.
        $this->giorno([1], 'assente');
        $tutte = $this->ore(1);
        $this->ora(1, 1, 'presente');
        $this->assertSame([$tutte - 1, 0], [$this->ore(1), $perse(1)]);
        $this->come('genitore1');
        $this->get('/famiglia/1/assenze')->assertOk();
        // Annullata la firma, lo stato di quell'ora decade.
        $this->come('dirigente');
        $this->delete('/registro/lezioni/'.Lezione::where(['classe_id' => $this->classe->id, 'data' => self::GIORNO, 'ora' => 1])->first()->id)->assertSessionHasNoErrors();
        $this->assertSame([0, $tutte], [PresenzaOra::count(), $this->ore(1)]);
    }
}
