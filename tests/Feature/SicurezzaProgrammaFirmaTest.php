<?php

namespace Tests\Feature;

use App\Models\Protocollo\Registrazione;
use App\Models\User;
use App\Services\FirmeProtocollo;
use App\Services\Protocollo;
use App\Support\ModuliRegistro;
use Barryvdh\DomPDF\Facade\Pdf;
use FirmaTessera\Modelli\Firma;
use FirmaTessera\Servizi\FirmeDigitali;
use FirmaTessera\Servizi\Revoca;
use FirmaTessera\Supporto\CertificatiDiProva;
use FirmaTessera\Supporto\Der;
use FirmaTessera\Supporto\LettorePdf;
use FirmaTessera\Supporto\PdfFirma;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/** Dialogo fra il registro e il programma di firma: codice, autorizzazioni e documenti ricevuti. */
class SicurezzaProgrammaFirmaTest extends TestCase
{
    private const FISCALE = 'RSSMRA70A01H501S';

    private const ALTRO = 'VRDLGU80A01H501Q';

    /** @var array{0: string, 1: mixed} */
    private array $ca;

    private User $dirigente;

    private User $vice;

    protected function setUp(): void
    {
        parent::setUp();
        ModuliRegistro::imposta('firma', true);
        Storage::fake();
        Http::fake();
        $this->travelBack();
        $this->ca = CertificatiDiProva::autorita();
        Storage::put('firma-tessera/certificatori.json', json_encode(['letto' => now()->timestamp, 'scade' => now()->addMonth()->timestamp, 'certificati' => [$this->ca[0]]]));
        $this->dirigente = User::where('ruolo', 'dirigente')->firstOrFail();
        $this->dirigente->forceFill(['codice_fiscale' => self::FISCALE])->save();
        $this->vice = User::where('ruolo', 'vicedirigente')->firstOrFail();
        $this->vice->forceFill(['codice_fiscale' => self::ALTRO])->save();
    }

    private function persona(string $fiscale = self::FISCALE): array
    {
        return CertificatiDiProva::persona($this->ca, 'Mario', 'Rossi', $fiscale);
    }

    private function cms(string $dati, array $chi): string
    {
        [$a, $b] = [tempnam(sys_get_temp_dir(), 'f'), tempnam(sys_get_temp_dir(), 'f')];
        file_put_contents($a, $dati);
        $this->assertTrue(openssl_cms_sign($a, $b, $chi[0], $chi[1], [], OPENSSL_CMS_BINARY | OPENSSL_CMS_DETACHED, OPENSSL_ENCODING_DER));
        $r = file_get_contents($b);
        unlink($a);
        unlink($b);

        return $r;
    }

    private function registra(): Registrazione
    {
        return app(Protocollo::class)->registra('uscita', 'Decreto di prova', [['nome' => 'decreto.pdf', 'mime' => 'application/pdf', 'contenuto' => Pdf::loadHTML('<h1>Decreto</h1><p>Prova</p>')->output()]], ['corrispondenti' => [['nome' => 'Comune']]]);
    }

    private function chiedi(Registrazione $r, ?User $a = null): Firma
    {
        app(FirmeProtocollo::class)->chiedi($r->documenti()->first(), [($a ?? $this->dirigente)->id]);

        return Firma::latest('id')->firstOrFail();
    }

    private function firmaPdf(string $file, array $chi): string
    {
        $pronto = PdfFirma::prepara($file, 'Mario Rossi', 'Prova', now()->timestamp);

        return PdfFirma::inserisci($pronto, $this->cms(PdfFirma::ultima($pronto)['contenuto'], $chi));
    }

    private function carica(Firma $f, string $file): TestResponse
    {
        return $this->from('/firme')->post("/firme/{$f->id}/file", ['file' => UploadedFile::fake()->createWithContent('firmato.pdf', $file)]);
    }

