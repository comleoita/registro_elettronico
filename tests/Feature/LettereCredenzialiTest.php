<?php

namespace Tests\Feature;

use App\Jobs\InviaCredenziali;
use App\Mail\Messaggio;
use App\Models\Alunno;
use App\Models\Classe;
use App\Models\ConsegnaCredenziali;
use App\Models\Genitore;
use App\Models\Impostazione;
use App\Models\Modello;
use App\Models\Sso\Applicazione;
use App\Models\User;
use App\Services\LettereCredenziali;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Once;
use ReflectionMethod;
use Tests\TestCase;

class LettereCredenzialiTest extends TestCase
{
    private function lettere(): LettereCredenziali
    {
        return app(LettereCredenziali::class);
    }

    private function conPosta(): void
    {
        config(['mail.default' => 'array']);
    }

    public function test_solo_segreteria_e_dirigenza(): void
    {
        foreach (['docente.italiano', 'studente1', 'genitore1'] as $u) {
            $this->come($u);
            $this->get('/utenti/lettere')->assertForbidden();
            foreach (['stampa', 'invia', 'ferma'] as $a) {
                $this->post("/utenti/lettere/$a", ['chi' => 'studenti'])->assertForbidden();
            }
        }
        foreach (['segreteria', 'vicedirigente', 'dirigente'] as $u) {
            $this->come($u);
            $this->get('/utenti/lettere?chi=studenti&quali=tutti')->assertOk()->assertSee('Stampa tutte');
        }
    }

    public function test_stampa_crea_le_utenze_e_non_ripete_chi_ha_gia_la_lettera(): void
    {
        $classe = Classe::find(1);
        $nuovo = Alunno::create(['cognome' => 'Terzo', 'nome' => 'Nuovo', 'codice_fiscale' => $this->fiscale('Terzo', 'Nuovo')]);
        $nuovo->iscrizioni()->create(['classe_id' => 1, 'dal' => '2026-09-14']);
        $gia = $classe->alunniIl()->first(fn ($a) => $a->user_id)->user;
        $gia->forceFill(['ultimo_accesso' => now()])->saveQuietly();
        $vecchia = $gia->fresh()->password;
        $this->come('segreteria');
        $r = $this->post('/utenti/lettere/stampa', ['chi' => 'studenti', 'classi' => [1]])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $u = $nuovo->fresh()->user;
        $this->assertSame('nuovo.terzo', $u->username);
        $this->assertTrue($u->cambio_password);
        // Chi usa già il registro conserva la sua password.
        $this->assertSame($vecchia, $gia->fresh()->password);
        $this->assertSame($classe->alunniIl()->count() - 1, ConsegnaCredenziali::where('stato', 'stampata')->count());
        $this->post('/utenti/lettere/stampa', ['chi' => 'studenti', 'classi' => [1]])->assertSessionHasErrors();
        $prima = $u->password;
        $this->post('/utenti/lettere/stampa', ['chi' => 'studenti', 'classi' => [1], 'quali' => 'mai_entrati'])->assertOk();
        $this->assertNotSame($prima, $u->fresh()->password);
        $this->assertSame($vecchia, $gia->fresh()->password);
        $this->post('/utenti/lettere/stampa', ['chi' => 'studenti', 'classi' => [1], 'quali' => 'tutti'])->assertOk();
        $this->assertNotSame($vecchia, $gia->fresh()->password);
    }

    public function test_un_genitore_con_due_figli_ha_una_sola_lettera(): void
    {
        $g = Genitore::whereHas('alunni')->firstOrFail();
        foreach ([1, 2] as $c) {
            $a = Alunno::create(['cognome' => $g->cognome, 'nome' => "Figlio$c", 'codice_fiscale' => $this->fiscale($g->cognome, "Figlio$c")]);
            $a->iscrizioni()->create(['classe_id' => $c, 'dal' => '2026-09-14']);
            $g->alunni()->attach($a->id);
        }
        $righe = $this->lettere()->destinatari('genitori', [], 'tutti')->filter(fn ($r) => $r->persona->is($g));
        $this->assertCount(1, $righe);
        $this->assertGreaterThanOrEqual(2, $righe->first()->figli->count());
    }

    public function test_email_con_la_lettera_e_password_valida(): void
    {
        $this->conPosta();
        Mail::fake();
        $a = Alunno::whereHas('genitori')->whereHas('iscrizioneCorrente', fn ($q) => $q->where('classe_id', 1))->firstOrFail();
        $g = $a->genitori->first();
        $g->update(['email' => 'mamma@example.org']);
        $prima = $g->user?->password;
        $this->come('segreteria');
        $attesi = $this->lettere()->destinatari('genitori', [1])->filter(fn ($r) => $r->indirizzi)->count();
        $this->post('/utenti/lettere/invia', ['chi' => 'genitori', 'classi' => [1]])->assertSessionHasNoErrors();
        Mail::assertSent(Messaggio::class, fn ($m) => $m->hasTo('mamma@example.org') && count($m->rawAttachments) === 1 && ! str_contains(implode(' ', $m->righe), $g->cognome));
        $this->assertSame($attesi, ConsegnaCredenziali::where('stato', 'inviata')->count());
        $this->assertNotSame($prima, $g->fresh()->user->password);
        // Chi l'ha ricevuta non è più fra quelli che aspettano.
        $this->assertFalse($this->lettere()->destinatari('genitori', [1])->contains(fn ($r) => $r->persona->is($g)));
        $this->get('/utenti/lettere')->assertOk()->assertSee('Invii per email');
    }

