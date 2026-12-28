<?php

namespace Tests\Feature;

use App\Enums\Ruolo;
use App\Http\Middleware\ControllaUtente;
use App\Models\Alunno;
use App\Models\Classe;
use App\Models\User;
use App\Services\DestinatariCircolare;
use App\Support\VociMenu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Collaboratori scolastici e tecnici: ricevono circolari e convocazioni, ma non vedono i dati degli studenti. */
class CollaboratoriTest extends TestCase
{
    private function crea(): User
    {
        $this->come('segreteria');
        $this->post('/utenti', ['cognome' => 'Bruni', 'nome' => 'Carla', 'codice_fiscale' => $this->fiscale('Bruni', 'Carla', '1970-01-01', 'F'), 'ruolo' => 'ata'])->assertSessionHasNoErrors();
        $u = User::where('ruolo', Ruolo::Ata)->firstOrFail();
        $u->update(['cambio_password' => false]);

        return $u;
    }

    public function test_la_segreteria_crea_solo_utenze_di_collaboratori(): void
    {
        $u = $this->crea();
        $this->assertSame('carla.bruni', $u->username);
        $this->get('/utenti')->assertOk()->assertSee('Collaboratore scolastico o tecnico');
        $this->post('/utenti', ['cognome' => 'Neri', 'nome' => 'Ugo', 'codice_fiscale' => $this->fiscale('Neri', 'Ugo', '1970-01-01'), 'ruolo' => 'segreteria'])->assertForbidden();
    }

    public function test_riceve_le_circolari_del_personale_ata(): void
    {
        $u = $this->crea();
        $ids = fn ($g) => app(DestinatariCircolare::class)->utenti(collect([(object) ['gruppo' => $g, 'riferimento_id' => null]]));
        $this->assertTrue($ids('ata')->contains($u->id));
        $this->assertTrue($ids('collaboratori')->contains($u->id));
        $this->assertFalse($ids('segreteria')->contains($u->id));
        $this->come('dirigente');
        $this->post('/circolari', ['tipo' => 'circolare', 'titolo' => 'Turni di pulizia', 'testo' => '<p>Testo</p>', 'destinatari' => ['collaboratori'], 'richiede_conferma' => 1, 'azione' => 'pubblica'])->assertSessionHasNoErrors();
        $c = $u->circolari()->firstOrFail();
        $this->actingAs($u->fresh());
        $this->get('/')->assertOk()->assertSee('Turni di pulizia');
        $this->get("/circolari/{$c->id}")->assertOk();
        $this->post(route('circolari.rispondi', $c))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertNotNull($u->circolari()->first()->pivot->confermata_il);
        foreach (VociMenu::per($u) as $v) {
            $this->assertSame(200, $this->get($v['url'])->getStatusCode(), $v['url']);
        }
    }

    public function test_tutte_le_altre_pagine_sono_chiuse(): void
    {
        $u = $this->crea();
        $aperte = (new \ReflectionClassConstant(ControllaUtente::class, 'PAGINE_ATA'))->getValue();
        $this->actingAs($u);
        $chiuse = 0;
        foreach (Route::getRoutes() as $r) {
            if (! in_array('GET', $r->methods(), true) || str_contains($r->uri(), '{') || ! in_array('auth', $r->gatherMiddleware(), true) || $r->named('firma-tessera.*', ...$aperte)) {
                continue;
            }
            $stato = $this->get('/'.$r->uri())->getStatusCode();
            $this->assertSame(403, $stato, $r->uri());
            $chiuse++;
        }
        $this->assertGreaterThan(60, $chiuse);
        $classe = Classe::correnti()->first();
        foreach (["/classi/{$classe->id}", "/registro/{$classe->id}", '/studenti/'.Alunno::first()->id, "/scuola-lavoro/classi/{$classe->id}"] as $p) {
            $this->assertContains($this->get($p)->getStatusCode(), [403, 404], $p);
        }
        foreach (['agenda' => true, 'alunni/1' => true, 'corsi' => true, 'circolari' => false, 'io' => false] as $p => $chiusa) {
            $this->assertSame($chiusa, ControllaUtente::apiChiusa($u, Request::create("/api/v1/$p")), $p);
        }
    }
}
