<?php

namespace Tests\Feature;

use App\Mail\Lettera;
use App\Models\Impostazione;
use App\Models\Protocollo\Attesa;
use App\Models\Protocollo\Invio;
use App\Models\Protocollo\Registrazione;
use App\Services\Posta;
use App\Services\PostaProtocollo;
use App\Services\Protocollo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Once;
use Tests\TestCase;

/** Email scritte dal protocollo: numero, spedizione, conversazione e ricevute. */
class PostaProtocollataTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        Mail::fake();
        foreach (['posta', 'pec'] as $c) {
            Impostazione::scrivi("{$c}_host", 'smtp.scuola.it');
            Impostazione::scrivi("{$c}_mittente", "$c@scuola.it");
        }
        Once::flush();
    }

    private function arriva(string $id = 'uno@example.org', string $altre = '', string $casella = 'peo'): Attesa
    {
        return app(PostaProtocollo::class)->messaggio("Message-ID: <$id>\r\n{$altre}From: Mario Bianchi <mario@example.org>\r\nTo: scuola@example.org\r\nSubject: Domanda\r\nDate: Mon, 14 Sep 2026 10:00:00 +0200\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nPosso avere informazioni?\r\n", $casella);
    }

    private function dati(array $altri = []): array
    {
        return $altri + ['casella' => 'peo', 'a' => 'mario@example.org', 'oggetto' => 'Re: Domanda', 'testo' => '<p>Certo, <strong>ecco</strong>.</p><script>x()</script><img src="/a.png">'];
    }

    public function test_risposta_senza_allegati_protocollata_e_collegata(): void
    {
        $this->come('segreteria');
        $this->get('/protocollo/posta')->assertOk();
        $a = $this->arriva();
        $this->get('/protocollo/posta')->assertSee('Mario Bianchi');
        $this->post('/protocollo', ['attesa' => $a->id, 'verso' => 'entrata', 'oggetto' => 'Domanda', 'corrispondente' => 'Mario Bianchi', 'recapito' => 'mario@example.org', 'mezzo' => 'email', 'differimento' => 'Ufficio chiuso', 'rispondi' => 1])->assertSessionHasNoErrors();
        $prima = Registrazione::latest('id')->first();
        $this->get("/protocollo/posta/messaggi/{$prima->id}")->assertOk()->assertSee('Posso avere informazioni?')->assertSee('value="mario@example.org"', false)->assertSee('Re: Domanda');
        $this->get("/protocollo/{$prima->id}")->assertSee("/protocollo/posta/messaggi/{$prima->id}", false);

        $this->post('/protocollo/posta/scrivi', $this->dati(['risposta' => $prima->id]))->assertSessionHasNoErrors();
        $r = Registrazione::latest('id')->first();
        $this->assertSame(['uscita', 'email', $prima->numero + 1], [$r->verso, $r->mezzo, $r->numero]);
        $this->assertSame('Mario Bianchi', $r->controparte);
        $this->assertCount(1, $r->documenti);
        $this->assertStringStartsWith('%PDF', $r->documenti[0]->contenuto());
        $this->assertNotNull($prima->fresh()->risposta_il);
        $invio = Invio::sole();
        $this->assertSame('inviato', $invio->stato);
        Mail::assertSent(Lettera::class, function (Lettera $m) use ($r, $invio) {
            $m->assertSeeInHtml($r->estremi);
            $m->assertSeeInHtml('<strong>ecco</strong>', false);
            $m->assertDontSeeInHtml('x()');
            $m->assertDontSeeInHtml('<img', false);
            $m->assertSeeInText('Certo, ecco.');

            return $m->hasTo('mario@example.org') && $m->hasFrom('posta@scuola.it') && $m->attachments === [] && $m->rawAttachments === [] && $invio->identificativo !== '';
        });
        $this->assertSame('uno@example.org', $invio->messaggio->risposta_a);
        $this->assertStringNotContainsString('ecco', DB::table('protocollo_messaggi')->value('testo'), 'Il testo è cifrato');

        // La replica torna nella stessa conversazione, anche con una sola citazione fra altre sconosciute.
        $b = $this->arriva('due@example.org', "References: <uno@example.org> <{$invio->identificativo}> <altro@example.org>\r\n");
        $replica = app(Protocollo::class)->protocolla($b->fresh());
        $this->assertTrue($replica->collegate->contains($r));
        $this->get("/protocollo/posta/messaggi/{$prima->id}")->assertSee($r->numero_completo)->assertSee($replica->numero_completo);
        $this->get('/protocollo/posta/inviata')->assertSee('Inviata');
        $this->get('/protocollo/posta/ricevuta?q=Domanda')->assertSee('Risposto');
    }

    public function test_errore_di_invio_conserva_il_numero_e_si_riprova(): void
    {
        $this->come('segreteria');
        $this->partialMock(Posta::class)->shouldReceive('invia')->once()->andThrow(new \RuntimeException('Server spento'));
        $this->post('/protocollo/posta/scrivi', $this->dati())->assertSessionHasErrors();
        $i = Invio::sole();
        $this->assertSame(['errore', 'Server spento'], [$i->stato, $i->errore]);
        $quanti = Registrazione::count();
        $this->forgetMock(Posta::class);
        $this->post("/protocollo/posta/invii/{$i->id}")->assertSessionHasNoErrors();
        $this->assertSame('inviato', $i->fresh()->stato);
        $this->assertSame($quanti, Registrazione::count());
        $this->post("/protocollo/posta/invii/{$i->id}")->assertStatus(422);
        Mail::assertSentCount(1);
    }

    public function test_piu_destinatari_allegati_e_controlli(): void
    {
        $this->come('segreteria');
        $n = Registrazione::count();
        $this->from('/protocollo/posta/scrivi')->post('/protocollo/posta/scrivi', $this->dati(['a' => 'uno@example.org, sbagliato']))->assertSessionHasErrors('indirizzi.1');
        $this->get('/protocollo/posta/scrivi')->assertOk()->assertSee('uno@example.org, sbagliato');
        $this->post('/protocollo/posta/scrivi', $this->dati(['testo' => '<p>&nbsp;</p><img src="/a.png">']))->assertSessionHasErrors('testo');
        $this->post('/protocollo/posta/scrivi', $this->dati(['casella' => 'altra']))->assertSessionHasErrors('casella');
        $this->assertSame($n, Registrazione::count());
        Mail::assertNothingSent();
        $this->post('/protocollo/posta/scrivi', $this->dati(['a' => 'a@example.org; b@example.org c@example.org,d@example.org A@example.org', 'allegati' => [UploadedFile::fake()->createWithContent('orario.txt', 'Lunedì')]]))->assertSessionHasNoErrors();
        $this->assertSame($n + 1, Registrazione::count());
        $this->assertSame(['inviato'], Invio::distinct()->pluck('stato')->all());
        Mail::assertSent(Lettera::class, fn ($m) => $m->build() && count($m->to) === 1 && count($m->rawAttachments) === 1 && $m->rawAttachments[0]['name'] === 'orario.txt');
        $r = Registrazione::latest('id')->first();
        app(Protocollo::class)->annulla($r, 'Errore di prova', 'Autorizzazione');
        $this->post('/protocollo/posta/scrivi', $this->dati(['risposta' => $r->id]))->assertStatus(422);
        foreach (['docente.italiano', 'genitore1'] as $ruolo) {
            $this->come($ruolo);
            $this->get('/protocollo/posta')->assertForbidden();
            $this->post('/protocollo/posta/scrivi', $this->dati())->assertForbidden();
        }
    }

    public function test_ricevute_pec_e_mancata_consegna(): void
    {
        $this->come('segreteria');
        $this->post('/protocollo/posta/scrivi', $this->dati(['casella' => 'pec']))->assertSessionHasNoErrors();
        $i = Invio::sole();
        $posta = app(PostaProtocollo::class);
        $ricevuta = fn (string $tipo, string $id) => "Message-ID: <$tipo@gestore.it>\r\nX-Ricevuta: $tipo\r\nX-Riferimento-Message-ID: <$id>\r\nFrom: posta-certificata@gestore.it\r\nSubject: $tipo\r\n\r\nTesto\r\n";
        $attese = Attesa::count();
        $this->assertNull($posta->messaggio($ricevuta('avvenuta-consegna', $i->identificativo), 'pec'));
        $this->assertNull($posta->messaggio($ricevuta('accettazione', $i->identificativo), 'pec'));
        $this->assertNull($posta->messaggio($ricevuta('accettazione', $i->identificativo), 'pec'));
        $this->assertSame('consegnato', $i->fresh()->stato, 'La consegna vale più dell\'accettazione letta dopo');
        $this->assertSame(3, $i->messaggio->registrazione->documenti()->count());
        // Una ricevuta falsa nella posta ordinaria, o di un messaggio sconosciuto, resta fra i messaggi da leggere.
        $this->assertNotNull($posta->messaggio($ricevuta('errore-consegna', $i->identificativo), 'peo'));
        $this->assertNotNull($posta->messaggio($ricevuta('non-accettazione', 'sconosciuto@x'), 'pec'));
        $this->assertSame('consegnato', $i->fresh()->stato);
        $this->assertSame($attese + 2, Attesa::count());

        $this->post('/protocollo/posta/scrivi', $this->dati());
        $i = Invio::latest('id')->first();
        $this->assertNull($posta->messaggio("Message-ID: <b@x>\r\nReturn-Path: <>\r\nFrom: MAILER-DAEMON@x\r\nContent-Type: multipart/report; report-type=delivery-status; boundary=\"q\"\r\n\r\n--q\r\nContent-Type: message/delivery-status\r\n\r\nAction: failed\r\n\r\n--q\r\nContent-Type: text/rfc822-headers\r\n\r\nMessage-ID: <{$i->identificativo}>\r\n\r\n--q--\r\n", 'peo'));
        $this->assertSame('errore', $i->fresh()->stato);
        $this->get('/protocollo/posta/messaggi/'.$i->messaggio->registrazione_id)->assertSee('non è arrivato')->assertSee('Riprova');
    }

    public function test_messaggio_identico_scartato_e_leggibile_nel_registro(): void
    {
        $this->come('segreteria');
        $a = $this->arriva('doppio@example.org', "X-Prova: <script>alert(1)</script>\r\n");
        $eml = $this->get("/protocollo/attese/{$a->id}/file/0")->assertOk()->streamedContent();
        $this->assertSame(hash('sha256', $eml), $a->impronta);
        $this->get('/protocollo')->assertSee('Posso avere informazioni?')->assertSee('Visualizza')->assertSee('Scarica');
        $this->get("/protocollo/attese/{$a->id}/file/0/visualizza")->assertOk()->assertSee('Posso avere informazioni?')->assertSee('scuola@example.org')->assertDontSee('<script>alert(1)', false);

        // Lo stesso file caricato a mano, anche se la prima copia è già stata tolta.
        $a->update(['stato' => 'scartata', 'chiave' => null]);
        $this->post('/protocollo/attese', ['posta' => [UploadedFile::fake()->createWithContent('copia.eml', $eml)]])->assertSessionHas('ok', fn ($m) => str_contains($m, 'già stato caricato'));
        $this->assertSame(1, Attesa::where('tipo', 'posta')->count());
        $this->assertNotSame($a->id, $this->arriva('altro@example.org')->id);

        $this->come('docente.italiano');
        $this->get("/protocollo/attese/{$a->id}/file/0/visualizza")->assertForbidden();
    }
}
