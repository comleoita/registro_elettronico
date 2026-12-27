<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\Cattedra;
use App\Models\Docente;
use App\Models\Modulo;
use App\Models\OrarioLezione;
use App\Models\Richiesta;
use App\Models\SupplenzaOraria;
use App\Models\User;
use Tests\TestCase;

class IterRichiesteTest extends TestCase
{
    private function regole(string $codice, array $regole): void
    {
        $m = Modulo::firstWhere('codice', $codice);
        $this->come('dirigente');
        $this->put("/moduli/tipi/{$m->id}", ['nome' => $m->nome, 'invia' => $m->invia, 'gestisce' => $m->gestisce, 'attivo' => 1, 'campi' => []] + $regole + ['docenti' => 'nessuno', 'preavviso' => 0, 'unita' => 'giorni'])->assertSessionHasNoErrors();
    }

    private function chiede(string $codice, array $dati = []): ?Richiesta
    {
        $this->come('genitore4');
        $prima = (int) Richiesta::max('id');
        $m = Modulo::firstWhere('codice', $codice);
        $this->get("/moduli/richieste/nuova/{$m->id}")->assertOk();
        $this->post("/moduli/richieste/nuova/{$m->id}", $dati + ['alunno_id' => 4, 'dal' => '2026-12-11', 'ora' => 3]);

        return Richiesta::where('id', '>', $prima)->first();
    }

    private function decide(Richiesta $r, string $chi, array $dati = ['esito' => 'accolta'])
    {
        $this->come($chi);

        return $this->post("/moduli/richieste/{$r->id}/decisione", $dati);
    }

    public function test_il_dirigente_sceglie_preavviso_e_protocollo(): void
    {
        $m = Modulo::firstWhere('codice', 'uscita');
        $this->regole('uscita', ['preavviso' => 2]);
        $this->assertNull($this->chiede('uscita'));
        $this->assertNotNull($r = $this->chiede('uscita', ['dal' => '2026-12-14']));
        $this->assertSame(0, $r->protocolli()->count());
        $this->regole('uscita', ['preavviso' => 26, 'unita' => 'ore', 'protocolla' => 1]);
        // Sono le 10 del 10: la 3ª ora di domani finisce prima delle 12.
        $this->assertNull($this->chiede('uscita', ['ora' => 2]));
        $this->assertNotNull($r = $this->chiede('uscita', ['ora' => 5]));
        $this->assertSame(1, $r->protocolli()->count());
        // La segreteria modifica il modulo, ma non queste regole.
        $this->come('segreteria');
        $this->get("/moduli/tipi/{$m->id}")->assertOk()->assertSee('Queste regole le cambia il dirigente');
        $this->put("/moduli/tipi/{$m->id}", ['nome' => 'Uscita', 'invia' => ['genitori'], 'gestisce' => ['segreteria'], 'docenti' => 'nessuno', 'preavviso' => 0])->assertSessionHasNoErrors();
        $this->assertSame(26, $m->fresh()->regoleOrario()['preavviso']);
    }

    public function test_approvano_ufficio_e_coordinatore(): void
    {
        $this->regole('uscita', ['ufficio' => 1, 'docenti' => 'coordinatore']);
        $r = $this->chiede('uscita');
        $this->get("/moduli/richieste/{$r->id}")->assertOk()->assertSee('0 su 1 hanno approvato');
        $this->decide($r, 'segreteria')->assertForbidden();
        $this->decide($r, 'docente.scienze')->assertForbidden();
        $this->decide($r, 'docente.italiano')->assertSessionHasNoErrors();
        $this->assertSame('inviata', $r->fresh()->stato);
        $this->decide($r, 'docente.italiano')->assertForbidden();
        $this->come('vicedirigente');
        $this->get("/moduli/richieste/{$r->id}")->assertOk()->assertSee('in attesa')->assertDontSee('Decidi senza attendere');
        $this->decide($r, 'vicedirigente')->assertSessionHasNoErrors();
        $this->assertSame('accolta', $r->fresh()->stato);
        // Decisa, la cambia solo la dirigenza.
        $this->decide($r, 'docente.italiano', ['esito' => 'respinta', 'nota' => 'No'])->assertForbidden();
        $this->decide($r, 'dirigente', ['esito' => 'respinta', 'nota' => 'Errore'])->assertSessionHasNoErrors();
        $this->assertSame('respinta', $r->fresh()->stato);
    }

