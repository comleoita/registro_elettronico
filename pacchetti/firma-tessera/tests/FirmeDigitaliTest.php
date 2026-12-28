<?php

namespace FirmaTessera\Tests;

use FirmaTessera\Eventi;
use FirmaTessera\Modelli\Documento;
use FirmaTessera\Modelli\Firma;
use FirmaTessera\Servizi\Revoca;
use FirmaTessera\Servizi\VerificaFirma;
use FirmaTessera\Supporto\CertificatiDiProva;
use FirmaTessera\Supporto\Der;
use FirmaTessera\Supporto\PdfFirma;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;

/** Dalla richiesta alla firma: controlli, pagine e dialogo con il programma. */
class FirmeDigitaliTest extends TestCase
{
    private function chiedi(?string $pdf = null): Firma
    {
        return $this->firme()->chiedi($pdf ?? self::pdf(), 'contratto.pdf', $this->mario, titolo: 'Contratto', dettaglio: 'n. 7')->firme()->firstOrFail();
    }

    private function rifiutata(Firma $f, string $file, string $perche): void
    {
        try {
            $this->firme()->accetta($f, $file);
            $this->fail("Accettata, ma: $perche");
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($perche, $e->getMessage());
        }
        $this->assertSame('da_firmare', $f->fresh()->stato);
    }

    /** @return array<string, string> intestazioni con cui si presenta il programma */
    private function programma(string $collegamento): array
    {
        $this->assertStringStartsWith('firma-tessera:?', $collegamento);
        parse_str(substr($collegamento, strlen('firma-tessera:?')), $q);
        $this->assertSame(url('firme/programma'), $q['u']);

        return ['Authorization' => "Bearer {$q['c']}", 'X-Firma-Protocollo' => '1'];
    }

    private function manda(string $dove, array $h, string $corpo)
    {
        return $this->call('POST', $dove, server: $this->transformHeadersToServerVars($h + ['Accept' => 'application/json']), content: $corpo);
    }

    public function test_documento_collegato_a_un_modello_ed_eventi(): void
    {
        Event::fake([Eventi\FirmaRichiesta::class, Eventi\DocumentoFirmato::class]);
        $pratica = Pratica::create();
        $anna = Utente::create(['name' => 'Anna', 'codice_fiscale' => self::ALTRO]);
        $d = $pratica->chiediFirma($pdf = self::pdf(), 'C:\\cartella\\contratto.pdf', [$this->mario, $anna, $this->mario], titolo: 'Contratto', richiedente: $anna);
        Event::assertDispatchedTimes(Eventi\FirmaRichiesta::class, 2);
        $this->assertTrue($pratica->is($d->fresh()->modello));
        $this->assertTrue($d->is($pratica->documentiFirma()->sole()));
        $this->assertSame('contratto.pdf', $d->nome);
        $this->assertCount(0, $this->firme()->aggiungi($d, $anna), 'Nessuna richiesta doppia');

        $this->firme()->accetta($this->mario->firmeDigitali()->sole(), $uno = $this->firmaPdf($pdf, self::persona()));
        Event::assertDispatched(Eventi\DocumentoFirmato::class, fn ($e) => $e->firma->firmatario->is($this->mario));
        $this->assertFalse($d->completo());
        // Anna, che nell'elenco viene dopo, parte dalla versione già firmata da Mario.
        $this->rifiutata($anna->firmeDigitali()->sole(), $this->firmaPdf($pdf, self::persona(self::ALTRO)), 'Non è il documento da firmare');
        $this->firme()->accetta($anna->firmeDigitali()->sole(), $due = $this->firmaPdf($uno, self::persona(self::ALTRO)));
        $this->assertSame([$pdf, $due, true], [$d->originale(), $d->contenuto(), $d->completo()]);
        $this->assertSame([1, 2], $d->firme()->orderBy('id')->pluck('ordine')->all());
    }

    public function test_conta_l_ordine_delle_firme_non_quello_delle_richieste(): void
    {
        $this->freezeTime();
        $anna = Utente::create(['name' => 'Anna', 'codice_fiscale' => self::ALTRO]);
        $d = $this->firme()->chiedi(self::pdf(), 'a.pdf', [$this->mario, $anna]);
        $this->firme()->accetta($anna->firmeDigitali()->sole(), $uno = $this->firmaPdf($d->contenuto(), self::persona(self::ALTRO)));
        $this->firme()->accetta($this->mario->firmeDigitali()->sole(), $due = $this->firmaPdf($uno, self::persona()));
        $this->assertSame($due, $d->contenuto());
    }

