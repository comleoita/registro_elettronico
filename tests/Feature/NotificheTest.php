<?php

namespace Tests\Feature;

use App\Jobs\InviaAvviso;
use App\Jobs\InviaRiepilogo;
use App\Mail\Messaggio;
use App\Models\Avviso;
use App\Models\AvvisoAgenda;
use App\Models\Cattedra;
use App\Models\Circolare;
use App\Models\Classe;
use App\Models\DisponibilitaColloquio;
use App\Models\EventoAgenda;
use App\Models\Impostazione;
use App\Models\PreferenzaNotifiche;
use App\Models\Riunione;
use App\Models\User;
use App\Services\Notifiche;
use App\Services\Posta;
use App\Services\Riunioni;
use App\Services\Telegram;
use App\Support\Segreti;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class NotificheTest extends TestCase
{
    private const TOKEN = '123456789:'.'AAHdqTcvCH1vGWJxfSeofSAs0K5PALDsaw12'; // inventato

    protected function setUp(): void
    {
        parent::setUp();
        Avviso::query()->delete();
        AvvisoAgenda::query()->delete();
        Mail::fake();
    }

    private function utente(string $username): User
    {
        return User::firstWhere('username', $username);
    }

    private function notifiche(): Notifiche
    {
        return app(Notifiche::class);
    }

    private function confermato(string $username, array $email = [], array $telegram = []): User
    {
        $u = $this->utente($username);
        $u->update(['email' => "$username@example.org", 'email_verificata_il' => now()]);
        PreferenzaNotifiche::updateOrCreate(['user_id' => $u->id], ['email' => $email, 'telegram' => $telegram, 'telegram_chat' => $telegram ? '555' : null]);

        return $u;
    }

    private function conTelegram(string $modo = 'lettura'): void
    {
        Segreti::scrivi('telegram_token', self::TOKEN);
        Impostazione::scrivi('telegram_bot', 'scuola_bot');
        Impostazione::scrivi('telegram_modo', $modo);
        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
    }

    public function test_avviso_nel_registro_e_campanella(): void
    {
        $u = $this->utente('genitore1');
        $spento = $this->utente('genitore3');
        $spento->update(['attivo' => false]);
        $this->notifiche()->invia([$u, $u, $spento, $this->utente('genitore2')], 'richiesta', '<b>Titolo</b>', 'Testo', route('circolari.index'));
        $this->assertSame(2, Avviso::count());
        $a = Avviso::firstWhere('user_id', $u->id);
        $this->assertSame(['Titolo', '/circolari'], [$a->titolo, $a->url]);
        $this->come('genitore1');
        $this->get('/')->assertSee('Avvisi: 1 da leggere');
        $this->get('/avvisi')->assertSee('Titolo')->assertSee('Testo');
        $this->get("/avvisi/{$a->id}/apri")->assertRedirect('/circolari');
        $this->get('/')->assertSee('nessuno da leggere');
        $this->get('/avvisi')->assertDontSee('Titolo');
        $this->get('/avvisi?vista=tutti')->assertSee('Titolo');
        // Segnare come letti non tocca gli avvisi degli altri.
        $this->post('/avvisi/letti', ['avvisi' => [Avviso::where('user_id', '!=', $u->id)->value('id')]]);
        $this->assertSame(1, Avviso::whereNull('letto_il')->count());
    }

    public function test_campanella_e_pagine_di_accesso(): void
    {
        $this->come('dirigente');
        foreach (['/', '/avvisi', '/profilo', '/profilo/codice', '/impostazioni/notifiche', '/impostazioni/accessi'] as $p) {
            $this->get($p)->assertOk()->assertSee('campanella');
        }
        $this->post('/logout');
        $this->get('/login')->assertOk()->assertSee('ospite');
        $this->get('/password-dimenticata')->assertOk()->assertSee('ospite');
    }

    public function test_solo_i_canali_e_gli_eventi_scelti(): void
    {
        $this->confermato('genitore1', ['richiesta']);
        $this->confermato('genitore2', ['riunione']);
        $this->utente('genitore3')->update(['email' => 'g3@example.org']); // Non confermata.
        PreferenzaNotifiche::create(['user_id' => $this->utente('genitore3')->id, 'email' => ['richiesta']]);
        $this->notifiche()->invia(User::where('ruolo', 'genitore')->get(), 'richiesta', 'Permesso per visita medica', 'Dettaglio riservato', '/avvisi');
        Mail::assertSentCount(1);
        Mail::assertSent(Messaggio::class, function (Messaggio $m) {
            $html = $m->render();

            return $m->hasTo('genitore1@example.org') && $m->titolo === 'Novità su una richiesta' && ! str_contains($html, 'visita medica') && ! str_contains($html, 'riservato') && str_contains($html, config('app.url').'/avvisi/');
        });
    }

    public function test_un_errore_del_servizio_esterno_non_blocca_l_azione(): void
    {
        $this->confermato('genitore1', ['richiesta']);
        $this->confermato('genitore2', ['richiesta']);
        $this->mock(Posta::class, function ($m) {
            $m->shouldReceive('attiva')->andReturn(true);
            $m->shouldReceive('invia')->twice()->andThrow(new \RuntimeException('server spento'));
        });
        $this->notifiche()->invia([$this->utente('genitore1'), $this->utente('genitore2')], 'richiesta', 'Prova');
        $this->assertSame(2, Avviso::count());
        // Anche dati sbagliati non interrompono chi chiama.
        $this->notifiche()->invia([null, 'x', 999999], 'inventato', 'Prova');
        $this->assertSame(2, Avviso::count());
    }

    public function test_niente_invio_se_l_operazione_viene_annullata(): void
    {
        Queue::fake();
        $u = $this->confermato('genitore1', ['richiesta']);
        try {
            DB::transaction(function () use ($u) {
                $this->notifiche()->invia([$u], 'richiesta', 'Prova');
                throw new \RuntimeException('annulla');
            });
        } catch (\RuntimeException) {
        }
        Queue::assertNothingPushed();
        $this->assertSame(0, Avviso::count());
        $this->notifiche()->invia([$u], 'richiesta', 'Prova');
        Queue::assertPushed(InviaAvviso::class, 1);
    }

    public function test_circolare_con_riepilogo_giornaliero(): void
    {
        $u = $this->confermato('genitore1', ['circolare']);
        $altro = $this->confermato('genitore2', ['circolare']);
        $this->come('segreteria');
        foreach (['Uscita didattica', 'Sciopero'] as $t) {
            $this->post('/circolari', ['tipo' => 'circolare', 'titolo' => $t, 'testo' => '<p>Testo</p>', 'destinatari' => ['genitori'], 'azione' => 'pubblica'])->assertSessionHasNoErrors();
        }
        $this->assertSame(2, Avviso::where('user_id', $u->id)->count());
        Mail::assertNothingSent();
        // Chi l'ha già aperta nel registro non la ritrova nel riepilogo.
        $this->come('genitore2');
        foreach (Circolare::latest('id')->take(2)->pluck('id') as $id) {
            $this->get("/circolari/$id")->assertOk();
        }
        $this->assertSame(0, Avviso::where('user_id', $altro->id)->whereNull('letto_il')->count());

        $this->artisan('registro:notifiche'); // Sono le 10: troppo presto.
        Mail::assertNothingSent();
        $this->travelTo('2026-12-10 14:00:00');
        $this->artisan('registro:notifiche');
        $this->artisan('registro:notifiche');
        Mail::assertSentCount(1);
        Mail::assertSent(Messaggio::class, fn ($m) => $m->hasTo('genitore1@example.org') && $m->titolo === '2 nuove circolari' && str_contains($m->righe[0], 'Uscita didattica'));
        $this->travelTo('2026-12-11 15:00:00');
        $this->artisan('registro:notifiche');
        Mail::assertSentCount(1);
    }

    private function compito(array $dati = []): EventoAgenda
    {
        $c = Cattedra::whereHas('docente.user', fn ($q) => $q->where('username', 'docente.italiano'))->first();
        $this->come('docente.italiano');
        $this->post('/agenda', $dati + ['tipo' => 'verifica', 'data' => '2026-12-17', 'titolo' => 'Analisi del testo', 'cattedra_id' => $c->id])->assertSessionHasNoErrors();

        return EventoAgenda::latest('id')->first();
    }

    public function test_verifica_dopo_il_ritardo_a_studenti_e_genitori_della_classe(): void
    {
        $e = $this->compito();
        $alunni = $e->classe->alunniIl()->load('genitori');
        $this->artisan('registro:notifiche');
        $this->assertSame(0, Avviso::count());
        // Una correzione entro il ritardo fa ripartire l'attesa e parte un solo avviso, aggiornato.
        $this->travel(20)->minutes();
        $this->put("/agenda/{$e->id}", ['data' => '2026-12-18', 'titolo' => 'Analisi del testo poetico']);
        $this->travel(20)->minutes();
        $this->artisan('registro:notifiche');
        $this->assertSame(0, Avviso::count());
        $this->travel(11)->minutes();
        $this->artisan('registro:notifiche');
        $this->artisan('registro:notifiche');
        $attesi = $alunni->pluck('user_id')->merge($alunni->flatMap->genitori->pluck('user_id'))->unique()->sort()->values();
        $this->assertEquals($attesi, Avviso::orderBy('user_id')->pluck('user_id'));
        $a = Avviso::first();
        $this->assertSame('Verifica per il 18/12/2026', $a->titolo);
        $this->assertStringContainsString('poetico', $a->testo);
        $this->actingAs(User::find($alunni[0]->user_id));
        $this->get($a->url)->assertRedirect("/famiglia/{$alunni[0]->id}/agenda");
        $this->come('studente'.(Classe::correnti()->get()->last()->alunniIl()->first()->id));
        $this->get($a->url)->assertForbidden();

        // Modifica e cancellazione dopo l'invio.
        $this->come('docente.italiano');
        $this->put("/agenda/{$e->id}", ['data' => '2026-12-19', 'titolo' => 'Analisi']);
        $this->travel(31)->minutes();
        $this->artisan('registro:notifiche');
        $this->assertSame($attesi->count(), Avviso::where('titolo', 'Verifica: cambiamento per il 19/12/2026')->count());
        $this->delete("/agenda/{$e->id}");
        $this->travel(31)->minutes();
        $this->artisan('registro:notifiche');
        $this->assertSame($attesi->count(), Avviso::where('titolo', 'Verifica: annullamento per il 19/12/2026')->count());
        $this->assertSame(0, AvvisoAgenda::count());
    }

    public function test_evento_cancellato_entro_il_ritardo_non_avvisa(): void
    {
        $e = $this->compito(['tipo' => 'compito']);
        $this->delete("/agenda/{$e->id}");
        $this->travel(2)->hours();
        $this->artisan('registro:notifiche');
        $this->assertSame(0, Avviso::count());
        Impostazione::scrivi('notifiche_ritardo_agenda', '0');
        $this->compito();
        $this->artisan('registro:notifiche');
        $this->assertGreaterThan(0, Avviso::count());
    }

    public function test_riunioni_convocazione_annullamento_e_firme(): void
    {
        $r = Riunione::where('stato', 'calendarizzata')->firstOrFail();
        $this->come('dirigente');
        $this->post('/riunioni/convoca', ['riunioni' => [$r->id]]);
        // Il dirigente è invitato ma, senza spunta, non riceve la convocazione.
        $convocati = $r->partecipanti()->whereNotNull('user_id')->where('ruolo', '!=', 'dirigente')->count();
        $this->assertSame($convocati, Avviso::where('evento', 'riunione')->count());
        $this->post("/riunioni/{$r->id}/annulla");
        $this->assertSame($convocati, Avviso::where('titolo', 'like', 'Riunione annullata%')->count());
        $f = Riunione::whereIn('stato', ['in_firma', 'terminata'])->firstOrFail();
        $f->update(['stato' => 'in_corso', 'firma' => 'codice', 'firmatari' => 'presidenza']);
        app(Riunioni::class)->chiudi($f->fresh());
        $this->assertSame($f->partecipanti()->where('deve_firmare', true)->count(), Avviso::where('evento', 'firma')->count());
        $this->assertGreaterThan(0, Avviso::where('evento', 'firma')->count());
    }

    public function test_colloqui_prenotati_e_disdetti(): void
    {
        $d = DisponibilitaColloquio::create(['docente_id' => $this->utente('docente.italiano')->docente->id, 'data' => '2026-12-18', 'inizio' => '10:00', 'fine' => '11:00', 'posti' => 5, 'modalita' => 'presenza']);
        $docente = $this->utente('docente.italiano')->id;
        $genitore = $this->come('genitore1');
        $this->post("/famiglia/1/colloqui/{$d->id}")->assertSessionHasNoErrors();
        $this->assertSame(1, Avviso::where(['user_id' => $docente, 'evento' => 'colloquio'])->count());
        $this->come('docente.italiano');
        $this->delete("/colloqui/{$d->id}");
        $a = Avviso::where('user_id', $genitore->id)->sole();
        $this->assertSame('Colloquio annullato dal docente', $a->titolo);
        $this->come('genitore1');
        $this->get($a->url)->assertOk();
        $this->delete('/famiglia/prenotazioni/'.$d->prenotazioni()->value('id'));
        $this->assertSame(1, Avviso::where(['user_id' => $docente, 'titolo' => 'Colloquio disdetto dalla famiglia'])->count());
    }

    public function test_preferenze_dal_profilo(): void
    {
        $u = $this->come('docente.italiano');
        $this->put('/profilo/notifiche', ['email' => ['verifica']])->assertSessionHasErrors('email.0'); // Riguarda solo le famiglie.
        $this->put('/profilo/notifiche', ['email' => ['accesso']])->assertSessionHasErrors('email.0');
        $this->put('/profilo/notifiche', ['email' => ['riunione'], 'telegram' => ['firma']])->assertSessionHasNoErrors();
        $p = PreferenzaNotifiche::find($u->id);
        $this->assertSame([['riunione'], ['firma']], [$p->email, $p->telegram]);
        $this->get('/profilo')->assertOk()->assertDontSee('Verifiche in agenda');
    }

    public function test_avviso_di_sicurezza_parte_sempre(): void
    {
        $this->confermato('docente.italiano');
        $this->come('docente.italiano');
        $this->put('/password', ['attuale' => 'Registro2026', 'password' => 'NuovaPassword1', 'password_confirmation' => 'NuovaPassword1']);
        Mail::assertSent(Messaggio::class, fn ($m) => $m->titolo === 'La tua password è stata cambiata');
    }

    // --- Telegram

    public function test_collegamento_a_telegram_e_invio(): void
    {
        $this->conTelegram('webhook');
        Segreti::scrivi('telegram_segreto', 'segreto-webhook');
        $u = $this->come('genitore1');
        $codice = $this->post('/profilo/telegram')->assertSessionHas('telegram')->getSession()->get('telegram');
        $this->get('/profilo')->assertSee("https://t.me/scuola_bot?start=$codice", false);
        $messaggio = fn ($testo, $tipo = 'private') => ['update_id' => 1, 'message' => ['chat' => ['id' => 777, 'type' => $tipo], 'text' => $testo]];
        $this->postJson('/telegram/webhook', $messaggio("/start $codice"))->assertForbidden();
        $this->post('/telegram/webhook')->assertForbidden();
        $this->postJson('/telegram/webhook', $messaggio("/start $codice"), ['X-Telegram-Bot-Api-Secret-Token' => 'sbagliato'])->assertForbidden();
        $testata = ['X-Telegram-Bot-Api-Secret-Token' => 'segreto-webhook'];
        $this->postJson('/telegram/webhook', $messaggio("/start $codice", 'group'), $testata)->assertOk();
        $this->assertNull(PreferenzaNotifiche::find($u->id)->telegram_chat);
        $this->postJson('/telegram/webhook', $messaggio("/start $codice"), $testata)->assertOk();
        $this->assertSame('777', PreferenzaNotifiche::find($u->id)->telegram_chat);
        // Monouso: un'altra conversazione non può riusarlo.
        $this->postJson('/telegram/webhook', ['message' => ['chat' => ['id' => 888, 'type' => 'private'], 'text' => "/start $codice"]], $testata)->assertOk();
        $this->assertSame('777', PreferenzaNotifiche::find($u->id)->telegram_chat);

        $this->notifiche()->invia([$u], 'riunione', 'Consiglio straordinario su un caso', 'Dettagli', '/riunioni');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/sendMessage') && $r['chat_id'] === '777' && str_contains($r['text'], 'Novità su una riunione') && ! str_contains($r['text'], 'straordinario'));
        $this->postJson('/telegram/webhook', $messaggio('/stop'), $testata);
        $this->assertNull(PreferenzaNotifiche::find($u->id)->telegram_chat);
    }

    public function test_codice_telegram_scaduto(): void
    {
        $this->conTelegram();
        $this->come('genitore1');
        $codice = $this->post('/profilo/telegram')->getSession()->get('telegram');
        $this->travel(16)->minutes();
        app(Telegram::class)->ricevi(['message' => ['chat' => ['id' => 777, 'type' => 'private'], 'text' => "/start $codice"]]);
        $this->assertNull(PreferenzaNotifiche::find(auth()->id())->telegram_chat);
    }

    public function test_lettura_periodica(): void
    {
        $this->conTelegram();
        $this->come('genitore1');
        $codice = $this->post('/profilo/telegram')->getSession()->get('telegram');
        Http::swap(new Factory);
        Http::fake(['*/getUpdates' => Http::sequence()->push(['ok' => true, 'result' => [['update_id' => 41, 'message' => ['chat' => ['id' => 9, 'type' => 'private'], 'text' => "/start $codice"]]]])->push(['ok' => true, 'result' => []]), '*' => Http::response(['ok' => true, 'result' => true])]);
        $this->artisan('registro:notifiche');
        $this->artisan('registro:notifiche');
        $this->assertSame('9', PreferenzaNotifiche::find(auth()->id())->telegram_chat);
        $this->assertSame('42', impostazione('telegram_offset'));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/getUpdates') && $r['offset'] === 42);
    }

    public function test_bot_bloccato_si_scollega_e_gli_errori_non_mostrano_il_token(): void
    {
        $u = $this->confermato('genitore1', [], ['riunione']);
        $this->conTelegram();
        Http::swap(new Factory);
        Http::fake(['*' => Http::sequence()->push(['ok' => false, 'description' => 'Forbidden: bot was blocked by the user'], 403)->push(['ok' => false, 'description' => 'Bad Request'], 400)->pushFailedConnection()]);
        $this->notifiche()->invia([$u], 'riunione', 'Prova');
        $this->assertNull(PreferenzaNotifiche::find($u->id)->telegram_chat);
        for ($i = 0; $i < 2; $i++) {
            try {
                app(Telegram::class)->manda('1', 'x');
                $this->fail('Doveva fallire');
            } catch (\RuntimeException $e) {
                $this->assertStringNotContainsString('AAHdq', $e->getMessage().$e->getPrevious()?->getMessage());
            }
        }
    }

    public function test_configurazione_di_email_e_telegram(): void
    {
        $this->come('segreteria');
        $this->put('/impostazioni/posta/peo', [])->assertForbidden();
        $this->get('/impostazioni/posta')->assertForbidden();
        $this->come('dirigente');
        $dati = ['in_tipo' => 'imap', 'out_host' => 'smtp.scuola.it', 'out_porta' => 587, 'out_protezione' => 'starttls', 'out_utente' => 'registro', 'out_password' => 'segretissima', 'out_mittente' => 'registro@scuola.it'];
        $this->put('/impostazioni/posta/peo', ['peo' => $dati])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('segretissima', DB::table('impostazioni')->where('chiave', 'posta_password')->value('valore'));
        $this->get('/impostazioni/posta')->assertOk()->assertDontSee('segretissima')->assertSee('Già salvata');
        // Cambiando server la password va riscritta.
        $this->put('/impostazioni/posta/peo', ['peo' => ['out_host' => 'smtp.altro.it', 'out_password' => ''] + $dati])->assertSessionHasErrors('peo.out_password');
        $this->assertSame('smtp.scuola.it', impostazione('posta_host'));
        $this->post('/impostazioni/posta/peo/prova-invio', ['destinatario' => 'prova@example.org'])->assertSessionHas('ok');
        Mail::assertSent(Messaggio::class, fn ($m) => $m->hasTo('prova@example.org') && $m->hasFrom('registro@scuola.it'));
        $this->put('/impostazioni/notifiche/orari', ['ora' => '25:00', 'ritardo' => 10])->assertSessionHasErrors('ora');
        $this->put('/impostazioni/notifiche/orari', ['ora' => '16:30', 'ritardo' => 10])->assertSessionHasNoErrors();

        Http::fake(['*/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'scuola_bot']]), '*' => Http::response(['ok' => true, 'result' => true])]);
        $this->put('/impostazioni/notifiche/telegram', ['telegram_token' => 'x/../y', 'telegram_modo' => 'lettura'])->assertSessionHasErrors('telegram_token');
        $this->put('/impostazioni/notifiche/telegram', ['telegram_token' => self::TOKEN, 'telegram_modo' => 'webhook'])->assertSessionHasErrors('telegram_modo'); // APP_URL non è HTTPS.
        $this->put('/impostazioni/notifiche/telegram', ['telegram_token' => self::TOKEN, 'telegram_modo' => 'lettura'])->assertSessionHasNoErrors();
        $this->assertSame('scuola_bot', impostazione('telegram_bot'));
        $this->get('/impostazioni/notifiche')->assertDontSee(self::TOKEN);
        config(['app.url' => 'https://registro.scuola.it']);
        $this->put('/impostazioni/notifiche/telegram', ['telegram_modo' => 'webhook'])->assertSessionHasNoErrors();
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/setWebhook') && $r['url'] === 'https://registro.scuola.it/telegram/webhook' && $r['secret_token'] === Segreti::leggi('telegram_segreto'));
        $this->put('/impostazioni/notifiche/telegram', ['spegni' => 1]);
        $this->assertNull(Segreti::leggi('telegram_token'));
    }

    public function test_pulizia(): void
    {
        $u = $this->utente('genitore1');
        foreach ([[now()->subDays(100), now()->subDays(95)], [now()->subDays(100), null], [now()->subDays(400), null]] as [$creato, $letto]) {
            Avviso::insert(['user_id' => $u->id, 'evento' => 'altro', 'titolo' => 'x', 'lotto' => 'x', 'created_at' => $creato, 'letto_il' => $letto]);
        }
        $this->artisan('registro:notifiche', ['--pulizia' => true]);
        $this->assertSame(1, Avviso::count());
        $this->assertTrue(class_exists(InviaRiepilogo::class));
    }

    private function avviso(User $u, string $url, string $evento = 'altro', string $titolo = 'Prova', ?string $creato = null): Avviso
    {
        return Avviso::create(['user_id' => $u->id, 'evento' => $evento, 'titolo' => $titolo, 'url' => $url, 'lotto' => 'prova', 'created_at' => $creato ?? now()]);
    }

    public function test_aprire_la_pagina_spegne_i_suoi_avvisi(): void
    {
        $u = $this->come('dirigente');
        $r = Riunione::firstOrFail();
        $pagina = $this->avviso($u, "/riunioni/{$r->id}", 'riunione');
        $elenco = $this->avviso($u, '/circolari');
        $casa = $this->avviso($u, '/', 'sostituzione');
        $altrui = $this->avviso($this->utente('segreteria'), "/riunioni/{$r->id}", 'riunione');

        // Pagine che non c'entrano, la pagina iniziale e le richieste in sottofondo non contano.
        $this->get('/')->assertOk();
        $this->get('/riunioni')->assertOk();
        $this->get('/circolari/nuova')->assertOk();
        $this->getJson("/riunioni/{$r->id}");
        $this->assertSame(3, Avviso::where('user_id', $u->id)->whereNull('letto_il')->count());

        // Il numero nella testata è giusto già nella pagina che si apre.
        $this->get("/riunioni/{$r->id}")->assertOk()->assertSee('Avvisi: 2 da leggere');
        $this->assertNotNull($pagina->refresh()->letto_il);
        $this->get('/circolari?pagina=1')->assertOk();
        $this->assertNotNull($elenco->refresh()->letto_il);
        $this->assertNull($casa->refresh()->letto_il);
        $this->assertNull($altrui->refresh()->letto_il);
    }

    public function test_completare_l_attivita_spegne_l_avviso_ma_un_errore_no(): void
    {
        Route::middleware('web')->post('/prova/{id}/fatto', fn () => request('ok') ? back() : back()->withErrors(['x' => 'No']));
        $a = $this->avviso($this->come('dirigente'), '/prova/7');
        $this->post('/prova/7/fatto');
        $this->assertNull($a->refresh()->letto_il);
        $this->flushSession();
        $this->come('dirigente');
        $this->post('/prova/7/fatto', ['ok' => 1]);
        $this->assertNotNull($a->refresh()->letto_il);
    }

    public function test_gli_avvisi_delle_elezioni_non_dicono_quando_si_e_votato(): void
    {
        $a = $this->avviso($u = $this->utente('dirigente'), '/elezioni', 'elezione', creato: '2026-10-01 08:00:00');
        Avviso::segnaLetti($u, '/elezioni');
        $this->assertSame('2026-10-01 08:00:00', $a->refresh()->letto_il->format('Y-m-d H:i:s'));
    }

    public function test_riunioni_e_supplenze_passate_si_spengono_da_sole(): void
    {
        $u = $this->utente('dirigente');
        $r = Riunione::firstOrFail();
        $r->newQuery()->whereKey($r->id)->update(['data' => today()->subDay()->format('Y-m-d')]);
        $futura = Riunione::whereKeyNot($r->id)->firstOrFail();
        $futura->newQuery()->whereKey($futura->id)->update(['data' => today()->addDay()->format('Y-m-d')]);
        $ieri = now()->subDays(2)->format('Y-m-d H:i:s');
        $spenti = [$this->avviso($u, "/riunioni/{$r->id}", 'riunione', 'Convocazione', $ieri), $this->avviso($u, '/', 'sostituzione', 'Sostituzioni del '.today()->subDay()->format('d/m/Y'), $ieri)];
        $accesi = [$this->avviso($u, "/riunioni/{$futura->id}", 'riunione', 'Convocazione', $ieri), $this->avviso($u, '/', 'sostituzione', 'Sostituzioni del '.today()->format('d/m/Y'), $ieri)];
        $this->artisan('registro:notifiche --pulizia')->assertSuccessful();
        foreach ($spenti as $a) {
            $this->assertNotNull($a->refresh()->letto_il);
        }
        foreach ($accesi as $a) {
            $this->assertNull($a->refresh()->letto_il);
        }
    }
}