    public function test_tutto_il_consiglio_e_basta_un_rifiuto(): void
    {
        $this->regole('uscita', ['docenti' => 'consiglio']);
        $r = $this->chiede('uscita');
        $attesi = $r->approvazioni()->with('user')->get()->pluck('user.username');
        $this->assertGreaterThan(2, $attesi->count());
        $this->decide($r, $attesi[0])->assertSessionHasNoErrors();
        $this->decide($r, $attesi[1], ['esito' => 'respinta', 'nota' => 'Verifica in classe'])->assertSessionHasNoErrors();
        $this->assertSame('respinta', $r->fresh()->stato);
        $this->decide($r, $attesi[2])->assertForbidden();
        // La dirigenza può non attendere; in un gruppo di richieste però vale solo la propria approvazione.
        $r = $this->chiede('uscita', ['dal' => '2026-12-14']);
        $this->come('dirigente');
        $this->post('/moduli/richieste/insieme', ['azione' => 'accolta', 'richieste' => [$r->id]]);
        $this->assertSame('inviata', $r->fresh()->stato);
        $this->decide($r, 'dirigente')->assertStatus(422);
        $this->decide($r, 'dirigente', ['esito' => 'accolta', 'per_tutti' => 1])->assertSessionHasNoErrors();
        $this->assertSame('accolta', $r->fresh()->stato);
    }

    public function test_docenti_delle_ore_perse_e_supplente(): void
    {
        $classe = Alunno::find(4)->classe;
        $d = fn ($n) => User::firstWhere('username', $n)->docente;
        OrarioLezione::whereIn('cattedra_id', Cattedra::where('classe_id', $classe->id)->select('id'))->delete();
        $cattedra = fn (Docente $x) => Cattedra::where('classe_id', $classe->id)->where('docente_id', $x->id)->first();
        OrarioLezione::create(['cattedra_id' => $cattedra($d('docente.italiano'))->id, 'giorno' => 5, 'ora' => 2]);
        $l = OrarioLezione::create(['cattedra_id' => $cattedra($d('docente.scienze'))->id, 'giorno' => 5, 'ora' => 5]);
        $this->regole('uscita', ['docenti' => 'ore']);
        $r = $this->chiede('uscita');
        $chi = fn () => $r->approvazioni()->with('user')->get()->pluck('user.username')->sort()->values()->all();
        $this->assertSame(['docente.scienze'], $chi());
        $s = SupplenzaOraria::create(['data' => '2026-12-11', 'ora' => 5, 'classe_id' => $classe->id, 'cattedra_id' => $l->cattedra_id, 'docente_assente_id' => $d('docente.scienze')->id, 'supplente_id' => $d('docente.arte')->id, 'tipo' => 'disposizione']);
        $this->assertSame(['docente.arte'], $chi());
        $s->delete();
        $this->assertSame(['docente.scienze'], $chi());
        SupplenzaOraria::create($s->only(['data', 'ora', 'classe_id', 'cattedra_id', 'docente_assente_id', 'supplente_id', 'tipo']));
        $this->come('docente.arte');
        $this->get('/moduli/richieste?vista=gestione')->assertOk()->assertSee('Uscita anticipata');
        $this->decide($r, 'docente.arte')->assertSessionHasNoErrors();
        $this->assertSame('accolta', $r->fresh()->stato);
    }

    public function test_quelle_permanenti_seguono_tutto_l_iter_e_si_vedono_nella_scheda(): void
    {
        $this->regole('deroga', []);
        $dati = ['dal' => '2026-12-10', 'al' => '2027-06-08', 'verso' => 'entrata', 'ora' => 2, 'risposte' => ['motivo' => 'Autobus', 'impegno' => '1']];
        $r = $this->chiede('deroga', $dati);
        $this->assertSame(1, $r->protocolli()->count());
        $a = Alunno::find(4);
        $a->update(['telefono' => '333 1112223', 'luogo_nascita' => 'Velletri']);
        $url = "/registro/{$a->classe->id}/studenti/4";
        $this->decide($r, 'segreteria')->assertForbidden();
        $this->come('docente.scienze');
        $this->get("/registro/{$a->classe->id}")->assertOk()->assertSee($url);
        $this->get($url, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('Velletri')->assertSee('333 1112223')->assertSee('Nessuna approvata')->assertDontSee('<html', false);
        $this->decide($r, 'vicedirigente')->assertSessionHasNoErrors();
        $this->assertSame('accolta', $r->fresh()->stato);
        $this->assertSame(2, $r->protocolli()->count());
        $this->come('docente.scienze');
        $this->get($url)->assertOk()->assertSee('Entra alla 2ª ora')->assertDontSee('Autobus');
        $altra = Alunno::all()->first(fn ($x) => $x->classe && $x->classe->id !== $a->classe->id);
        $this->get("/registro/{$a->classe->id}/studenti/{$altra->id}")->assertForbidden();
        $this->come('genitore4');
        $this->get($url)->assertForbidden();
    }
}
