<?php

namespace Tests\Feature;

use App\Models\AnnoScolastico;
use App\Models\Incarico;
use App\Models\Iscrizione;
use App\Models\Riunione;
use App\Models\TipoRiunione;
use App\Models\User;
use App\Services\DestinatariCircolare;
use App\Services\Riunioni;
use Illuminate\Support\Collection;
use Tests\TestCase;

class IncarichiTest extends TestCase
{
    private function id(string $u): int
    {
        return User::firstWhere('username', $u)->id;
    }

    private function destinatari(string $gruppo, ?int $id = null): Collection
    {
        return User::whereIn('id', app(DestinatariCircolare::class)->utenti(collect([(object) ['gruppo' => $gruppo, 'riferimento_id' => $id]])))->orderBy('username')->pluck('username');
    }

    public function test_assegnazione_e_controlli(): void
    {
        $this->come('segreteria');
        $base = ['tipo' => 'rappresentante_genitori', 'classe_id' => 2, 'dal' => '2026-10-20'];
        $this->get('/incarichi/nuovo?tipo=rappresentante_genitori&classe=2')->assertOk();
        $this->get('/incarichi/nuovo?tipo=rsu&q=manzi')->assertOk()->assertSee('Manzi');
        // genitore1 ha i figli 1 (classe 1) e 13 (classe 2); genitore2 solo in classe 1.
        $this->post('/incarichi', $base + ['persone' => [$this->id('genitore1')]])->assertSessionHasNoErrors();
        $this->post('/incarichi', $base + ['persone' => [$this->id('genitore1')]])->assertSessionHasErrors();
        $this->post('/incarichi', $base + ['persone' => [$this->id('genitore2')]])->assertSessionHasErrors();
        $this->post('/incarichi', $base + ['persone' => [$this->id('studente13')]])->assertSessionHasErrors();
        $this->post('/incarichi', $base + ['persone' => []])->assertSessionHasErrors();
        $this->post('/incarichi', ['tipo' => 'rsu', 'dal' => '2026-10-20', 'al' => '2026-10-01', 'persone' => [$this->id('docente.arte')]])->assertSessionHasErrors('al');
        // Il responsabile BES riceve permessi: lo nomina solo la dirigenza.
        $bes = ['tipo' => 'responsabile_bes', 'dal' => '2026-10-20', 'persone' => [$this->id('docente.arte')]];
        $this->post('/incarichi', $bes)->assertForbidden();
        $attuale = Incarico::firstWhere('tipo', 'responsabile_bes');
        $this->put("/incarichi/{$attuale->id}", ['dal' => '2026-10-20'])->assertForbidden();
        $this->delete("/incarichi/{$attuale->id}")->assertForbidden();
        $this->come('dirigente');
        $this->post('/incarichi', ['persone' => [$this->id('segreteria')]] + $bes)->assertSessionHasErrors();
        $this->post('/incarichi', $bes)->assertSessionHasNoErrors();
        $this->assertTrue(User::find($this->id('docente.arte'))->responsabileBes());
        $this->come('docente.italiano');
        $this->post('/incarichi', $bes)->assertForbidden();
    }

    public function test_ricerca_esportazione_e_cambio_anno(): void
    {
        $this->come('dirigente');
        $g = User::firstWhere('username', 'genitore1');
        $this->get('/incarichi?q='.urlencode($g->cognome).'&tipo=rappresentante_genitori')->assertOk()->assertSee($g->nominativo);
        $this->get('/incarichi?tipo=consulta')->assertSee('Nessun incarico.');
        $this->get('/incarichi/esporta/csv')->assertOk();
        $vecchio = AnnoScolastico::create(['nome' => '2025/2026', 'inizio' => '2025-09-01', 'fine' => '2026-08-31']);
        Incarico::query()->update(['anno_scolastico_id' => $vecchio->id]);
        // Gli incarichi annuali decadono, Consiglio di istituto e RSU restano.
        $this->assertSame(['consiglio_istituto', 'rsu'], Incarico::attivi()->distinct()->orderBy('tipo')->pluck('tipo')->all());
        $this->assertFalse(User::find($this->id('docente.motoria'))->responsabileBes());
    }

    public function test_rappresentanti_convocati_solo_se_il_tipo_lo_prevede(): void
    {
        $componi = function (string $tipo) {
            $t = TipoRiunione::firstWhere('nome', $tipo);
            $r = Riunione::create(['anno_scolastico_id' => anno_corrente()->id, 'tipo_id' => $t->id, 'titolo' => $tipo, 'classe_id' => $t->ambito === 'classe' ? 1 : null, 'data' => today(), 'inizio' => '15:00', 'fine' => '16:00', 'autore_id' => 1]);
            app(Riunioni::class)->componi($r);

            return $r->partecipanti()->pluck('ruolo', 'user_id');
        };
        $con = $componi('Consiglio di classe con i rappresentanti');
        foreach (['genitore1', 'genitore2', 'studente1', 'studente2'] as $u) {
            $this->assertSame('rappresentante', $con[$this->id($u)] ?? null, $u);
        }
        $this->assertFalse($con->has($this->id('genitore3')));
        $this->assertFalse($componi('Consiglio di classe')->has($this->id('genitore1')));
        $this->assertTrue($componi('Consiglio di istituto')->has($this->id('genitore1')));
    }

    public function test_destinatari_delle_circolari(): void
    {
        $this->assertSame(['genitore1', 'genitore2', 'studente1', 'studente2'], $this->destinatari('classe_rappresentanti', 1)->all());
        $this->assertSame(['genitore1', 'genitore2'], $this->destinatari('classe_rappresentanti_genitori', 1)->all());
        $this->assertSame(['studente1', 'studente2'], $this->destinatari('rappresentanti_studenti')->all());
        $this->assertSame([], $this->destinatari('classe_rappresentanti', 2)->all());
        $this->assertSame([], $this->destinatari('classe_rappresentanti')->all(), 'senza classe nessun destinatario');
        $this->assertSame(['docente.arte'], $this->destinatari('rsu')->all());
        // Chi lascia la classe non la rappresenta più.
        Iscrizione::where('classe_id', 1)->where('alunno_id', 2)->update(['al' => '2026-12-01']);
        $this->assertSame(['genitore1', 'studente1'], $this->destinatari('classe_rappresentanti', 1)->all());
    }

    public function test_un_rappresentante_non_riceve_permessi(): void
    {
        $this->come('genitore1');
        foreach (['classi/1', 'incarichi', 'studenti/2', 'famiglia/2', 'osservazioni', 'documenti/quadro'] as $url) {
            $this->get("/$url")->assertForbidden();
        }
        $this->come('docente.arte');
        $this->get('/documenti/fascicoli')->assertForbidden();
        $this->get('/incarichi')->assertForbidden();
    }
}
