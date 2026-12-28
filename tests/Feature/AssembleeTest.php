<?php

namespace Tests\Feature;

use App\Models\Assemblea;
use App\Models\Avviso;
use App\Models\Classe;
use App\Models\EventoAgenda;
use App\Models\Incarico;
use App\Models\OrarioLezione;
use App\Models\Protocollo\Registrazione;
use App\Models\User;
use App\Support\ModuliRegistro;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AssembleeTest extends TestCase
{
    private Classe $classe;

    /** Mercoledì 20 gennaio 2027: lezioni regolari e preavviso rispettato. */
    private const GIORNO = '2027-01-20';

    protected function setUp(): void
    {
        parent::setUp();
        $this->classe = Classe::correnti()->where('anno', 1)->firstOrFail();
        Incarico::whereIn('tipo', ['rappresentante_studenti', 'rappresentante_istituto', 'consiglio_istituto'])->delete();
        $this->nomina('studente1', 'rappresentante_studenti', $this->classe->id);
    }

    private function nomina(string $username, string $tipo, ?int $classe = null): void
    {
        Incarico::create(['anno_scolastico_id' => anno_corrente()->id, 'tipo' => $tipo, 'user_id' => User::firstWhere('username', $username)->id, 'classe_id' => $classe, 'dal' => '2026-11-01', 'autore_id' => User::firstWhere('username', 'dirigente')->id]);
    }

    private function dati(array $altro = []): array
    {
        return $altro + ['per' => $this->classe->id, 'data' => self::GIORNO, 'ora' => 2, 'durata' => 2, 'ordine_giorno' => "Gita di primavera\nVarie", 'consenso' => 1];
    }

    private function chiedi(array $altro = [])
    {
        return $this->post('/moduli/assemblee', $this->dati($altro));
    }

    public function test_il_rappresentante_chiede_e_il_dirigente_approva(): void
    {
        $this->come('studente1');
        $this->get('/moduli/assemblee/nuova')->assertOk()->assertSee($this->classe->nome);
        $this->chiedi(['consenso' => null])->assertSessionHasErrors('consenso');
        $this->chiedi()->assertSessionHasNoErrors();
        $a = Assemblea::sole();
        $docenti = OrarioLezione::correnti()->where('giorno', 3)->whereIn('ora', [2, 3])->whereHas('cattedra', fn ($q) => $q->where('classe_id', $this->classe->id))->with('cattedra.docente')->get()->pluck('cattedra.docente');
        $this->assertNotEmpty($docenti);
        $this->assertEqualsCanonicalizing($docenti->map->nominativo->unique()->all(), $a->docenti);
        $this->assertSame('entrata', $a->ultimoProtocollo('richiesta_assemblea')->verso);
        $this->assertTrue(Avviso::where('user_id', $docenti[0]->user_id)->where('titolo', 'like', 'Assemblea di classe%')->exists());
        $this->get("/moduli/assemblee/{$a->id}")->assertOk()->assertDontSee('Non approvare');
        $this->post("/moduli/assemblee/{$a->id}/decisione", ['esito' => 'accolta'])->assertForbidden();
        $this->come('segreteria');
        $this->post("/moduli/assemblee/{$a->id}/decisione", ['esito' => 'accolta'])->assertForbidden();

        $this->come('dirigente');
        $this->get('/')->assertOk()->assertSee('assemblea degli studenti da approvare');
        $this->get("/moduli/assemblee/{$a->id}")->assertOk()->assertSee('Non approvare');
        $this->post("/moduli/assemblee/{$a->id}/decisione", ['esito' => 'respinta'])->assertSessionHasErrors('nota');
        $this->post("/moduli/assemblee/{$a->id}/decisione", ['esito' => 'accolta'])->assertSessionHasNoErrors();
        $e = EventoAgenda::where('assemblea_id', $a->id)->sole();
        $this->assertSame([$this->classe->id, 2, self::GIORNO], [$e->classe_id, $e->ora, $e->data->format('Y-m-d')]);
        $this->assertStringContainsString('dalla 2ª alla 3ª ora', $e->titolo);
        $this->assertSame('uscita', $a->fresh()->ultimoProtocollo('esito_assemblea')->verso);
        $this->post("/moduli/assemblee/{$a->id}/decisione", ['esito' => 'respinta', 'nota' => 'No'])->assertSessionHasErrors('esito');

        // Annullata dal rappresentante: sparisce dall'agenda.
        $this->come('studente1');
        $this->post("/moduli/assemblee/{$a->id}/annulla")->assertSessionHasNoErrors();
        $this->assertSame('annullata', $a->fresh()->stato);
        $this->assertSame(0, EventoAgenda::where('assemblea_id', $a->id)->count());
    }

    public function test_limiti_di_legge_e_preavviso(): void
    {
        $this->come('studente1');
        $errore = fn (array $d, string $testo) => $this->assertStringContainsString($testo, $this->chiedi($d)->assertSessionHasErrors('data')->getSession()->get('errors')->first('data'));
        $errore(['durata' => 3], 'massimo due ore');
        $errore(['data' => '2026-12-14'], 'giorni di preavviso');
        $errore(['data' => '2026-12-28'], 'sospese');
        $errore(['data' => '2027-01-24'], 'domenica');
        $errore(['data' => '2027-05-12'], 'ultimo mese');
        $this->chiedi()->assertSessionHasNoErrors();
        $errore(['data' => '2027-01-27'], 'una sola assemblea al mese');
        $this->chiedi(['data' => '2027-02-10'])->assertSessionHasNoErrors();

        $this->come('dirigente');
        [$prima, $seconda] = Assemblea::orderBy('data')->get()->all();
        $this->post("/moduli/assemblee/{$prima->id}/decisione", ['esito' => 'accolta'])->assertSessionHasNoErrors();
        $this->get("/moduli/assemblee/{$seconda->id}")->assertOk()->assertSee('sempre nello stesso giorno');
        $this->put('/moduli/assemblee/preavviso', ['preavviso' => 0])->assertSessionHasNoErrors();
        $this->come('studente1');
        $this->put('/moduli/assemblee/preavviso', ['preavviso' => 30])->assertForbidden();
        $this->chiedi(['data' => '2026-12-14'])->assertSessionHasNoErrors();
    }

    public function test_solo_chi_ha_la_nomina_puo_chiederla(): void
    {
        foreach (['studente2', 'genitore1', 'dirigente'] as $u) {
            $this->come($u);
            $this->get('/moduli/assemblee/nuova')->assertForbidden();
            $this->chiedi()->assertForbidden();
        }
        // Il rappresentante di classe non chiede quella di istituto, né quella di un'altra classe.
        $this->come('studente1');
        $this->chiedi(['per' => 'istituto'])->assertForbidden();
        $this->chiedi(['per' => Classe::correnti()->where('anno', 5)->first()->id])->assertForbidden();
        Incarico::where('tipo', 'rappresentante_studenti')->update(['al' => '2026-12-01']);
        $this->chiedi()->assertForbidden();
    }

    public function test_assemblea_di_istituto_in_agenda_a_tutte_le_classi(): void
    {
        $this->nomina('studente2', 'rappresentante_istituto');
        $this->come('studente2');
        $this->chiedi(['per' => 'istituto', 'ora' => 1, 'durata' => 5, 'luogo' => 'Palestra'])->assertSessionHasNoErrors();
        $a = Assemblea::sole();
        $this->come('studente1');
        $this->get("/moduli/assemblee/{$a->id}")->assertForbidden();
        $this->come('dirigente');
        $this->post("/moduli/assemblee/{$a->id}/decisione", ['esito' => 'accolta'])->assertSessionHasNoErrors();
        $this->assertSame(Classe::correnti()->count(), EventoAgenda::where('assemblea_id', $a->id)->count());
        $this->come('studente1');
        $this->get('/moduli/assemblee')->assertOk()->assertSee('Assemblea di istituto');
        $this->get("/moduli/assemblee/{$a->id}")->assertOk()->assertSee('Palestra');
    }

    public function test_senza_il_modulo_protocollo_funziona_allo_stesso_modo(): void
    {
        ModuliRegistro::imposta('protocollo', false);
        $prima = Registrazione::count();
        $this->come('studente1');
        $this->chiedi()->assertSessionHasNoErrors();
        $a = Assemblea::sole();
        $this->get("/moduli/assemblee/{$a->id}")->assertOk();
        $this->come('dirigente');
        $this->get("/moduli/assemblee/{$a->id}")->assertOk()->assertDontSee('Protocolla');
        $this->post("/moduli/assemblee/{$a->id}/decisione", ['esito' => 'accolta'])->assertSessionHasNoErrors();
        $this->assertSame('accolta', $a->fresh()->stato);
        $this->assertSame(1, EventoAgenda::where('assemblea_id', $a->id)->count());
        $this->post("/moduli/assemblee/{$a->id}/annulla")->assertSessionHasNoErrors();
        $this->assertSame($prima, Registrazione::count());
    }

    public function test_una_richiesta_scaduta_non_si_approva(): void
    {
        $this->come('studente1');
        $this->chiedi()->assertSessionHasNoErrors();
        Carbon::setTestNow('2027-01-21 09:00:00');
        $this->come('dirigente');
        $a = Assemblea::sole();
        $this->post("/moduli/assemblee/{$a->id}/decisione", ['esito' => 'accolta'])->assertSessionHasErrors('esito');
    }
}