    public function test_firme_non_accettate(): void
    {
        $f = $this->chiedi($pdf = self::pdf());
        $buono = $this->firmaPdf($pdf, self::persona());
        $falsa = CertificatiDiProva::persona(CertificatiDiProva::autorita('Falso'), 'Mario', 'Rossi', self::FISCALE);
        $this->rifiutata($f, $this->firmaPdf($pdf, self::persona(self::ALTRO)), 'altra persona');
        $this->rifiutata($f, $this->firmaPdf($pdf, $falsa), 'non è fra quelli qualificati');
        $this->rifiutata($f, $this->firmaPdf($pdf, self::persona(uso: 'accesso')), 'certificato per l\'accesso');
        $this->rifiutata($f, $pdf, 'non c\'è una firma');
        $this->rifiutata($f, $this->firmaPdf(self::pdf('Altro'), self::persona()), 'Non è il documento da firmare');
        $this->rifiutata($f, $buono."\n% aggiunta", 'non c\'è una firma');
        $this->rifiutata($f, substr_replace($buono, 'X', strlen($pdf) + 12, 1), 'firma non è valida');
        $this->rifiutata($f, $this->cms('Altro testo', self::persona(), 0), 'altro documento');
        $this->rifiutata($f, 'nulla', 'firma non è valida');
        $this->mario->update(['codice_fiscale' => null]);
        $this->rifiutata($f->fresh(), $buono, 'manca il codice fiscale');
    }

    public function test_certificato_scaduto_revocato_o_non_controllabile(): void
    {
        $f = $this->chiedi($pdf = self::pdf());
        $buono = $this->firmaPdf($pdf, self::persona());
        $this->travel(2)->years();
        Storage::disk('local')->put('firma-tessera/certificatori.json', json_encode(['letto' => now()->timestamp, 'scade' => now()->addDay()->timestamp, 'certificati' => [self::ca()[0]]]));
        $this->rifiutata($f, $buono, 'scaduto');
        $this->travelBack();
        config(['firma-tessera.certificatori.revoca_obbligatoria' => true]);
        $this->rifiutata($f, $buono, 'servizio di revoca');
        $this->mock(Revoca::class)->shouldReceive('stato')->andReturn('revocato');
        $this->rifiutata($f, $buono, 'revocato');
    }

    public function test_pagine_per_chi_firma(): void
    {
        $f = $this->chiedi($pdf = self::pdf());
        $this->get('/firme')->assertRedirect('/login');
        $this->actingAs($this->mario)->get('/firme')->assertOk()->assertSee('Contratto')->assertSee('n. 7');
        $this->assertSame($pdf, $this->get("/firme/{$f->id}/file")->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent());
        $this->from('/firme')->post("/firme/{$f->id}/file", ['file' => UploadedFile::fake()->createWithContent('x.pdf', $pdf)])->assertRedirect('/firme')->assertSessionHasErrors('file');
        $this->post("/firme/{$f->id}/file", ['file' => UploadedFile::fake()->createWithContent('x.pdf', $firmato = $this->firmaPdf($pdf, self::persona()))])->assertSessionHasNoErrors();
        $this->assertSame(['firmata', 'pades', 'file', 'ignoto'], [$f->refresh()->stato, $f->formato, $f->modo, $f->certificato['revoca']]);
        $this->get('/firme')->assertOk()->assertSee('Firmati')->assertSee('Revoca non controllata');
        $this->assertSame($firmato, $this->get("/firme/{$f->id}/file")->getContent());

        // Le firme degli altri non si vedono e non si toccano.
        $this->actingAs(Utente::create(['name' => 'Anna']));
        $this->get('/firme')->assertOk()->assertDontSee('Contratto')->assertSee('manca il codice fiscale');
        $this->get("/firme/{$f->id}/file")->assertNotFound();
        $this->post("/firme/{$f->id}/file")->assertNotFound();
        $this->post("/firme/{$f->id}/rifiuta", ['motivo' => 'x'])->assertNotFound();
        $this->post('/firme/computer', ['firme' => [$f->id]])->assertStatus(409);
        $this->actingAs(Utente::create(['name' => 'Sospeso', 'sospeso' => true]))->get('/firme')->assertForbidden();
    }

