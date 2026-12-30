<?php

namespace Tests\Feature;

use App\Models\Avviso;
use App\Models\Protocollo\Assegnazione;
use App\Models\Protocollo\Attesa;
use App\Models\Protocollo\Emergenza;
use App\Models\Protocollo\Raccomandata;
use App\Models\Protocollo\Registrazione;
use App\Models\User;
use App\Services\Contrassegno;
use App\Services\Protocollo;
use App\Support\GiorniLavorativi;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Assegnazioni rifiutate, gare in busta chiusa, ritardi, raccomandate ed emergenza. */
class ProtocolloCompletoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
    }

    private function registra(string $verso = 'entrata', array $o = []): Registrazione
    {
        return app(Protocollo::class)->registra($verso, 'Lettera di prova', [['nome' => 'lettera.txt', 'mime' => 'text/plain', 'contenuto' => 'Testo segreto']], $o + ['corrispondenti' => [['nome' => 'Ditta Rossi']]]);
    }

    public function test_giorni_lavorativi_saltano_feste_e_fine_settimana(): void
    {
        // Da venerdì 4 dicembre a mercoledì 9: lunedì e mercoledì, perché martedì 8 è festa.
        $this->assertSame(2, GiorniLavorativi::passati(Carbon::parse('2026-12-04 18:00'), Carbon::parse('2026-12-09 09:00')));
        $this->assertTrue(GiorniLavorativi::festa(Carbon::parse('2026-04-06')));
        $this->assertFalse(GiorniLavorativi::festa(Carbon::parse('2026-04-07')));
        $this->assertSame(0, GiorniLavorativi::passati(Carbon::parse('2026-12-10'), Carbon::parse('2026-12-10')));
    }

    public function test_chi_riceve_un_documento_lo_rifiuta_o_lo_passa_ad_altri(): void
    {
        $this->come('segreteria');
        $docente = User::where('ruolo', 'docente')->where('attivo', true)->whereNotIn('id', User::where('username', 'segreteria')->pluck('id'))->firstOrFail();
        $altro = User::where('ruolo', 'docente')->where('attivo', true)->where('id', '!=', $docente->id)->firstOrFail();
        $r = $this->registra('entrata', ['persone' => [$docente->id]]);
        $a = $r->assegnazioni()->firstOrFail();
        // Nemmeno la segreteria rifiuta al posto di chi l'ha ricevuto.
        $this->post("/protocollo/assegnazioni/{$a->id}/rifiuta", ['motivo' => 'Prova'])->assertForbidden();

        $this->actingAs($docente);
        $this->get("/protocollo/{$r->id}")->assertOk()->assertSee('Non è per me')->assertSee('Passa ad altri');
        $this->post("/protocollo/assegnazioni/{$a->id}/rifiuta", ['motivo' => ''])->assertSessionHasErrors('motivo');
        $this->post("/protocollo/assegnazioni/{$a->id}/rifiuta", ['motivo' => 'Riguarda la palestra'])->assertRedirect('/protocollo');
        $this->get("/protocollo/{$r->id}")->assertForbidden();
        $this->assertSame(1, Assegnazione::tornate()->count());

        $this->come('segreteria');
        $this->get('/protocollo')->assertOk()->assertSee('Da riassegnare')->assertSee('Riguarda la palestra');
        $this->post("/protocollo/{$r->id}/assegna", ['persone' => [$docente->id], 'per' => 'competenza'])->assertSessionHasNoErrors();
        $this->assertSame(0, Assegnazione::tornate()->count());

        $this->actingAs($docente);
        $a = $r->assegnazioni()->reorder('id', 'desc')->firstOrFail();
        $studente = User::where('ruolo', 'studente')->firstOrFail();
        $this->post("/protocollo/assegnazioni/{$a->id}/riassegna", ['persona' => $studente->id, 'motivo' => 'Prova'])->assertSessionHasErrors('persona');
        $this->post("/protocollo/assegnazioni/{$a->id}/riassegna", ['persona' => $altro->id, 'motivo' => 'Se ne occupa il collega'])->assertRedirect('/protocollo');
        $this->actingAs($altro)->get("/protocollo/{$r->id}")->assertOk()->assertSee('Se ne occupa il collega');
        $this->assertTrue($r->variazioni()->where('cosa', 'assegnazione passata ad altri')->exists());
    }

    public function test_un_documento_riservato_non_si_passa_ad_altri(): void
    {
        $this->come('dirigente');
        [$docente, $altro] = User::where('ruolo', 'docente')->where('attivo', true)->limit(2)->get()->all();
        $a = $this->registra('entrata', ['riservata' => true, 'persone' => [$docente->id]])->assegnazioni()->firstOrFail();
        $this->actingAs($docente)->post("/protocollo/assegnazioni/{$a->id}/riassegna", ['persona' => $altro->id, 'motivo' => 'Prova'])->assertStatus(422);
        $this->assertNull($a->fresh()->tolta_il);
    }

    public function test_le_buste_di_gara_non_si_aprono_prima_del_termine(): void
    {
        $this->come('segreteria');
        $this->post('/protocollo', ['verso' => 'entrata', 'oggetto' => 'Offerta bar', 'corrispondente' => 'Ditta Rossi', 'documenti' => [UploadedFile::fake()->createWithContent('offerta.pdf', '%PDF-1.4 offerta')], 'gara' => 'Servizio bar', 'gara_scade' => '2026-12-15T12:00'])->assertSessionHasNoErrors();
        $r = Registrazione::latest('id')->firstOrFail();
        $d = $r->documenti()->firstOrFail();
        foreach (['segreteria', 'dirigente'] as $chi) {
            $this->come($chi);
            $this->get("/protocollo/documenti/{$d->id}")->assertForbidden();
            $this->get("/protocollo/{$r->id}")->assertOk()->assertSee('Busta chiusa');
        }
        $this->assertFalse(Contrassegno::libero($r));
        $this->post('/protocollo/gare/apri', ['gara' => 'Servizio bar', 'presenti' => 'Commissione'])->assertSessionHasErrors('gara');
        Carbon::setTestNow('2026-12-15 12:30:00');
        $this->get('/protocollo/gare')->assertOk()->assertSee('Apri le buste');
        $this->post('/protocollo/gare/apri', ['gara' => 'Servizio bar', 'presenti' => 'Commissione al completo'])->assertSessionHasNoErrors();
        $this->get("/protocollo/documenti/{$d->id}")->assertOk();
        $this->assertSame('2026-12-15 12:30:00', $r->busta()->first()->aperta_il->format('Y-m-d H:i:s'));
        $this->assertTrue($r->variazioni()->where('cosa', 'busta di gara aperta')->exists());
        $this->assertThrows(fn () => $r->busta()->first()->update(['presenti' => 'Altri']));
    }

    public function test_un_ritardo_va_motivato_e_viene_segnalato(): void
    {
        $this->come('segreteria');
        $dati = ['verso' => 'entrata', 'oggetto' => 'Lettera vecchia', 'corrispondente' => 'Comune', 'arrivata_il' => '2026-12-01'];
        $this->post('/protocollo', $dati)->assertSessionHasErrors('differimento');
        $this->post('/protocollo', $dati + ['differimento' => 'Ufficio chiuso'])->assertSessionHasNoErrors();
        $this->post('/protocollo', ['arrivata_il' => '2026-12-07'] + $dati)->assertSessionHasNoErrors();
        Attesa::create(['chiave' => 'x', 'stato' => 'attesa', 'tentativi' => 0, 'tipo' => 'posta', 'verso' => 'entrata', 'oggetto' => 'Messaggio fermo', 'riservata' => false, 'dati' => ['arrivata_il' => '2026-12-01 09:00:00']]);
        $this->get('/protocollo')->assertOk()->assertSee('giorni lavorativi di ritardo');
        $this->artisan('registro:protocollo')->assertSuccessful();
        $this->assertTrue(Avviso::where('user_id', User::firstWhere('username', 'segreteria')->id)->where('evento', 'protocollo')->where('titolo', 'like', '%ritardo%')->exists());
    }

    public function test_raccomandata_con_ricevuta_di_ritorno(): void
    {
        $this->come('segreteria');
        $r = $this->registra('uscita', ['mezzo' => 'raccomandata']);
        $this->post("/protocollo/{$r->id}/raccomandate", ['destinatario' => 'Ditta Rossi', 'numero' => '123456789012', 'spedita_il' => '2026-11-02'])->assertSessionHasNoErrors();
        $x = Raccomandata::firstOrFail();
        $this->get('/protocollo')->assertSee('Raccomandate senza ricevuta di ritorno');
        $this->put("/protocollo/raccomandate/{$x->id}", ['esito' => 'consegnata', 'esito_il' => '2026-10-30'])->assertSessionHasErrors('esito_il');
        $this->put("/protocollo/raccomandate/{$x->id}", ['esito' => 'consegnata', 'esito_il' => '2026-11-05', 'ricevuta' => UploadedFile::fake()->image('ricevuta.jpg')])->assertSessionHasNoErrors();
        $this->assertSame('consegnata', $x->fresh()->esito);
        $this->assertSame(2, $r->documenti()->count());
        $this->get("/protocollo/{$r->id}")->assertOk()->assertSee('Consegnata il 05/11/2026');
    }

    public function test_emergenza_oltre_24_ore(): void
    {
        $this->come('segreteria');
        $e = Emergenza::create(['causa' => 'Server fermo', 'autorizzazione' => 'Dirigente', 'dal' => '2026-12-08 08:00:00']);
        $this->get('/protocollo')->assertSee('dopo 24 ore serve');
        $this->post("/protocollo/impostazioni/emergenze/{$e->id}/giorno", ['giorno' => '2026-12-01', 'operazioni' => 3])->assertSessionHasErrors('giorno');
        $this->post("/protocollo/impostazioni/emergenze/{$e->id}/giorno", ['giorno' => '2026-12-09', 'operazioni' => 3, 'proroga' => 'Decreto 12'])->assertSessionHasNoErrors();
        $this->assertSame(['2026-12-09' => 3], $e->fresh()->conteggi);
        $this->assertFalse($e->fresh()->oltre());
        $this->get('/protocollo/impostazioni/conservazione')->assertOk()->assertSee('da riportare 3');
    }
}