    /** @return array<string, string> intestazioni del programma, con un codice nuovo */
    private function programma(Firma ...$firme): array
    {
        $pagina = $this->post('/firme/computer', ['firme' => array_map(fn ($f) => $f->id, $firme)])->assertOk()->getContent();
        preg_match('/firma-tessera:\?([^"]+)/', $pagina, $m);
        parse_str(html_entity_decode($m[1]), $q);

        return ['Authorization' => 'Bearer '.$q['c'], 'X-Firma-Protocollo' => '1'];
    }

    private function manda(string $url, array $h, string $corpo): TestResponse
    {
        return $this->call('POST', $url, server: $this->transformHeadersToServerVars($h + ['Accept' => 'application/json']), content: $corpo);
    }

    /** PDF con un aggiornamento in fondo che cambia ciò che si legge sulla prima pagina. */
    private function riscritto(string $pdf): string
    {
        $f = new LettorePdf($pdf);
        $pagina = LettorePdf::riferimento(LettorePdf::elenco($f->risolvi(LettorePdf::dizionario($f->risolvi(LettorePdf::dizionario($f->oggetto(LettorePdf::riferimento($f->coda['Root'])))['Pages']))['Kids']))[0]);
        $n = $f->libero();
        $testo = 'BT /F1 30 Tf 50 400 Td (ALTRO TESTO) Tj ET';
        $oggetti = [
            $pagina => LettorePdf::scrivi(['Contents' => "$n 0 R"] + LettorePdf::dizionario($f->oggetto($pagina))),
            $n => '<</Length '.strlen($testo).">>\nstream\n$testo\nendstream",
        ];
        $r = rtrim($pdf)."\n";
        $r = str_starts_with($r, $pdf) ? $r : $pdf."\n";
        $indice = '';
        foreach ($oggetti as $k => $o) {
            $indice .= sprintf("%d 1\n%010d 00000 n \n", $k, strlen($r));
            $r .= "$k 0 obj\n$o\nendobj\n";
        }

        return $r.($x = "xref\n$indice").'trailer'."\n".LettorePdf::scrivi(['Size' => (string) ($n + 1), 'Prev' => (string) $f->ultimo] + $f->coda)."\nstartxref\n".(strlen($r))."\n%%EOF\n";
    }

    public function test_il_codice_apre_solo_i_documenti_scelti_della_propria_persona(): void
    {
        $r = $this->registra();
        $suo = $this->chiedi($r, $this->vice);
        $mio = $this->chiedi($r);
        $nonScelto = $this->chiedi($this->registra());
        $this->actingAs($this->dirigente);
        $h = $this->programma($mio);
        $this->post('/firme/computer', ['firme' => [$suo->id]])->assertStatus(409);
        $this->app['auth']->forgetGuards();
        $chi = $this->persona();
        foreach ([$suo, $nonScelto] as $f) {
            $this->getJson("/firme/programma/{$f->id}", $h)->assertNotFound();
            $this->manda("/firme/programma/{$f->id}/prepara", $h, Der::daPem($chi[0]))->assertNotFound();
            $this->manda("/firme/programma/{$f->id}", $h, 'x')->assertNotFound();
        }
        $this->getJson('/firme/programma', $h)->assertOk()->assertJsonCount(1, 'documenti')->assertJsonPath('documenti.0.id', (string) $mio->id);

        // La firma di un'altra persona non passa nemmeno con il codice giusto; quella buona vale una volta sola.
        foreach ([[self::ALTRO, 422], [self::FISCALE, 200], [self::FISCALE, 404]] as [$fiscale, $stato]) {
            $chi = $this->persona($fiscale);
            $file = $this->manda("/firme/programma/{$mio->id}/prepara", $h, Der::daPem($chi[0]))->getContent();
            $this->manda("/firme/programma/{$mio->id}", $h, $this->cms(PdfFirma::ultima($file)['contenuto'] ?? 'x', $chi))->assertStatus($stato);
        }
    }