    public function test_un_file_non_pdf_si_scarica_e_non_si_apre_nel_browser(): void
    {
        $f = $this->firme()->chiedi('<script>alert(1)</script>', 'città 100%.html', $this->mario)->firme()->sole();
        $r = $this->actingAs($this->mario)->get("/firme/{$f->id}/file")->assertOk()->assertHeader('Content-Type', 'application/octet-stream')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('attachment', $r->headers->get('Content-Disposition'));
    }

    public function test_rifiuto_e_ritiro(): void
    {
        Event::fake([Eventi\FirmaRifiutata::class, Eventi\FirmaTolta::class]);
        $f = $this->chiedi();
        $this->actingAs($this->mario)->post("/firme/{$f->id}/rifiuta", ['motivo' => 'Data sbagliata'])->assertSessionHasNoErrors();
        $this->assertSame(['rifiutata', 'Data sbagliata'], [$f->refresh()->stato, $f->nota]);
        Event::assertDispatched(Eventi\FirmaRifiutata::class);
        $this->post("/firme/{$f->id}/rifiuta", ['motivo' => 'x'])->assertSessionHasErrors('motivo');
        // Dopo un rifiuto la firma si può chiedere di nuovo, e poi ritirare.
        $g = $this->firme()->aggiungi($f->documento, $this->mario)->sole();
        $this->firme()->togli($g);
        $this->assertSame('tolta', $g->fresh()->stato);
        Event::assertDispatched(Eventi\FirmaTolta::class);
        $this->expectException(RuntimeException::class);
        $this->firme()->collegamento($this->mario, [$g->refresh()]);
    }

    public function test_il_programma_firma_insieme_un_pdf_e_un_altro_file(): void
    {
        $pdf = $this->chiedi();
        $testo = $this->firme()->chiedi('Testo semplice', 'nota.txt', $this->mario)->firme()->sole();
        $estranea = $this->chiedi();
        $pagina = $this->actingAs($this->mario)->post('/firme/computer', ['firme' => [$pdf->id, $testo->id]])->assertOk();
        $h = $this->programma($pagina->viewData('collegamento'));
        $this->get("/firme/stato?firme={$pdf->id},{$testo->id}")->assertExactJson(['mancano' => 2]);
        $this->app['auth']->forgetGuards();

        $this->getJson('/firme/programma')->assertUnauthorized()->assertJsonStructure(['messaggio']);
        $this->getJson('/firme/programma', ['X-Firma-Protocollo' => '0'] + $h)->assertStatus(426);
        $this->getJson('/firme/programma', $h)->assertOk()->assertExactJson([
            'servizio' => config('app.name'), 'persona' => 'Account di Mario', 'fiscale' => self::FISCALE,
            'documenti' => [
                ['id' => (string) $pdf->id, 'nome' => 'contratto.pdf', 'titolo' => 'Contratto', 'dettaglio' => 'n. 7'],
                ['id' => (string) $testo->id, 'nome' => 'nota.txt', 'titolo' => 'nota.txt', 'dettaglio' => ''],
            ],
        ]);
        $this->get("/firme/programma/{$estranea->id}", $h)->assertNotFound();
        $this->manda("/firme/programma/{$pdf->id}/prepara", $h, 'non è un certificato')->assertUnprocessable();
        foreach (['', 'spazzatura', "\x30\x03\x02\x01\x00", str_repeat('x', 70000)] as $male) {
            $this->manda("/firme/programma/{$pdf->id}", $h, $male)->assertUnprocessable();
        }

        $chi = self::persona();
        foreach ([[$pdf, 'pades'], [$testo, 'cades']] as [$f, $formato]) {
            $prima = $this->get("/firme/programma/{$f->id}", $h)->assertOk()->getContent();
            $file = $this->manda("/firme/programma/{$f->id}/prepara", $h, Der::daPem($chi[0]))->assertOk()->assertHeader('X-Formato', $formato)->getContent();
            $this->assertStringStartsWith($prima, $file);
            $dati = $formato === 'pades' ? PdfFirma::ultima($file)['contenuto'] : $file;
            $this->manda("/firme/programma/{$f->id}", $h, $this->cms($dati, $chi))->assertOk();
            $this->assertSame(['firmata', $formato, 'tessera'], array_values($f->refresh()->only(['stato', 'formato', 'modo'])));
            $this->get("/firme/programma/{$f->id}", $h)->assertNotFound();
        }
        $this->assertSame('nota.txt.p7m', $testo->nome);
        $this->assertSame('Testo semplice', $this->app->make(VerificaFirma::class)->p7m($testo->contenuto())['contenuto']);
        // Sul documento c'è il nome del certificato, non quello dell'account.
        $this->assertStringContainsString('digitalmente da MARIO ROSSI ai sensi', $pdf->contenuto());
        $this->assertStringNotContainsString('ACCOUNT DI MARIO', $pdf->contenuto());
    }

