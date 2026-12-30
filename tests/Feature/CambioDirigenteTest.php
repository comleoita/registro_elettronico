<?php

namespace Tests\Feature;

use App\Enums\Ruolo;
use App\Models\Circolare;
use App\Models\Impostazione;
use App\Models\User;
use App\Support\CodiceFiscale;
use Tests\TestCase;

class CambioDirigenteTest extends TestCase
{
    private function dati(array $altro = []): array
    {
        return $altro + ['cognome' => 'Nuovi', 'nome' => 'Piera', 'codice_fiscale' => $this->fiscale('Nuovi', 'Piera', '1970-01-01', 'F'), 'atto' => 'Decreto USR n. 12', 'password_attuale' => 'Registro2026'];
    }

    public function test_la_segreteria_registra_il_nuovo_dirigente_e_il_vecchio_esce_al_primo_accesso(): void
    {
        $vecchio = User::firstWhere('username', 'dirigente');
        $vice = User::firstWhere('username', 'vicedirigente');
        $u = $this->come('segreteria');
        $this->get('/utenti')->assertSee('Cambio del dirigente');
        $this->get('/utenti/cambio-dirigente')->assertOk()->assertSee($vecchio->nominativo);
        // Non per sé, non con il codice di un altro, non senza password.
        $this->post('/utenti/cambio-dirigente', $this->dati(['cognome' => $u->cognome, 'nome' => $u->nome, 'codice_fiscale' => $u->fiscale()]))->assertSessionHasErrors('codice_fiscale');
        $this->post('/utenti/cambio-dirigente', $this->dati(['codice_fiscale' => $vice->fiscale()]))->assertSessionHasErrors('codice_fiscale');
        $this->post('/utenti/cambio-dirigente', $this->dati(['codice_fiscale' => CodiceFiscale::calcola('Altra', 'Persona', 'F', '1970-01-01', 'H501')]))->assertSessionHasErrors('codice_fiscale');
        $this->post('/utenti/cambio-dirigente', $this->dati(['password_attuale' => 'sbagliata']))->assertSessionHasErrors('password_attuale');
        $this->assertSame(1, User::where('ruolo', Ruolo::Dirigente)->count());

        $this->post('/utenti/cambio-dirigente', $this->dati())->assertSessionHasNoErrors();
        [$nome, $password] = session('credenziali');
        $nuovo = User::firstWhere('username', $nome);
        $this->assertSame([true, true, true], [$nuovo->dirigente(), $nuovo->cambio_password, $vecchio->fresh()->attivo]);
        foreach ([$vecchio, $vice] as $x) {
            $this->assertDatabaseHas('avvisi', ['user_id' => $x->id, 'titolo' => 'È stato registrato un nuovo dirigente scolastico']);
        }
        $this->post('/utenti/cambio-dirigente', $this->dati())->assertSessionHasErrors('cognome');

        $this->post('/logout');
        $this->post('/login', ['username' => $nome, 'password' => $password])->assertRedirect();
        $this->assertAuthenticatedAs($nuovo);
        $this->assertFalse($vecchio->fresh()->attivo);
        $this->assertNull(impostazione('cambio_dirigente'));
        $this->assertSame(['Piera Nuovi', 'Prof.ssa Livia Dirigente'], [nome_dirigente(now()->addMinute()), nome_dirigente(now()->subDay())]);
        $this->post('/logout');
        $this->post('/login', ['username' => 'dirigente', 'password' => 'Registro2026'])->assertSessionHasErrors('username');
    }

    public function test_chi_e_avvisato_puo_annullare(): void
    {
        $this->come('segreteria');
        $this->post('/utenti/cambio-dirigente', $this->dati())->assertSessionHasNoErrors();
        [$nome, $password] = session('credenziali');
        $this->come('vicedirigente');
        $this->get('/utenti/cambio-dirigente')->assertOk()->assertSee('Decreto USR n. 12');
        $this->post('/utenti/cambio-dirigente/annulla')->assertSessionHas('ok');
        $this->post('/logout');
        $this->post('/login', ['username' => $nome, 'password' => $password])->assertSessionHasErrors('username');
        $this->assertTrue(User::firstWhere('username', 'dirigente')->attivo);
    }

