<?php

namespace Tests\Feature;

use App\Enums\Ruolo;
use App\Models\Alunno;
use App\Models\Genitore;
use App\Models\Impostazione;
use App\Models\User;
use App\Services\Credenziali;
use Tests\TestCase;

class NomiUtenteTest extends TestCase
{
    public function test_nome_punto_cognome_con_cifra_progressiva(): void
    {
        $c = app(Credenziali::class);
        $crea = fn (string $cognome, string $nome) => $c->genera(Alunno::create(['cognome' => $cognome, 'nome' => $nome, 'codice_fiscale' => $this->fiscale($cognome, $nome)]))[0]->username;
        $this->assertSame(['mario.rossi', 'mario.rossi2', 'mario.rossi3'], [$crea('Rossi', 'Mario'), $crea('Rossi', 'Mario'), $crea('Rossi', 'Mario')]);
        $this->assertSame('nicolo.dangelo', $crea("D'Angelo", 'Nicolò'));
        $this->assertSame('annamaria.desantis', $crea('De Santis', 'Anna Maria'));
    }

    public function test_uniforma_le_utenze_esistenti(): void
    {
        $docente = User::firstWhere('username', 'docente.italiano');
        $studente = User::firstWhere('username', 'studente1');
        User::create(['username' => 'clara.manzi', 'cognome' => 'Altra', 'nome' => 'Persona', 'ruolo' => Ruolo::Segreteria, 'password' => 'x']);
        $this->artisan('registro:nomi-utente --prova')->assertSuccessful();
        $this->assertSame('docente.italiano', $docente->fresh()->username);
        $this->artisan('registro:nomi-utente')->assertSuccessful();
        // Il nome è già preso da un'altra persona: si aggiunge la cifra.
        $this->assertSame('clara.manzi2', $docente->fresh()->username);
        $this->assertStringContainsString('.', $studente->fresh()->username);
        $this->assertSame($docente->password, $docente->fresh()->password);
        $this->assertNotNull(User::firstWhere('username', 'dirigente'));
        $this->assertSame(0, User::where('username', 'like', 'studente%')->orWhere('username', 'like', 'genitore%')->count());
        $this->artisan('registro:nomi-utente')->expectsOutput('Utenze rinominate: 0.')->assertSuccessful();
        $this->post('/login', ['username' => 'clara.manzi2', 'password' => 'Registro2026'])->assertRedirect('/');
        $this->assertAuthenticatedAs($docente->fresh());
    }

    public function test_genitori_con_il_nome_del_figlio(): void
    {
        $c = app(Credenziali::class);
        $figlio = Alunno::create(['cognome' => 'Rossi', 'nome' => 'Mario', 'data_nascita' => '2010-01-01']);
        $piccolo = Alunno::create(['cognome' => 'Rossi', 'nome' => 'Anna', 'data_nascita' => '2012-01-01']);
        $madre = Genitore::create(['cognome' => 'Verdi', 'nome' => 'Lucia', 'codice_fiscale' => $this->fiscale('Verdi', 'Lucia', '1980-01-01', 'F')]);
        $padre = Genitore::create(['cognome' => 'Rossi', 'nome' => 'Paolo', 'codice_fiscale' => $this->fiscale('Rossi', 'Paolo', '1980-01-01')]);
        $madre->alunni()->attach([$piccolo->id, $figlio->id]);
        $padre->alunni()->attach($figlio->id);
        $this->assertSame(['gen1.mario.rossi', 'gen2.mario.rossi'], [$c->genera($madre)[0]->username, $c->genera($padre)[0]->username]);
    }

    public function test_accesso_con_email_o_codice_fiscale_e_piu_profili(): void
    {
        $genitore = User::firstWhere('username', 'genitore1');
        $docente = User::firstWhere('username', 'docente.italiano');
        $genitore->forceFill(['email' => 'Famiglia@example.org', 'codice_fiscale' => 'VRDLCU80A41H501K'])->save();
        $this->post('/login', ['username' => 'famiglia@example.org', 'password' => 'Registro2026'])->assertRedirect('/');
        $this->assertAuthenticatedAs($genitore);
        $this->get('/accesso/profili')->assertNotFound();
        $this->post('/logout');
        $this->post('/login', ['username' => 'vrdlcu80a41h501k', 'password' => 'sbagliata'])->assertSessionHasErrors('username');
        $this->post('/login', ['username' => 'vrdlcu80a41h501k', 'password' => 'Registro2026'])->assertRedirect('/');
        $this->post('/logout');

        // Stessa persona, due utenze: con la stessa password sceglie, da dentro passa dall'una all'altra.
        $docente->forceFill(['codice_fiscale' => 'VRDLCU80A41H501K'])->save();
        $this->post('/login', ['username' => 'VRDLCU80A41H501K', 'password' => 'Registro2026'])->assertRedirect('/accesso/scelta');
        $this->post('/accesso/scelta', ['utente' => $genitore->id])->assertRedirect('/');
        $this->assertAuthenticatedAs($genitore);
        $this->get('/accesso/profili')->assertOk()->assertSee($docente->username);
        $this->post('/accesso/profili', ['utente' => $docente->id, 'password' => 'sbagliata'])->assertSessionHasErrors('password');
        $this->post('/accesso/profili', ['utente' => User::firstWhere('username', 'dirigente')->id, 'password' => 'Registro2026'])->assertForbidden();
        $this->post('/accesso/profili', ['utente' => $docente->id, 'password' => 'Registro2026'])->assertRedirect('/');
        $this->assertAuthenticatedAs($docente);
    }

    public function test_diritti_dello_studente_maggiorenne(): void
    {
        $a = Alunno::find(25);
        $this->assertTrue($a->maggiorenne());
        $studente = $a->user;
        $genitore = $a->genitori()->first()->user;
        $this->assertTrue($a->rappresentatoDa($studente) && $a->rappresentatoDa($genitore));
        Impostazione::scrivi('maggiorenni_genitori', '0');
        $this->assertFalse($a->rappresentatoDa($genitore->fresh()));
        $this->actingAs($genitore)->get("/famiglia/{$a->id}/assenze")->assertOk();
        $minorenne = Alunno::find(1);
        $this->assertFalse($minorenne->rappresentatoDa($minorenne->user));
    }
}