    public function test_il_nome_sul_documento_deve_essere_quello_del_certificato(): void
    {
        $f = $this->chiedi($pdf = self::pdf());
        $this->expectExceptionMessage('Il nome scritto sul documento non è quello del certificato.');
        $this->firme()->accetta($f, $this->firmaPdf($pdf, self::persona()), 'tessera', 'Un Altro');
    }

    public function test_un_pdf_protetto_si_firma_come_p7m(): void
    {
        $f = $this->chiedi(file_get_contents(__DIR__.'/pdf/protetto.pdf'));
        $p = $this->firme()->prepara($f, 'Mario Rossi', time());
        $this->assertSame('cades', $p['formato']);
        $this->firme()->completa($f, $this->cms($p['file'], self::persona()), time());
        $this->assertSame('contratto.pdf.p7m', $f->fresh()->nome);
        // Chi firma dopo mette la sua firma intorno alla prima.
        $anna = Utente::create(['name' => 'Anna', 'codice_fiscale' => self::ALTRO]);
        $g = $this->firme()->aggiungi($f->documento, $anna)->sole();
        $this->firme()->accetta($g, $this->cms($f->fresh()->contenuto(), self::persona(self::ALTRO), 0));
        $this->assertSame('contratto.pdf.p7m.p7m', $g->fresh()->nome);
    }

    public function test_il_collegamento_scade_e_si_ferma_con_l_account(): void
    {
        $h = $this->programma($this->firme()->collegamento($this->mario, [$this->chiedi()]));
        $this->getJson('/firme/programma', $h)->assertOk();
        $this->mario->update(['sospeso' => true]);
        $this->getJson('/firme/programma', $h)->assertUnauthorized();
        $this->mario->update(['sospeso' => false]);
        $this->travel(21)->minutes();
        $this->getJson('/firme/programma', $h)->assertUnauthorized();
    }

    public function test_archivio_cifrato_e_controllato(): void
    {
        $d = $this->firme()->chiedi('Segreto', 'a.txt', $this->mario);
        $disco = Storage::disk('local');
        $this->assertStringNotContainsString('Segreto', $disco->get($d->percorso));
        config(['firma-tessera.archivio.cifra' => false]);
        $this->assertSame('Segreto', $d->originale());
        $chiaro = $this->firme()->chiedi('In chiaro', 'b.txt', $this->mario);
        $this->assertSame('In chiaro', $disco->get($chiaro->percorso));
        $disco->put($chiaro->percorso, 'Cambiato');
        $this->expectExceptionMessage('impronta');
        $chiaro->originale();
    }

    public function test_richieste_senza_senso(): void
    {
        foreach ([['', $this->mario], ['x', []], ['x', [new Utente]], ['x', ['Mario']]] as [$file, $chi]) {
            try {
                $this->firme()->chiedi($file, 'a.txt', $chi);
                $this->fail('Accettata.');
            } catch (InvalidArgumentException) {
                $this->assertSame(0, Documento::count());
            }
        }
    }

    public function test_programma_da_scaricare(): void
    {
        $file = dirname(__DIR__).'/resources/programma/FirmaTessera.exe';
        $this->actingAs($this->mario)->get('/firme/scarica-programma')->assertDownload('FirmaTessera.exe');
        $this->assertStringStartsWith(hash_file('sha256', $file), file_get_contents("$file.sha256"));
    }
}
