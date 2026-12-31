<?php

namespace Tests\Feature;

use App\Mail\MessaggioDalSito;
use App\Models\Avviso;
use App\Models\Impostazione;
use App\Models\Sito\Contatto;
use App\Models\Sito\Contenuto;
use App\Models\Sito\MessaggioContatto;
use App\Models\User;
use App\Services\MessaggiSito;
use App\Services\Sito;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ContattiSitoTest extends TestCase
{
    private const DATI = ['nome' => 'Anna Prova', 'email' => 'anna@example.org', 'testo' => 'Vorrei informazioni sulle iscrizioni.', 'informativa' => 1];

    protected function setUp(): void
    {
        parent::setUp();
        app(Sito::class)->attiva(true);
    }

    private function visitatore(): void
    {
        auth()->logout();
        $this->app['auth']->forgetGuards();
    }

    private function modulo(array $dati = [], array $chi = ['segreteria', 'docente.arte']): Contatto
    {
        $c = Contatto::create($dati + ['titolo' => 'Scrivi alla scuola', 'attivo' => true]);
        $c->destinatari()->sync(User::whereIn('username', $chi)->pluck('id'));

        return $c;
    }

    public function test_nasce_spento_e_compare_solo_dove_si_sceglie(): void
    {
        $pagina = Contenuto::create(['tipo' => 'pagina', 'titolo' => 'Iscrizioni', 'testo' => '<p>Testo</p>', 'stato' => 'pubblicato']);
        $altra = Contenuto::create(['tipo' => 'pagina', 'titolo' => 'Storia', 'testo' => '<p>Testo</p>', 'stato' => 'pubblicato']);
        $this->come('vicedirigente');
        $this->get('/gestione-sito/contatti/nuovo')->assertOk();
        $dati = ['titolo' => 'Chiedi un appuntamento', 'aspetto' => 'modulo', 'telefono' => 'no', 'conserva_mesi' => 6, 'pagine' => [$pagina->id], 'argomenti' => "Iscrizioni\n\nOpen day\nIscrizioni"];
        $this->post('/gestione-sito/contatti', $dati)->assertSessionHasNoErrors();
        $c = Contatto::sole();
        $this->assertFalse($c->attivo);
        $this->assertSame(['Iscrizioni', 'Open day'], $c->argomenti);
        $this->visitatore();
        $this->get('/contatti/chiedi-un-appuntamento')->assertNotFound();
        $this->post('/contatti/chiedi-un-appuntamento', self::DATI)->assertNotFound();
        $this->get($pagina->url)->assertDontSee('Chiedi un appuntamento');

        // Per accenderlo serve qualcuno che riceva, e non può essere uno studente.
        $this->come('vicedirigente');
        $url = "/gestione-sito/contatti/$c->id";
        $this->put($url, $dati + ['attivo' => 1])->assertSessionHasErrors('destinatari');
        $this->put($url, $dati + ['attivo' => 1, 'destinatari' => [User::firstWhere('ruolo', 'studente')->id]])->assertSessionHasErrors('destinatari.0');
        $this->put($url, $dati + ['attivo' => 1, 'destinatari' => [User::firstWhere('username', 'segreteria')->id]])->assertSessionHasNoErrors();
        $this->get($url)->assertOk();
        $this->get('/gestione-sito/contatti')->assertOk()->assertSee('Acceso');
        $this->visitatore();
        $this->get('/contatti/chiedi-un-appuntamento')->assertOk()->assertSee('Open day')->assertDontSee('Telefono *');
        $this->get($pagina->url)->assertSee('name="testo"', false);
        $this->get($altra->url)->assertDontSee('Chiedi un appuntamento');
        $this->get('/')->assertDontSee('Chiedi un appuntamento');
        $c->refresh()->update(['in_home' => true, 'nel_piede' => true, 'aspetto' => 'pulsante']);
        $this->get('/')->assertSee('Scrivici')->assertDontSee('name="testo"', false);
        $this->get($altra->url)->assertSee('/contatti/chiedi-un-appuntamento', false);
        $c->update(['al' => today()->subDay()]);
        $this->get('/contatti/chiedi-un-appuntamento')->assertNotFound();
    }

    public function test_arriva_nel_registro_e_per_email_senza_protocollo(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp']);
        $c = $this->modulo(['argomenti' => ['Iscrizioni']]);
        $segreteria = User::firstWhere('username', 'segreteria');
        $segreteria->update(['email' => 'segreteria@example.org']);
        $docente = User::firstWhere('username', 'docente.arte');
        $docente->update(['email' => null]);
        $registrazioni = DB::table('protocollo_registrazioni')->count();

        $this->post("/contatti/$c->slug", ['argomento' => 'Altro'] + self::DATI)->assertRedirect("/contatti/$c->slug")->assertSessionHasErrors('argomento');
        $this->post("/contatti/$c->slug", ['argomento' => 'Iscrizioni', 'informativa' => null] + self::DATI)->assertSessionHasErrors('informativa');
        $this->assertSame(0, MessaggioContatto::count());
        $invio = ['argomento' => 'Iscrizioni', 'testo' => '<script>alert(1)</script> Buongiorno'] + self::DATI;
        $this->followingRedirects()->post("/contatti/$c->slug", $invio)->assertOk()->assertSee('Messaggio inviato');
        $this->followingRedirects()->post("/contatti/$c->slug", $invio)->assertOk(); // Doppio clic.
        $m = MessaggioContatto::sole();
        $this->assertEqualsCanonicalizing([$segreteria->id, $docente->id], Avviso::where('evento', 'contatto')->pluck('user_id')->all());
        Mail::assertSentCount(1);
        Mail::assertSent(MessaggioDalSito::class, fn ($e) => str_contains($e->render(), '&lt;script&gt;') && $e->hasTo('segreteria@example.org') && $e->hasReplyTo('anna@example.org'));
        $this->assertSame($registrazioni, DB::table('protocollo_registrazioni')->count());

        // Lo leggono i destinatari e il dirigente, non chi cura soltanto il sito.
        $url = "/messaggi-sito/$m->id";
        foreach (['vicedirigente', User::firstWhere('ruolo', 'studente')->username] as $u) {
            $this->come($u);
            $this->get($url)->assertForbidden();
            $this->get('/messaggi-sito')->assertForbidden();
            $this->delete($url)->assertForbidden();
        }
        $this->come('dirigente');
        $this->get($url)->assertOk();
        $this->come('segreteria');
        $this->get('/messaggi-sito')->assertOk()->assertSee('Anna Prova');
        $this->get($url)->assertOk()->assertSee('<script>alert(1)</script>')->assertDontSee('<script>alert(1)</script>', false);
        $this->put($url, ['gestito' => 1])->assertSessionHasNoErrors();
        $this->assertSame(0, Avviso::where('evento', 'contatto')->whereNull('letto_il')->count());
        $this->get('/messaggi-sito')->assertDontSee('Anna Prova');
        // Chi non è più fra i destinatari non legge nemmeno i messaggi vecchi.
        $c->destinatari()->detach($segreteria->id);
        $this->get($url)->assertForbidden();
    }

    public function test_programmi_automatici_e_pulizia(): void
    {
        $c = $this->modulo(['conserva_mesi' => 3]);
        $this->post("/contatti/$c->slug", ['sito_web' => 'https://spam.example'] + self::DATI)->assertSessionHasNoErrors();
        $this->assertSame(0, MessaggioContatto::count());
        $this->post("/contatti/$c->slug", self::DATI);
        $this->post("/contatti/$c->slug", ['testo' => 'Un altro messaggio'] + self::DATI);
        MessaggioContatto::first()->forceFill(['created_at' => now()->subMonths(4)])->save();
        $this->assertSame(1, app(MessaggiSito::class)->pulisci());
        $this->assertSame('Un altro messaggio', MessaggioContatto::sole()->testo);
        for ($i = 0; $i < 10; $i++) {
            $r = $this->post("/contatti/$c->slug", self::DATI);
        }
        $r->assertStatus(429);
        // Se chi riceve non lavora più qui, il modulo sparisce invece di raccogliere messaggi che nessuno legge.
        $c->destinatari()->update(['attivo' => false]);
        $this->get("/contatti/$c->slug")->assertNotFound();
        Impostazione::scrivi('sito_attivo', '0');
        $this->come('dirigente');
        $this->delete("/gestione-sito/contatti/$c->id")->assertSessionHasNoErrors();
        $this->assertSame([0, 0, 0], [Contatto::count(), MessaggioContatto::count(), Avviso::where('evento', 'contatto')->count()]);
    }
}
