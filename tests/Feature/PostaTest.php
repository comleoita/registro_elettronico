<?php

namespace Tests\Feature;

use App\Jobs\ConfermaPosta;
use App\Mail\Messaggio;
use App\Models\Impostazione;
use App\Models\Protocollo\Attesa;
use App\Services\CaselleInArrivo;
use App\Services\PostaProtocollo;
use App\Services\Protocollo;
use App\Support\Segreti;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Once;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PostaTest extends TestCase
{
    private const EML = "Message-ID: <uno@example.org>\r\nFrom: Mario Bianchi <mario@example.org>\r\nTo: scuola@example.org\r\nSubject: Domanda\r\nDate: Mon, 14 Sep 2026 10:00:00 +0200\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nTesto\r\n..con un punto\r\n";

    private function accendi(string $casella, array $conferme): void
    {
        foreach (['host' => 'smtp.scuola.it', 'mittente' => "$casella@scuola.it"] as $k => $v) {
            Impostazione::scrivi(($casella === 'pec' ? 'pec_' : 'posta_').$k, $v);
        }
        foreach ($conferme as $c) {
            Impostazione::scrivi("casella_{$casella}_conferma_$c", '1');
        }
        Mail::fake();
        Once::flush();
    }

    private function eml(string $id, string $altre = '', string $da = 'mario@example.org'): string
    {
        return $altre.str_replace(['uno@', 'mario@example.org'], ["$id@", $da], self::EML);
    }

    public function test_due_conferme_per_la_posta_ordinaria(): void
    {
        $this->accendi('peo', ['ricezione', 'protocollo']);
        $a = app(PostaProtocollo::class)->messaggio($this->eml('a1'), 'peo');
        Mail::assertSent(Messaggio::class, fn ($m) => $m->hasTo('mario@example.org') && $m->hasFrom('peo@scuola.it') && $m->titolo === 'Ricevuto: Domanda');
        // Lo stesso messaggio letto due volte non genera una seconda risposta.
        app(PostaProtocollo::class)->messaggio($this->eml('a1'), 'peo');
        Mail::assertSentCount(1);
        $this->come('segreteria');
        $r = app(Protocollo::class)->protocolla($a->fresh());
        Mail::assertSentCount(2);
        Mail::assertSent(Messaggio::class, fn ($m) => str_contains($m->titolo, $r->numero_completo) && str_contains($m->righe[0], $r->registrata_il->format('d/m/Y')));
    }

    public function test_la_pec_conferma_solo_il_protocollo(): void
    {
        $this->accendi('pec', ['ricezione', 'protocollo']);
        $a = app(PostaProtocollo::class)->messaggio($this->eml('p1'), 'pec');
        Mail::assertNothingSent();
        $this->come('segreteria');
        app(Protocollo::class)->protocolla($a->fresh());
        Mail::assertSent(Messaggio::class, fn ($m) => $m->hasFrom('pec@scuola.it'));
    }

    public function test_nessuna_risposta_a_messaggi_automatici_o_caricati_a_mano(): void
    {
        $this->accendi('peo', ['ricezione', 'protocollo']);
        $p = app(PostaProtocollo::class);
        $p->messaggio($this->eml('b1', "Auto-Submitted: auto-replied\r\n"), 'peo');
        $p->messaggio($this->eml('b2', "List-Id: <lista.example.org>\r\n"), 'peo');
        $p->messaggio($this->eml('b3', "Return-Path: <>\r\n"), 'peo');
        $p->messaggio($this->eml('b4', '', 'noreply@example.org'), 'peo');
        $p->messaggio($this->eml('b5', '', 'peo@scuola.it'), 'peo');
        $p->messaggio($this->eml('b6', "X-Ricevuta: avvenuta-consegna\r\n"), 'peo');
        $p->messaggio($this->eml('b7'));
        Mail::assertNothingSent();
        Impostazione::scrivi('casella_peo_conferma_ricezione', '0');
        $p->messaggio($this->eml('b8'), 'peo');
        Mail::assertNothingSent();
    }

    public function test_limite_alle_risposte_verso_lo_stesso_indirizzo(): void
    {
        $this->accendi('peo', ['ricezione']);
        for ($i = 0; $i < 25; $i++) {
            ConfermaPosta::manda(['casella' => 'peo', 'a' => 'eco@example.org', 'oggetto' => 'x', 'id' => null], 'ricezione');
        }
        Mail::assertSentCount(20);
    }

    public function test_pagina_e_regole(): void
    {
        $this->partialMock(CaselleInArrivo::class)->shouldReceive('inizia')->times(4); // Nessun collegamento vero.
        $this->come('dirigente');
        $this->get('/impostazioni/posta')->assertOk()->assertSee('Posta certificata')->assertSee('peo[conferma_ricezione]', false)->assertDontSee('pec[conferma_ricezione]', false);
        $d = ['in_tipo' => 'pop', 'in_host' => 'pop.pec.it', 'in_utente' => 'scuola', 'in_password' => 'chiave-uno', 'in_attiva' => 1, 'out_protezione' => 'ssl'];
        $this->put('/impostazioni/posta/pec', ['pec' => $d + ['conferma_protocollo' => 1]])->assertSessionHasErrors('pec.out_host');
        $this->put('/impostazioni/posta/pec', ['pec' => $d + ['conferma_ricezione' => 1]])->assertSessionHasNoErrors();
        $this->assertSame(['995', '0', '1'], [impostazione('casella_pec_porta'), impostazione('casella_pec_conferma_ricezione'), impostazione('casella_pec_attiva')]);
        $this->assertSame('chiave-uno', Segreti::leggi('casella_pec_password'));
        $this->put('/impostazioni/posta/pec', ['pec' => ['in_host' => 'altro.it', 'in_password' => ''] + $d])->assertSessionHasErrors('pec.in_password');
        // Cambiando server la lettura torna cifrata.
        Impostazione::scrivi('casella_pec_protezione', 'nessuna');
        $this->put('/impostazioni/posta/pec', ['pec' => $d])->assertSessionHasNoErrors();
        $this->assertSame('nessuna', impostazione('casella_pec_protezione'));
        $this->put('/impostazioni/posta/pec', ['pec' => ['in_host' => 'altro.it'] + $d])->assertSessionHasNoErrors();
        $this->assertNull(impostazione('casella_pec_protezione'));
        // Le due caselle non si toccano fra loro.
        $this->assertNull(impostazione('casella_peo_host'));
        $this->put('/impostazioni/posta/pec', ['pec' => ['in_tipo' => 'imap', 'out_protezione' => 'ssl']])->assertSessionHasNoErrors();
        $this->assertNull(Segreti::leggi('casella_pec_password'));
        $this->put('/impostazioni/posta/altra', [])->assertNotFound();
        $this->come('segreteria');
        $this->get('/impostazioni/posta')->assertForbidden();
        $this->post('/impostazioni/posta/pec/prova-arrivo')->assertForbidden();
    }

    public function test_lettura_pop_solo_dei_messaggi_nuovi_senza_cancellare(): void
    {
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pop-'.uniqid();
        mkdir($dir);
        file_put_contents("$dir/1.eml", $this->eml('vecchio'));
        file_put_contents("$dir/server.php", <<<'PHP'
            <?php
            $s = stream_socket_server('tcp://127.0.0.1:0');
            file_put_contents(__DIR__.'/porta', explode(':', stream_socket_get_name($s, false))[1]);
            while ($c = @stream_socket_accept($s, 60)) {
                fwrite($c, "+OK pronto\r\n");
                while (($r = fgets($c)) !== false) {
                    $cmd = trim($r);
                    file_put_contents(__DIR__.'/comandi', "$cmd\n", FILE_APPEND);
                    $f = glob(__DIR__.'/*.eml');
                    if (str_starts_with($cmd, 'PASS') && $cmd !== 'PASS giusta') { fwrite($c, "-ERR no\r\n"); continue; }
                    fwrite($c, "+OK\r\n");
                    if ($cmd === 'UIDL') { foreach ($f as $i => $x) { fwrite($c, ($i + 1).' id-'.basename($x, '.eml')."\r\n"); } fwrite($c, ".\r\n"); }
                    if (preg_match('/^RETR (\d+)/', $cmd, $m)) { fwrite($c, file_get_contents($f[$m[1] - 1]).".\r\n"); }
                    if ($cmd === 'QUIT') { break; }
                }
                fclose($c);
            }
            PHP);
        $server = new Process([PHP_BINARY, "$dir/server.php"]);
        $server->start();
        try {
            for ($i = 0; $i < 100 && ! is_file("$dir/porta"); $i++) {
                usleep(50000);
            }
            foreach (['attiva' => '1', 'tipo' => 'pop', 'host' => '127.0.0.1', 'porta' => trim(file_get_contents("$dir/porta")), 'utente' => 'scuola', 'protezione' => 'nessuna'] as $k => $v) {
                Impostazione::scrivi("casella_pec_$k", $v);
            }
            $c = app(CaselleInArrivo::class);
            Segreti::scrivi('casella_pec_password', 'errata');
            $this->assertSame(0, $c->leggi());
            $this->assertStringContainsString('non accettati', impostazione('casella_pec_errore'));
            Segreti::scrivi('casella_pec_password', 'giusta');
            $c->inizia('pec'); // Al salvataggio: la posta vecchia non si importa, quella successiva sì.
            $this->assertSame(0, Attesa::where('oggetto', 'Domanda')->count());
            file_put_contents("$dir/2.eml", $this->eml('nuovo'));
            $this->assertSame(1, $c->leggi());
            $this->assertSame(0, $c->leggi());
            $a = Attesa::latest('id')->first();
            $this->assertSame('Domanda', $a->oggetto);
            $this->come('segreteria');
            $this->get('/protocollo')->assertSee('Da Mario Bianchi (mario@example.org)');
            $this->assertStringContainsString("\n.con un punto", str_replace("\r", '', $a->dati['testo']), 'Il punto raddoppiato torna singolo');
            unlink("$dir/1.eml");
            $this->assertSame(0, $c->leggi());
            $this->assertDatabaseCount('posta_letti', 1);
            $this->assertStringNotContainsString('DELE', file_get_contents("$dir/comandi"));
        } finally {
            $server->stop(1);
            (new Filesystem)->deleteDirectory($dir);
        }
    }
}
