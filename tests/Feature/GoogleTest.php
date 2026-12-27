<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Google\Azione;
use App\Models\Impostazione;
use App\Models\Sso\Applicazione;
use App\Models\User;
use App\Services\Google\Allineamento;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class GoogleTest extends TestCase
{
    /** @var list<array{string, string, array}> modifiche ricevute dal finto Google */
    private array $ricevute = [];

    private array $account = [];

    private array $gruppi = [];

    private array $membri = [];

    private function finto(): void
    {
        Http::preventStrayRequests();
        Http::fake(function (Request $r) {
            if ($r->url() === 'https://oauth2.googleapis.com/token') {
                return Http::response(['access_token' => 'gettone', 'expires_in' => 3600]);
            }
            $this->assertSame(['Bearer gettone'], $r->header('Authorization'));
            $p = str_replace('https://admin.googleapis.com/admin/directory/v1/', '', rawurldecode(strtok($r->url(), '?')));
            if ($r->method() === 'GET') {
                // Due pagine di account, per provare la lettura completa.
                return Http::response(match (true) {
                    $p === 'users' => str_contains($r->url(), 'pageToken') ? ['users' => array_slice($this->account, 1)] : ['users' => array_slice($this->account, 0, 1), 'nextPageToken' => 'p2'],
                    $p === 'groups' => ['groups' => $this->gruppi], str_ends_with($p, 'orgunits') => ['organizationUnits' => [['orgUnitPath' => '/Studenti']]],
                    default => ['members' => $this->membri[explode('/', $p)[1]] ?? []],
                });
            }
            $this->ricevute[] = [$r->method(), $p, $r->data()];

            return str_contains($p, 'docenti@') && ($r->data()['email'] ?? '') === 'guasto@scuola.edu.it' ? Http::response(['error' => ['message' => 'Resource Not Found']], 404) : Http::response([]);
        });
    }

    private function collega(array $altri = [])
    {
        $k = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($k, $pem);
        $json = json_encode(['type' => 'service_account', 'client_email' => 'registro@progetto.iam.gserviceaccount.com', 'client_id' => '1234567', 'private_key' => $pem, 'token_uri' => 'https://malevolo.example/']);

        return $this->put('/impostazioni/google/collegamento', $altri + ['google_admin' => 'admin@scuola.edu.it', 'sso_dominio' => 'Scuola.edu.it', 'google_sposta' => 1, 'chiave' => UploadedFile::fake()->createWithContent('chiave.json', $json)]);
    }

    public function test_confronto_e_aggiornamento_di_unita_e_gruppi(): void
    {
        $this->finto();
        $classe = Classe::find(1);
        $studente = $classe->alunniIl()->firstWhere('user_id', '!=', null)->user;
        $studente->forceFill(['account_scuola' => 'studente@scuola.edu.it'])->save();
        $ex = User::where('ruolo', 'studente')->whereKeyNot($studente->id)->first();
        $ex->forceFill(['account_scuola' => 'uscito@scuola.edu.it', 'attivo' => false])->save();
        User::firstWhere('username', 'docente.arte')->forceFill(['account_scuola' => 'guasto@scuola.edu.it'])->save();
        User::firstWhere('username', 'docente.scienze')->forceFill(['account_scuola' => 'nuovo@scuola.edu.it'])->save();
        User::firstWhere('username', 'segreteria')->forceFill(['account_scuola' => 'ata1@scuola.edu.it'])->save();
        User::firstWhere('username', 'genitore1')->forceFill(['account_scuola' => 'genitore@scuola.edu.it'])->save();
        $this->account = [['primaryEmail' => 'Studente@scuola.edu.it', 'orgUnitPath' => '/'], ['primaryEmail' => 'guasto@scuola.edu.it', 'orgUnitPath' => '/Docenti'], ['primaryEmail' => 'ata1@scuola.edu.it', 'orgUnitPath' => '/', 'isAdmin' => true]];
        $sigla = strtolower($classe->anno.$classe->sezione);
        $this->gruppi = [['email' => "studenti.$sigla@scuola.edu.it", 'description' => Allineamento::FIRMA], ['email' => 'ata@scuola.edu.it', 'description' => 'Creato a mano'], ['email' => 'studenti.9z@scuola.edu.it', 'description' => Allineamento::FIRMA]];
        $this->membri = ["studenti.$sigla@scuola.edu.it" => [['email' => 'uscito@scuola.edu.it', 'role' => 'MEMBER'], ['email' => 'ospite@altrove.it', 'role' => 'MEMBER'], ['email' => 'guasto@scuola.edu.it', 'role' => 'OWNER']]];

        $this->come('vicedirigente');
        $this->collega()->assertForbidden();
        $this->come('dirigente');
        $this->post('/impostazioni/google/calcola')->assertSessionHasErrors();
        $this->put('/impostazioni/google/collegamento', ['google_admin' => 'a@b.it', 'sso_dominio' => 'b.it', 'chiave' => UploadedFile::fake()->createWithContent('x.json', '{}')])->assertSessionHasErrors('chiave');
        $this->collega()->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('PRIVATE', DB::table('impostazioni')->where('chiave', 'google_servizio')->value('valore'));
        $this->post('/impostazioni/google/calcola')->assertSessionHas('ok');
        $this->assertSame([], $this->ricevute);
        $testi = Azione::pluck('testo')->all();
        $unita = "/Studenti/{$classe->anno}{$classe->sezione}";
        $this->assertContains("studente@scuola.edu.it: da / a $unita", $testi);
        $this->assertContains("studente@scuola.edu.it in studenti.$sigla@scuola.edu.it", $testi);
        $this->assertSame(["uscito@scuola.edu.it da studenti.$sigla@scuola.edu.it"], Azione::where('tipo', 'togli')->pluck('testo')->all());
        $this->assertSame(1, Azione::where('tipo', 'sposta')->count()); // L'amministratore resta dov'è.
        $this->assertSame(0, Azione::where('testo', 'like', '%genitore@%')->orWhere('testo', 'like', '% ata@%')->orWhere('testo', 'like', '%nuovo@%')->count());
        $this->get('/impostazioni/google')->assertOk()->assertSee('Persone da togliere dai gruppi');

        $this->postJson('/impostazioni/google/applica')->assertOk()->assertJson(['restano' => 0]);
        $this->assertContains(['POST', 'customer/my_customer/orgunits', ['name' => $classe->anno.$classe->sezione, 'parentOrgUnitPath' => '/Studenti']], $this->ricevute);
        $this->assertContains(['PUT', 'users/studente@scuola.edu.it', ['orgUnitPath' => $unita]], $this->ricevute);
        $this->assertContains(['DELETE', "groups/studenti.$sigla@scuola.edu.it/members/uscito@scuola.edu.it", []], $this->ricevute);
        $this->assertEmpty(array_filter($this->ricevute, fn ($x) => $x[0] === 'DELETE' && ! str_contains($x[1], '/members/')));
        $this->assertSame(['Resource Not Found'], Azione::where('stato', 'errore')->pluck('errore')->all());
        $this->get('/impostazioni/google')->assertSee('Resource Not Found');
    }

    public function test_crea_account_e_password_scaricabili_una_volta(): void
    {
        $this->finto();
        User::firstWhere('username', 'docente.scienze')->forceFill(['account_scuola' => 'nuovo@scuola.edu.it'])->save();
        $this->come('dirigente');
        $this->collega(['google_crea' => 1, 'google_unita' => '/Scuola'])->assertSessionHasNoErrors();
        $this->post('/impostazioni/google/calcola');
        $this->postJson('/impostazioni/google/applica')->assertJson(['restano' => 0]);
        $creato = collect($this->ricevute)->first(fn ($x) => $x[1] === 'users')[2];
        $this->assertSame(['nuovo@scuola.edu.it', '/Scuola/Docenti', true], [$creato['primaryEmail'], $creato['orgUnitPath'], $creato['changePasswordAtNextLogin']]);
        $this->assertStringNotContainsString($creato['password'], (string) DB::table('google_azioni')->whereNotNull('password')->value('password'));
        $this->assertStringContainsString($creato['password'], $this->post('/impostazioni/google/password')->assertOk()->streamedContent());
        $this->post('/impostazioni/google/password')->assertNotFound();
        // Di notte lavora solo se attivato.
        $prima = count($this->ricevute);
        $this->artisan('registro:google')->assertSuccessful();
        $this->assertCount($prima, $this->ricevute);
        Impostazione::scrivi('google_ogni_notte', '1');
        $this->artisan('registro:google')->assertSuccessful();
        $this->assertGreaterThan($prima, count($this->ricevute));
    }

    public function test_un_solo_senso_alla_volta(): void
    {
        URL::forceRootUrl('https://registro.example.it');
        URL::forceScheme('https');
        config(['app.url' => 'https://registro.example.it']);
        $this->come('dirigente');
        $this->put('/impostazioni/google/modo', ['modo' => 'google'])->assertSessionHasErrors('modo');
        $this->put('/impostazioni/google/modo', ['modo' => 'registro'])->assertSessionHasErrors('modo');
        $this->put('/impostazioni/accessi/google', ['google_client' => 'c', 'google_segreto' => 's', 'google_domini' => 'scuola.edu.it', 'google_attivo' => 0])->assertSessionHasNoErrors();
        $a = Applicazione::create(['nome' => 'Google', 'tipo' => 'google', 'client_id' => 'x', 'segreto' => 'y', 'ruoli' => ['docente'], 'ritorni' => ['https://accounts.google.com/r'], 'attiva' => false]);
        $this->put('/impostazioni/google/modo', ['modo' => 'google'])->assertSessionHasNoErrors();
        $this->assertSame('1', impostazione('google_attivo'));
        $this->put('/impostazioni/google/modo', ['modo' => 'registro'])->assertSessionHasNoErrors();
        $this->assertSame('0', impostazione('google_attivo'));
        $this->assertTrue($a->fresh()->attiva);
        $this->put('/impostazioni/google/modo', ['modo' => 'no']);
        $this->assertFalse($a->fresh()->attiva);
    }
}