    public function test_minorenni_ai_genitori_e_maggiorenni_di_persona(): void
    {
        $a = Alunno::whereHas('genitori')->whereHas('iscrizioneCorrente', fn ($q) => $q->where('classe_id', 1))->firstOrFail();
        $a->update(['email' => 'Studente@example.org', 'data_nascita' => '2012-05-01']);
        $a->genitori->each->update(['email' => 'casa@example.org']);
        $riga = fn () => $this->lettere()->destinatari('studenti', [1], 'tutti')->first(fn ($r) => $r->persona->is($a))->indirizzi;
        $this->assertSame(['casa@example.org'], $riga());
        $a->update(['data_nascita' => '2008-05-01']);
        $this->assertSame(['studente@example.org'], $riga());
        $a->update(['email' => 'non-valida']);
        $this->assertSame([], $riga());
    }

    public function test_se_l_email_non_parte_resta_la_password_di_prima(): void
    {
        $u = User::firstWhere('username', 'genitore1');
        $prima = $u->password;
        Impostazione::scrivi('posta_host', '127.0.0.1');
        Impostazione::scrivi('posta_porta', '1');
        Impostazione::scrivi('posta_mittente', 'scuola@example.org');
        $c = ConsegnaCredenziali::create(['user_id' => $u->id, 'modo' => 'email', 'stato' => 'in_coda', 'indirizzi' => ['a@example.org']]);
        $job = new InviaCredenziali($c->id);
        try {
            $job->handle($this->lettere());
            $this->fail('L\'invio doveva fallire.');
        } catch (\Throwable $x) {
            $job->failed($x);
        }
        $this->assertSame('errore', $c->fresh()->stato);
        $this->assertSame($prima, $u->fresh()->password);
        // Chi non l'ha ricevuta per un errore torna fra quelli da avvisare.
        $this->assertTrue($this->lettere()->destinatari('genitori')->contains(fn ($r) => $r->persona->user_id === $u->id));
    }

    public function test_nella_coda_non_c_e_la_password_e_gli_invii_si_fermano(): void
    {
        $this->conPosta();
        Queue::fake();
        Mail::fake();
        Genitore::query()->update(['email' => 'casa@example.org']);
        $this->come('segreteria');
        $this->post('/utenti/lettere/invia', ['chi' => 'genitori', 'classi' => [1]])->assertSessionHasNoErrors();
        $this->post('/utenti/lettere/invia', ['chi' => 'genitori', 'classi' => [1], 'quali' => 'tutti'])->assertSessionHasErrors();
        Queue::assertPushed(InviaCredenziali::class, fn ($j) => is_int($j->consegna));
        $this->post('/utenti/lettere/ferma')->assertSessionHasNoErrors();
        $c = ConsegnaCredenziali::first();
        (new InviaCredenziali($c->id))->handle($this->lettere());
        $this->assertSame('annullata', $c->fresh()->stato);
        // Chi entra nel frattempo non si ritrova la password cambiata.
        $u = $c->user;
        $u->forceFill(['ultimo_accesso' => now()])->saveQuietly();
        $c->update(['stato' => 'in_coda']);
        (new InviaCredenziali($c->id))->handle($this->lettere());
        $this->assertSame('annullata', $c->fresh()->stato);
        Mail::assertNothingSent();
    }

    public function test_account_google_solo_se_si_entra_dal_registro(): void
    {
        $u = User::firstWhere('username', 'studente1');
        $u->forceFill(['account_scuola' => 'studente1@scuola.example'])->saveQuietly();
        $testo = fn () => html_entity_decode((new ReflectionMethod(LettereCredenziali::class, 'testo'))->invoke($this->lettere(), $u, [], 'Prova12'));
        $this->come('segreteria');
        $this->get('/utenti/lettere?chi=studenti&quali=tutti')->assertOk()->assertDontSee('Google');
        $this->post("/utenti/{$u->id}/password")->assertSessionHas('credenziali', fn ($c) => $c[2] === null);
        $this->assertStringNotContainsString('Google', $testo());
        $app = Applicazione::create(['nome' => 'Google', 'tipo' => 'google', 'client_id' => 'prova', 'segreto' => 'x', 'ritorni' => [], 'ruoli' => ['studente'], 'attiva' => true]);
        Once::flush();
        $this->assertStringContainsString('studente1@scuola.example', $testo());
        $this->get('/utenti/lettere?chi=studenti&quali=tutti')->assertSee('A Google si entra con la password del registro')->assertSee('compare in 1 su');
        $this->get('/utenti/lettere?chi=genitori&quali=tutti')->assertDontSee('A Google si entra');
        $this->get('/studenti/'.$u->alunno->id)->assertSee('vale anche per l', false)->assertSee('studente1@scuola.example');
        $this->post("/utenti/{$u->id}/password")->assertSessionHas('credenziali', fn ($c) => $c[2] === 'studente1@scuola.example');
        $app->update(['ruoli' => ['docente']]);
        Once::flush();
        $this->assertStringNotContainsString('Google', $testo());
    }

    public function test_il_testo_contiene_sempre_le_credenziali(): void
    {
        $u = User::firstWhere('username', 'studente1');
        $testo = fn () => (new ReflectionMethod(LettereCredenziali::class, 'testo'))->invoke($this->lettere(), $u, ['Rossi Ada, classe 1ª A'], 'Prova<12>');
        $this->assertStringContainsString('studente1', $testo());
        $this->assertStringContainsString('Prova&lt;12&gt;', $testo());
        $this->assertStringNotContainsString('[', $testo());
        Modello::predefinito('lettera_credenziali')->update(['testo' => '<p>Ciao [nominativo]</p>']);
        $this->assertStringContainsString('Prova&lt;12&gt;', $testo());
        $this->assertTrue(Hash::check('Registro2026', $u->password));
    }
}