    public function test_dati_rovinati_dal_programma_non_danno_errori_del_server(): void
    {
        $f = $this->chiedi($this->registra());
        $this->actingAs($this->dirigente);
        $h = $this->programma($f);
        $der = Der::daPem($this->persona()[0]);
        foreach (['', 'x', "\x30\x80", "\x30\x84\xff\xff\xff\xff", str_repeat("\x30\x03", 2000), substr($der, 0, 300), str_repeat('a', 70000), $der, Der::crea(0x30, Der::crea(6, 'a'), Der::crea(0xA0, Der::crea(0x30, Der::crea(2, "\1"))))] as $i => $corpo) {
            $i !== 7 && $this->manda("/firme/programma/{$f->id}/prepara", $h, $corpo)->assertStatus(422);
            $this->manda("/firme/programma/{$f->id}", $h, $corpo)->assertStatus(422);
        }
        $this->assertSame('da_firmare', $f->fresh()->stato);
    }

    public function test_il_codice_scade(): void
    {
        $f = $this->chiedi($this->registra());
        $this->actingAs($this->dirigente);
        $h = $this->programma($f);
        $this->travel(21)->minutes();
        $this->getJson('/firme/programma', $h)->assertUnauthorized();
    }

    public function test_il_codice_non_vale_dopo_la_disattivazione(): void
    {
        $f = $this->chiedi($this->registra());
        $this->actingAs($this->dirigente);
        $h = $this->programma($f);
        $this->getJson('/firme/programma', $h)->assertOk();
        $this->dirigente->forceFill(['attivo' => false])->save();
        $this->getJson('/firme/programma', $h)->assertUnauthorized();
    }

    public function test_il_codice_non_vale_dopo_l_uscita(): void
    {
        $f = $this->chiedi($this->registra());
        $this->actingAs($this->dirigente);
        $h = $this->programma($f);
        $this->getJson('/firme/programma', $h)->assertOk();
        $this->post('/logout')->assertRedirect();
        $this->getJson('/firme/programma', $h)->assertUnauthorized();
        $this->actingAs($this->dirigente);
        $this->getJson('/firme/programma', $this->programma($f))->assertOk();
    }

    public function test_il_codice_non_vale_dopo_il_cambio_della_password(): void
    {
        $f = $this->chiedi($this->registra());
        $this->actingAs($this->dirigente);
        $h = $this->programma($f);
        $this->dirigente->update(['password' => 'Nuova-password-di-prova-1']);
        $this->getJson('/firme/programma', $h)->assertUnauthorized();
    }

    public function test_il_codice_non_vale_per_chi_non_e_piu_in_servizio(): void
    {
        $u = User::where('username', 'docente.italiano')->firstOrFail();
        $f = $this->chiedi($this->registra(), $u);
        $this->actingAs($u);
        $h = $this->programma($f);
        $this->getJson('/firme/programma', $h)->assertOk();
        $u->docente->contratti()->delete();
        $u->docente->forceFill(['tempo_determinato' => true])->save();
        $this->getJson('/firme/programma', $h)->assertUnauthorized();
    }

    public function test_una_richiesta_tolta_durante_il_controllo_non_diventa_firmata(): void
    {
        $this->actingAs($this->dirigente);
        $f = $this->chiedi($this->registra());
        $this->mock(Revoca::class)->shouldReceive('stato')->andReturnUsing(function () use ($f) {
            Firma::whereKey($f->id)->update(['stato' => 'tolta']);

            return 'valido';
        });
        $this->carica($f, $this->firmaPdf($f->documento->originale(), $this->persona()))->assertSessionHasErrors();
        $this->assertSame('tolta', $f->fresh()->stato);
    }

    public function test_chi_firma_non_puo_cambiare_cio_che_si_legge(): void
    {
        $r = $this->registra();
        $prima = $this->chiedi($r);
        $this->actingAs($this->dirigente);
        $this->carica($prima, $this->firmaPdf($prima->documento->originale(), $this->persona()))->assertSessionHasNoErrors();
        $seconda = $this->chiedi($r, $this->vice);
        $base = $seconda->documento->contenuto();
        $this->actingAs($this->vice);
        $cambiato = $this->riscritto($base);
        $this->assertStringStartsWith($base, $cambiato);
        $this->carica($seconda, $this->firmaPdf($cambiato, $this->persona(self::ALTRO)))->assertSessionHasErrors();
        $this->assertSame('da_firmare', $seconda->fresh()->stato);
        $this->carica($seconda, $this->firmaPdf($base, $this->persona(self::ALTRO)))->assertSessionHasNoErrors();
    }

