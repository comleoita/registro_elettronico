<?php

namespace Tests\Feature;

use App\Models\Elezioni\Elezione;
use App\Models\Fsl\Convenzione;
use App\Models\Incarico;
use App\Models\Modello;
use App\Models\User;
use App\Services\AnteprimaModello;
use App\Services\DecretiIncarico;
use App\Services\StampeElezioni;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Più modelli per lo stesso documento e PDF di prova con dati inventati. */
class ModelliTest extends TestCase
{
    private function altro(string $tipo, string $testo): Modello
    {
        return Modello::create(['tipo' => $tipo, 'nome' => 'Secondo modello', 'testo' => $testo, 'originale' => $testo]);
    }

    public function test_il_secondo_modello_non_sostituisce_il_principale(): void
    {
        $this->come('dirigente');
        $primo = Modello::predefinito('decreto_incarico');
        $this->get('/modelli')->assertOk()->assertSee('Crea un altro modello')->assertDontSee('Usa come principale');
        $this->post("/modelli/{$primo->id}/duplica")->assertRedirect();
        $nuovo = Modello::latest('id')->first();
        $this->assertSame([$primo->tipo, $primo->testo], [$nuovo->tipo, $nuovo->testo]);
        $this->assertTrue(Modello::predefinito('decreto_incarico')->is($primo));

        $this->get('/modelli')->assertSee('Usa come principale');
        $this->post("/modelli/{$nuovo->id}/principale")->assertRedirect();
        $this->assertTrue(Modello::predefinito('decreto_incarico')->is($nuovo));
        $this->post("/modelli/{$primo->id}/principale");
        $this->assertTrue(Modello::predefinito('decreto_incarico')->is($primo));
        $this->assertSame(1, Modello::generali('decreto_incarico')->where('principale', true)->count());

        $this->come('segreteria');
        $this->post("/modelli/{$nuovo->id}/principale")->assertForbidden();
        $this->post("/modelli/{$nuovo->id}/anteprima", ['testo' => 'x'])->assertForbidden();
    }

    public function test_ogni_modello_ha_l_anteprima_senza_salvare_nulla(): void
    {
        $this->come('dirigente');
        $conta = fn () => [DB::table('protocollo_registrazioni')->count(), DB::table('log_attivita')->count(), DB::table('certificati')->count(), DB::table('elezioni')->count(), DB::table('versioni_testo')->count()];
        $prima = $conta();
        foreach (Modello::TIPI as $tipo => $x) {
            $m = Modello::predefinito($tipo);
            $comuni = array_keys(Modello::COMUNI);
            $this->assertSame([], array_values(array_diff(array_keys(Modello::segnaposto($tipo)), array_keys(app(AnteprimaModello::class)->valori($tipo)), $comuni)), $tipo);
            $r = $this->post("/modelli/{$m->id}/anteprima", ['testo' => $m->testo.'<p>Riga non ancora salvata</p>'])->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertStringStartsWith('inline', $r->headers->get('content-disposition'), $tipo);
            $this->assertStringStartsWith('%PDF', $r->getContent(), $tipo);
            if ($dove = getenv('ANTEPRIME')) {
                file_put_contents("$dove/$tipo.pdf", $r->getContent());
            }
            $this->assertStringNotContainsString('Riga non ancora salvata', $m->fresh()->testo);
        }
        $this->assertSame($prima, $conta());
        $this->get('/modelli/'.Modello::predefinito('verbale')->id)->assertSee('data-anteprima', false);
    }

    public function test_si_sceglie_il_modello_quando_si_prepara_il_documento(): void
    {
        $this->come('dirigente');
        $this->get('/certificati/nuovo?esterno=1&tipo=servizio')->assertOk()->assertDontSee('name="modello_id"', false);
        $m = $this->altro('certificato_servizio', '<p>Testo speciale per [persona]</p>');
        $this->get('/certificati/nuovo?esterno=1&tipo=servizio')->assertOk()->assertSee('name="modello_id"', false)->assertDontSee('Testo speciale');
        $this->get("/certificati/nuovo?esterno=1&tipo=servizio&modello_id={$m->id}")->assertOk()->assertSee('Testo speciale');

        // Il decreto resta sul modello scelto anche se si prepara di nuovo.
        $m = $this->altro('decreto_incarico', '<p>Nomina speciale di [nominativo]</p>');
        $u = User::where('ruolo', 'docente')->where('attivo', true)->first();
        $base = ['tipo' => 'altro', 'titolo' => 'Referente prove', 'persone' => [$u->id], 'dal' => '2026-12-10'];
        $this->post('/incarichi', $base + ['modello_id' => $m->id])->assertSessionHasNoErrors();
        $i = Incarico::latest('id')->first();
        $this->assertStringContainsString('Nomina speciale di '.$u->nominativo, $i->decreto);
        app(DecretiIncarico::class)->emetti(collect([$i]), false, false);
        $this->assertStringContainsString('Nomina speciale', $i->fresh()->decreto);
        $this->delete("/modelli/{$m->id}")->assertSessionHasErrors();
        $this->post('/incarichi', $base + ['modello_id' => Modello::predefinito('verbale')->id])->assertSessionHasErrors('modello_id');

        $m = $this->altro('manifesto_elezione', '<p>Manifesto speciale</p>');
        $e = Elezione::firstOrFail();
        $this->assertStringNotContainsString('speciale', app(StampeElezioni::class)->manifesto($e));
        $e->update(['modelli' => ['manifesto_elezione' => $m->id]]);
        $this->assertStringContainsString('Manifesto speciale', app(StampeElezioni::class)->manifesto($e->fresh()));
        $this->assertTrue($m->inUso());

        $m = $this->altro('convenzione_fsl', '<p>Convenzione speciale con [struttura]</p>');
        $c = Convenzione::firstOrFail();
        $this->post("/scuola-lavoro/strutture/{$c->struttura_id}/convenzioni", ['dal' => '2026-12-10', 'al' => '2027-12-10', 'modello_id' => $m->id])->assertSessionHasNoErrors();
        $this->assertStringContainsString('Convenzione speciale', Convenzione::latest('id')->first()->testo);
        $this->altro('lettera_credenziali', '<p>Lettera</p>');
        $this->get('/utenti/lettere')->assertOk()->assertSee('Modello della lettera');
        foreach (Elezione::MODELLI as $t) {
            $this->altro($t, '<p>Altro</p>');
        }
        $this->get('/elezioni/nuova?tipo=classe')->assertOk()->assertSee('name="modelli[verbale_elezione]"', false);
    }
}
