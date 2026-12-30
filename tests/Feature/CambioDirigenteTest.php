<?php

namespace Tests\Feature;

use App\Enums\Ruolo;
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