    public function test_i_documenti_restano_a_nome_di_chi_era_in_servizio(): void
    {
        $u = $this->come('dirigente');
        $dati = ['istituto_nome' => 'Giovanni Esempio', 'sito_tipo' => 'Istituto di Istruzione Superiore'];
        $c = Circolare::create(['anno_scolastico_id' => anno_corrente()->id, 'tipo' => 'circolare', 'numero' => 990, 'titolo' => 'Prova', 'testo' => '<p>Testo</p>', 'autore_id' => $u->id, 'pubblicata_il' => now()->subMonth()]);
        $firma = fn () => view('pdf.circolare', ['circolare' => $c->fresh(), 'pubblico' => 'Tutti', 'senzaNumero' => true])->render();

        // Un nome diverso senza dire perché non si salva.
        $this->put('/impostazioni/istituto', $dati + ['istituto_dirigente' => 'Marco Nuovi'])->assertSessionHasErrors('dirigente_cambio');
        $this->put('/impostazioni/istituto', $dati + ['istituto_dirigente' => 'Marco Nuovi', 'dirigente_cambio' => 'nuovo'])->assertSessionHasErrors('dirigente_dal');
        $this->put('/impostazioni/istituto', $dati + ['istituto_dirigente' => ''])->assertSessionHasErrors('istituto_dirigente');
        $this->assertSame('Prof.ssa Livia Dirigente', nome_dirigente());

        // Correzione: cambia anche sui documenti già fatti.
        $this->put('/impostazioni/istituto', $dati + ['istituto_dirigente' => 'Prof.ssa Lidia Dirigente', 'dirigente_cambio' => 'correzione'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('Prof.ssa Lidia Dirigente', $firma());
        $this->assertStringContainsString('Istituto di Istruzione Superiore Giovanni Esempio', $firma());

        // Nuovo dirigente: quelli di prima restano com'erano.
        $dal = today()->subDays(3);
        $this->put('/impostazioni/istituto', $dati + ['istituto_dirigente' => 'Marco Nuovi', 'dirigente_cambio' => 'nuovo', 'dirigente_dal' => $dal->format('Y-m-d')])->assertSessionHasNoErrors();
        $this->assertStringContainsString('Prof.ssa Lidia Dirigente', $firma());
        $this->assertStringNotContainsString('Marco Nuovi', $firma());
        $this->assertSame(['Marco Nuovi', 'Marco Nuovi', 'Prof.ssa Lidia Dirigente'], [nome_dirigente(), nome_dirigente($dal), nome_dirigente($dal->copy()->subSecond())]);

        // Anche il nome di un dirigente precedente si può correggere.
        $this->get('/impostazioni/istituto')->assertOk()->assertSee('Prof.ssa Lidia Dirigente')->assertSee('Marco Nuovi');
        $this->put('/impostazioni/istituto', $dati + ['istituto_dirigente' => 'Marco Nuovi', 'precedenti' => [['nome' => 'Livia Dirigente', 'al' => $dal->copy()->subDay()->format('Y-m-d')], ['nome' => '', 'al' => '']]])->assertSessionHasNoErrors();
        $this->assertStringContainsString('Livia Dirigente', $firma());
    }

    public function test_il_tipo_di_scuola_non_si_ripete_nel_nome(): void
    {
        foreach ([['Giovanni Esempio', 'Liceo scientifico', 'Liceo scientifico Giovanni Esempio'], ['Liceo Scientifico "Esempio"', 'Liceo scientifico', 'Liceo Scientifico "Esempio"'], ['Liceo Esempio', null, 'Liceo Esempio']] as [$nome, $tipo, $atteso]) {
            Impostazione::scrivi('istituto_nome', $nome);
            Impostazione::scrivi('sito_tipo', $tipo);
            $this->assertSame($atteso, nome_scuola());
        }
    }

    public function test_solo_dirigenza_e_segreteria(): void
    {
        foreach (['docente.italiano', 'studente1', 'genitore1'] as $chi) {
            $this->come($chi);
            $this->get('/utenti/cambio-dirigente')->assertForbidden();
            $this->post('/utenti/cambio-dirigente', $this->dati())->assertForbidden();
            $this->post('/utenti/cambio-dirigente/annulla')->assertForbidden();
        }
    }
}
