<?php

namespace Tests\Feature;

use App\Models\Alunno;
use App\Models\Classe;
use App\Models\DelegaRitiro;
use App\Models\Impostazione;
use App\Models\LogAttivita;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RitiroAlunniTest extends TestCase
{
    private function figlio(): Alunno
    {
        $a = $this->come('genitore1')->alunniSeguiti()->first();
        Classe::whereKey($a->classe->id)->update(['ordine' => 'primaria', 'anno' => 2]);

        return $a->fresh();
    }

    private function dati(array $altro = []): array
    {
        return $altro + ['nominativo' => 'Verdi Nonna', 'legame' => 'nonna', 'documento' => 'Carta di identità XX00000', 'telefono' => '000 111', 'dal' => '2026-12-10', 'al' => '2027-06-10', 'maggiorenne' => 1];
    }

    public function test_la_famiglia_chiede_e_la_segreteria_approva(): void
    {
        $a = $this->figlio();
        $this->come('genitore1');
        $url = "/ritiro-alunni/studenti/{$a->id}";
        $this->post($url, array_diff_key($this->dati(), ['maggiorenne' => 1]))->assertSessionHasErrors('maggiorenne');
        $this->post($url, $this->dati(['al' => '2028-06-10']))->assertSessionHasErrors('al');
        $this->post($url, $this->dati())->assertSessionHasNoErrors();
        $d = DelegaRitiro::sole();
        $this->assertSame('attesa', $d->stato);
        $this->get('/ritiro-alunni')->assertOk()->assertSee('Verdi Nonna')->assertSee('Da approvare');
        $this->put("/ritiro-alunni/deleghe/{$d->id}", ['esito' => 'attiva'])->assertForbidden();

        // Chi è all'uscita vede solo le deleghe valide.
        $ata = User::create(['username' => 'ata.prova', 'cognome' => 'Neri', 'nome' => 'Ada', 'codice_fiscale' => $this->fiscale('Neri', 'Ada'), 'password' => 'x', 'ruolo' => 'ata', 'attivo' => true, 'cambio_password' => false]);
        $this->actingAs($ata)->get("/ritiro-alunni?classe={$a->classe->id}")->assertOk()->assertDontSee('Verdi Nonna');
        $this->come('segreteria');
        $this->put("/ritiro-alunni/deleghe/{$d->id}", ['esito' => 'respinta'])->assertSessionHasErrors('motivo');
        $this->put("/ritiro-alunni/deleghe/{$d->id}", ['esito' => 'attiva'])->assertSessionHasNoErrors();
        $this->put("/ritiro-alunni/deleghe/{$d->id}", ['esito' => 'attiva'])->assertStatus(422);
        $this->actingAs($ata)->get("/ritiro-alunni?classe={$a->classe->id}")->assertOk()->assertSee('Verdi Nonna')->assertSee('XX00000')->assertDontSee('Revoca');
        $this->travelTo('2027-06-11 10:00:00');
        $this->actingAs($ata)->get("/ritiro-alunni?classe={$a->classe->id}")->assertDontSee('Verdi Nonna');
        $this->travelTo(self::OGGI);

        $this->come('genitore1');
        $this->delete("/ritiro-alunni/deleghe/{$d->id}")->assertSessionHasNoErrors();
        $this->assertSame('revocata', $d->fresh()->stato);
        $this->actingAs($ata)->get("/ritiro-alunni?classe={$a->classe->id}")->assertDontSee('Verdi Nonna');
    }

    public function test_dati_cifrati_e_fuori_dal_registro_delle_attivita(): void
    {
        $a = $this->figlio();
        $this->come('segreteria');
        $this->post("/ritiro-alunni/studenti/{$a->id}", $this->dati())->assertSessionHasNoErrors();
        $this->assertSame('attiva', DelegaRitiro::sole()->stato);
        $this->put("/ritiro-alunni/studenti/{$a->id}", ['uscita_autonoma' => 1, 'avviso_ritiro' => 'Non consegnare a Tizio'])->assertSessionHasNoErrors();
        $this->assertTrue($a->fresh()->uscita_autonoma);
        $riga = DB::table('deleghe_ritiro')->first();
        $this->assertStringNotContainsString('XX00000', $riga->documento);
        $this->assertStringNotContainsString('Tizio', DB::table('alunni')->where('id', $a->id)->value('avviso_ritiro'));
        $log = DB::table((new LogAttivita)->getTable())->get()->toJson();
        $this->assertStringNotContainsString($riga->documento, stripslashes($log));
        $this->assertStringNotContainsString('avviso_ritiro', $log);
        $this->get("/ritiro-alunni?classe={$a->classe->id}")->assertOk()->assertSee('Non consegnare a Tizio');
        $this->get("/studenti/{$a->id}")->assertOk()->assertSee('chi può ritirarlo');
        // La famiglia non legge l'avvertenza.
        $this->come('genitore1');
        $this->get('/ritiro-alunni')->assertOk()->assertDontSee('Tizio');
    }

    public function test_ognuno_solo_le_sue_classi_e_i_suoi_figli(): void
    {
        $a = $this->figlio();
        $altro = Alunno::whereNotIn('id', $this->come('genitore1')->alunniSeguiti()->pluck('id'))->whereHas('iscrizioni', fn ($q) => $q->where('classe_id', '!=', $a->classe->id))->first();
        Classe::whereKey($altro->classe->id)->update(['ordine' => 'primaria']);
        $this->post("/ritiro-alunni/studenti/{$altro->id}", $this->dati())->assertForbidden();
        $this->put("/ritiro-alunni/studenti/{$a->id}", ['uscita_autonoma' => 1])->assertForbidden();
        $d = $altro->delegheRitiro()->create(array_diff_key($this->dati(), ['maggiorenne' => 1]) + ['stato' => 'attiva']);
        $this->delete("/ritiro-alunni/deleghe/{$d->id}")->assertForbidden();
        $this->come('studente1');
        $this->get('/ritiro-alunni')->assertForbidden();

        $docente = $this->come('docente.italiano');
        Classe::correnti()->update(['ordine' => 'primaria']);
        $sue = $docente->cattedreAttive()->pluck('classe_id');
        $estranea = Classe::correnti()->whereNotIn('id', $sue)->get()->first(fn ($c) => ! $docente->coordina($c));
        $r = $this->get("/ritiro-alunni?classe={$estranea->id}")->assertOk();
        $this->assertNotSame($estranea->id, $r->viewData('classe')->id);
        $this->post("/ritiro-alunni/studenti/{$a->id}", $this->dati())->assertForbidden();
    }

    public function test_alle_superiori_la_pagina_non_c_e(): void
    {
        Impostazione::scrivi('istituto_tipo', 'secondo_grado');
        foreach (['dirigente', 'docente.italiano', 'genitore1'] as $u) {
            $this->come($u);
            $this->get('/ritiro-alunni')->assertForbidden();
            $this->get('/')->assertDontSee('Ritiro degli alunni');
        }
    }
}