    public function test_un_pdf_con_pagine_ripetute_non_blocca_il_server(): void
    {
        $oggetti = ['<</Type /Catalog /Pages 2 0 R>>'];
        for ($i = 2; $i < 7; $i++) {
            $oggetti[] = '<</Type /Pages /Count 0 /Kids ['.implode(' ', array_fill(0, 12, ($i + 1).' 0 R')).']>>';
        }
        $oggetti[] = '<</Type /Pages /Count 0 /Kids []>>';
        $pdf = "%PDF-1.4\n";
        $indice = '';
        foreach ($oggetti as $i => $o) {
            $indice .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($i + 1)." 0 obj\n$o\nendobj\n";
        }
        $pdf .= "xref\n0 8\n0000000000 65535 f \n{$indice}trailer\n<</Size 8 /Root 1 0 R>>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
        $da = hrtime(true);
        try {
            PdfFirma::prepara($pdf, 'Mario Rossi', '', 0);
            $this->fail('Un PDF senza pagine non si può firmare.');
        } catch (RuntimeException) {
            $this->assertLessThan(2, (hrtime(true) - $da) / 1e9);
        }
    }

    public function test_un_indice_gonfiato_non_riempie_la_memoria(): void
    {
        $n = 2000000;
        $dati = gzcompress(str_repeat("\1", $n));
        $pdf = "%PDF-1.5\n1 0 obj\n<</Type /XRef /Size $n /W [1 0 0] /Root 2 0 R /Filter /FlateDecode /Length ".strlen($dati).">>\nstream\n$dati\nendstream\nendobj\nstartxref\n9\n%%EOF\n";
        $this->expectExceptionMessage('Il PDF ha troppi oggetti.');
        new LettorePdf($pdf);
    }

    public function test_il_programma_distribuito_rifiuta_collegamenti_e_risposte_ingannevoli(): void
    {
        $cartella = base_path('pacchetti/firma-tessera');
        $exe = "$cartella/resources/programma/FirmaTessera.exe";
        $this->assertStringStartsWith(hash_file('sha256', $exe), file_get_contents("$exe.sha256"));
        if (PHP_OS_FAMILY !== 'Windows') {
            $this->markTestSkipped('Il programma funziona solo su Windows.');
        }
        $p = Process::timeout(60)->run(['powershell', '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', "$cartella/prove/collegamenti.ps1"]);
        $this->assertSame(0, $p->exitCode(), $p->output().$p->errorOutput());
    }

    public function test_togliere_una_firma_richiede_di_poter_aprire_il_protocollo(): void
    {
        $r = $this->registra();
        $f = $this->chiedi($r);
        $r->forceFill(['riservata' => true])->save();
        $u = User::where('username', 'segreteria')->firstOrFail();
        $this->assertFalse($r->fresh()->apre($u));
        $this->assertTrue($u->gestisceProtocollo());
        $this->actingAs($u)->delete("/firme/{$f->id}")->assertForbidden();
        $this->assertSame('da_firmare', $f->fresh()->stato);
    }

    public function test_il_codice_e_casuale_e_sul_server_resta_solo_l_impronta(): void
    {
        $f = $this->chiedi($this->registra());
        $visti = [];
        for ($i = 0; $i < 50; $i++) {
            parse_str(substr(app(FirmeDigitali::class)->collegamento($this->dirigente, [$f]), strlen('firma-tessera:?')), $q);
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{48}$/', $q['c']);
            $visti[$q['c']] = true;
            $this->assertNull(cache('firma-tessera:'.$q['c']));
            $this->assertNotNull(cache('firma-tessera:'.hash('sha256', $q['c'])));
        }
        $this->assertCount(50, $visti);
    }
}
