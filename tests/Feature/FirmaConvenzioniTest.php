<?php

namespace Tests\Feature;

use App\Mail\Messaggio;
use App\Models\Avviso;
use App\Models\Fsl\Collegamento;
use App\Models\Fsl\Convenzione;
use App\Models\Fsl\Struttura;
use App\Models\Impostazione;
use App\Models\LogAttivita;
use App\Models\User;
use App\Services\Cns;
use App\Services\ConvenzioniFsl;
use App\Services\FirmaConvenzioni;
use App\Services\RevocaCarta;
use App\Support\ModuliRegistro;
use App\Support\PdfAggiunte;
use Barryvdh\DomPDF\Facade\Pdf;
use FirmaTessera\Modelli\Firma;
use FirmaTessera\Servizi\FirmeDigitali;
use FirmaTessera\Servizi\Revoca;
use FirmaTessera\Supporto\CertificatiDiProva;
use FirmaTessera\Supporto\Der;
use FirmaTessera\Supporto\PdfFirma;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** Firma delle convenzioni da un collegamento: dati di conferma, controllo del file e firma del dirigente. */
class FirmaConvenzioniTest extends TestCase
{
    private const CF = 'RSSMRA70A01H501S';

    private const IVA = '01234567897';

    private array $ca;

    private array $cie;

    private string $fileCie;

    private string $esito = 'valido';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->travelBack(); // I certificati di prova valgono dal momento vero in cui nascono.
        $this->ca = CertificatiDiProva::autorita();
        $this->cie = CertificatiDiProva::autorita('Ministero di prova');
        $this->fileCie = tempnam(sys_get_temp_dir(), 'cie');
        file_put_contents($this->fileCie, $this->cie[0]);
        config(['firma_esterna.cie' => $this->fileCie]);
        Storage::put('firma-tessera/certificatori.json', json_encode(['letto' => now()->timestamp, 'scade' => now()->addMonth()->timestamp, 'certificati' => [$this->ca[0]]]));
        Storage::put(Cns::AUTORITA, $this->ca[0]);
        Impostazione::scrivi('fsl_firma_online', '1');
        $this->mock(Revoca::class)->shouldReceive('stato')->andReturnUsing(fn () => $this->esito);
    }

    protected function tearDown(): void
    {
        unlink($this->fileCie);
        parent::tearDown();
    }

    private function revoca(string $stato): void
    {
        $this->esito = $stato;
    }

    private function convenzione(): Convenzione
    {
        $s = Struttura::create(['nome' => 'Officina Prova srl', 'tipo' => 'impresa', 'codice_fiscale' => self::IVA, 'rappresentante' => 'Mario Rossi', 'email' => 'azienda@example.com', 'attiva' => true]);
        $c = app(ConvenzioniFsl::class)->crea($s, today()->format('Y-m-d'), today()->addYear()->format('Y-m-d'), $this->utente());
        app(ConvenzioniFsl::class)->prepara($c);

        return $c->fresh();
    }

    private function utente(string $nome = 'dirigente'): User
    {
        return User::where('username', $nome)->firstOrFail();
    }

    private function collegamento(?Convenzione $c = null): Collegamento
    {
        return app(FirmaConvenzioni::class)->crea($c ?? $this->convenzione(), 'Mario Rossi', self::CF, 15, $this->utente());
    }

    /** Dall'inizio alla pagina di firma. @return string il PDF scaricato */
    private function entra(Collegamento $l): string
    {
        $url = "/firma-convenzione/{$l->token}";
        $this->post($url, ['partita_iva' => 'IT '.self::IVA, 'codice_fiscale' => strtolower(self::CF)])->assertRedirect();

        return $this->get("$url/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
    }

    private function carica(Collegamento $l, string $file)
    {
        return $this->from("/firma-convenzione/{$l->token}")->post("/firma-convenzione/{$l->token}/file", ['file' => UploadedFile::fake()->createWithContent('firmato.p7m', $file)]);
    }

    private function persona(string $uso = 'firma', string $cf = self::CF, ?array $ca = null): array
    {
        return CertificatiDiProva::persona($ca ?? $this->ca, 'Mario', 'Rossi', $cf, $uso);
    }

    private function cms(string $dati, array $chi, int $opzioni = 0): string
    {
        [$a, $b] = [tempnam(sys_get_temp_dir(), 'f'), tempnam(sys_get_temp_dir(), 'f')];
        file_put_contents($a, $dati);
        // Senza OPENSSL_CMS_DETACHED il documento resta dentro la firma, come in un .p7m.
        $this->assertTrue(openssl_cms_sign($a, $b, $chi[0], $chi[1], [], OPENSSL_CMS_BINARY | $opzioni, OPENSSL_ENCODING_DER));
        $r = file_get_contents($b);
        unlink($a);
        unlink($b);

        return $r;
    }

    private function pades(string $pdf, array $chi): string
    {
        $pronto = PdfFirma::prepara($pdf, 'Mario Rossi', 'Prova', now()->timestamp, 'Firmato da :nome');

        return PdfFirma::inserisci($pronto, $this->cms(PdfFirma::ultima($pronto)['contenuto'], $chi, OPENSSL_CMS_DETACHED));
    }

    public function test_dal_collegamento_alla_convenzione_attiva(): void
    {
        $c = $this->convenzione();
        $this->entra_come('segreteria')->post("/scuola-lavoro/convenzioni/{$c->id}/collegamento", ['rappresentante' => 'Mario Rossi', 'rappresentante_cf' => self::CF, 'giorni' => 15])->assertSessionHasNoErrors();
        $l = $c->collegamenti()->first();
        $this->get("/scuola-lavoro/convenzioni/{$c->id}")->assertOk()->assertSee($l->indirizzo())->assertSee('data-copia', false);
        $this->assertSame(self::CF, $c->struttura->fresh()->rappresentante_cf);
        // Il token è cifrato nel database e non finisce nel registro delle attività.
        $this->assertStringNotContainsString($l->token, json_encode($l->getRawOriginal()));
        $this->assertStringNotContainsString($l->token, LogAttivita::all()->toJson());
        auth()->logout();

        $pdf = $this->entra($l);
        $this->get("/firma-convenzione/{$l->token}")->assertOk()->assertSee(['CIE Sign', 'Firme elettroniche accettate', 'svg/firme/cns.svg'])->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        // Lo stesso file, sempre: altrimenti non si potrebbe confrontare.
        $this->assertSame($pdf, $this->get("/firma-convenzione/{$l->token}/pdf")->getContent());
        $firmato = $this->cms($pdf, $this->persona('accesso', ca: $this->cie));
        $this->carica($l, $firmato)->assertSessionHasNoErrors();
        $c = $c->fresh();
        $this->assertSame('da_firmare', $c->stato, 'Manca ancora la firma della scuola');
        $this->assertSame(['cie', 'Mario Rossi', self::CF], [$c->dall_azienda->verifica['modo'], $c->dall_azienda->verifica['nome'], $c->dall_azienda->verifica['fiscale']]);
        $this->assertTrue(Avviso::where('titolo', 'Convenzione firmata dall\'azienda')->whereNull('letto_il')->exists());
        $this->get("/firma-convenzione/{$l->token}")->assertOk()->assertSee('è stata firmata');
        $this->carica($l, $firmato)->assertRedirect();
        $this->assertSame(1, $c->documenti()->count());

        // La scuola carica la copia completa: deve contenere quella dell'azienda.
        $this->entra_come('segreteria');
        $carica = fn (string $f) => $this->post("/scuola-lavoro/convenzioni/{$c->id}/documenti", ['tipo' => 'firmato', 'firma' => 'digitale', 'file' => UploadedFile::fake()->createWithContent('completa.p7m', $f)]);
        $d = $this->utente();
        $d->forceFill(['codice_fiscale' => 'VRDLGI75B02F205O'])->save();
        $preside = $this->persona(cf: 'VRDLGI75B02F205O');
        $carica($this->cms($pdf, $preside))->assertSessionHasErrors('file');
        $carica($firmato)->assertSessionHasErrors('file');
        // Una firma valida ma di un'altra persona, anche se è quella dell'azienda, non basta.
        foreach (['BNCLRA80A41F205X', self::CF] as $altro) {
            $carica($this->cms($firmato, $this->persona(cf: $altro)))->assertSessionHasErrors(['file' => 'La firma non è del dirigente scolastico: il codice fiscale del certificato è diverso da quello nella sua scheda.']);
        }
        // Né una scansione, che salterebbe il controllo.
        $this->post("/scuola-lavoro/convenzioni/{$c->id}/documenti", ['tipo' => 'firmato', 'firma' => 'carta', 'originale' => 'Archivio', 'file' => UploadedFile::fake()->createWithContent('scansione.pdf', $pdf)])->assertSessionHasErrors('file');
        // Un dirigente appena registrato conta dal primo accesso, e chi non è più in servizio non conta più.
        $nuovo = $this->altroDirigente();
        Impostazione::scrivi('cambio_dirigente', json_encode(['nuovo' => $nuovo->id, 'autore' => $d->id, 'il' => '', 'atto' => '']));
        $carica($this->cms($firmato, $this->persona(cf: 'BNCLRA80A41F205X')))->assertSessionHasErrors('file');
        Impostazione::scrivi('cambio_dirigente', null);
        $d->update(['attivo' => false]);
        $carica($this->cms($firmato, $preside))->assertSessionHasErrors('file');
        $d->update(['attivo' => true]);
        $nuovo->update(['attivo' => false]);
        $this->assertSame('da_firmare', $c->fresh()->stato);
        $carica($this->cms($firmato, $preside))->assertSessionHasNoErrors();
        $c = $c->fresh();
        $this->assertSame('attiva', $c->stato);
        $this->assertCount(2, $c->firmata->firmeVerificate());
        $this->assertFalse(Avviso::where('titolo', 'Convenzione firmata dall\'azienda')->whereNull('letto_il')->exists());
        $this->get("/scuola-lavoro/convenzioni/{$c->id}")->assertOk()->assertSee('Verificata: Firma con carta d&#039;identità elettronica di Mario Rossi', false);
    }

    private function entra_come(string $nome): self
    {
        $this->actingAs($this->utente($nome));

        return $this;
    }

    public function test_dati_sbagliati_scadenza_e_annullamento(): void
    {
        $this->get('/firma-convenzione/'.str_repeat('a', 48))->assertNotFound()->assertSee('non è valido');
        $l = $this->collegamento();
        $url = "/firma-convenzione/{$l->token}";
        $this->get($url)->assertOk()->assertDontSee($l->convenzione->codice)->assertDontSee('Officina Prova');
        $this->get("$url/pdf")->assertRedirect();
        $this->carica($l, 'x')->assertRedirect();
        $this->from($url)->post($url, ['partita_iva' => self::IVA, 'codice_fiscale' => 'VRDLGI75B02F205O'])->assertSessionHasErrors();
        $this->get("$url/pdf")->assertRedirect();
        $this->entra($l);
        $this->assertSame(0, $l->fresh()->tentativi);
        $this->travel(61)->minutes();
        $this->get("$url/pdf")->assertRedirect();
        foreach (range(1, 5) as $i) {
            $this->from($url)->post($url, ['partita_iva' => '00000000000', 'codice_fiscale' => self::CF]);
        }
        $this->assertSame('bloccato', $l->fresh()->motivo);
        $this->post($url, ['partita_iva' => self::IVA, 'codice_fiscale' => self::CF])->assertNotFound();

        $due = $this->collegamento($l->convenzione);
        $tre = $this->collegamento($l->convenzione);
        $this->get("/firma-convenzione/{$due->token}")->assertNotFound();
        $this->travel(16)->days();
        $this->get("/firma-convenzione/{$tre->token}")->assertNotFound();
        $this->travelBack();
        $this->get("/firma-convenzione/{$tre->token}")->assertOk();
        // Se il testo torna bozza, il collegamento riguardava un documento superato.
        $this->entra_come('segreteria')->post("/scuola-lavoro/convenzioni/{$l->convenzione_id}/bozza")->assertSessionHasNoErrors();
        $this->get("/firma-convenzione/{$tre->token}")->assertNotFound();
        $this->delete("/scuola-lavoro/convenzioni/{$l->convenzione_id}/collegamento")->assertSessionHasNoErrors();
    }

    public function test_firme_rifiutate(): void
    {
        $l = $this->collegamento();
        $pdf = $this->entra($l);
        $altro = Pdf::loadHTML('<p>Altro testo</p>')->output();
        $buona = $this->cms($pdf, $this->persona());
        $rovinata = $buona;
        $rovinata[intdiv(strlen($pdf), 2)] = chr(ord($rovinata[intdiv(strlen($pdf), 2)]) ^ 1);
        foreach ([
            'senza firma' => $pdf, 'documento diverso' => $this->cms($altro, $this->persona()), 'file qualsiasi' => 'ciao', 'PDF diverso' => $altro, 'cambiata' => $rovinata,
            'altra persona' => $this->cms($pdf, $this->persona(cf: 'VRDLGI75B02F205O')),
            'ente sconosciuto' => $this->cms($pdf, $this->persona(ca: CertificatiDiProva::autorita('Finto'))),
            'certificato di accesso di un ente di firma' => $this->cms($pdf, $this->persona('accesso')),
            'PDF con aggiunte' => $pdf."\n% aggiunta\n",
        ] as $caso => $file) {
            $this->carica($l, $file);
            $this->assertNull($l->fresh()->firmato_il, $caso);
            $this->assertNotNull(session('errors'), $caso);
            cache()->flush();
        }
        foreach (['revocato', 'ignoto'] as $stato) {
            $this->revoca($stato);
            $this->carica($l, $buona)->assertSessionHasErrors();
        }
        $this->assertNull($l->fresh()->firmato_il);
        $this->revoca('valido');
        $this->carica($l, $buona)->assertSessionHasNoErrors();
        $this->assertSame('qualificata', $l->convenzione->fresh()->dall_azienda->verifica['modo']);
    }

    /** Il certificato CNS di una tessera, che non è un certificato di firma. */
    private function cns(string $cf): array
    {
        $conf = tempnam(sys_get_temp_dir(), 'cnf');
        file_put_contents($conf, "[req]\ndistinguished_name=dn\n[dn]\n[cns]\nkeyUsage=critical,digitalSignature\nextendedKeyUsage=clientAuth\ncertificatePolicies=1.3.76.16.2.1\n");
        $o = ['config' => $conf, 'private_key_bits' => 2048, 'digest_alg' => 'sha256'];
        $k = openssl_pkey_new($o);
        openssl_x509_export(openssl_csr_sign(openssl_csr_new(['CN' => $cf.'/1234567890123456.abcDEF', 'GN' => 'Mario', 'SN' => 'Rossi'], $k, $o), $this->ca[0], $this->ca[1], 30, $o + ['x509_extensions' => 'cns'], 77), $pem);
        unlink($conf);

        return [$pem, $k];
    }

    public function test_cns(): void
    {
        $l = $this->collegamento();
        $pdf = $this->entra($l);
        // L'ente della carta non è fra i certificatori di firma: vale perché è una CNS.
        $this->carica($l, $this->cms($pdf, $this->cns(self::CF)))->assertSessionHasNoErrors();
        $this->assertSame('cns', $l->convenzione->fresh()->dall_azienda->verifica['modo']);
    }

    public function test_pdf_firmato_e_aggiunte_nascoste(): void
    {
        $l = $this->collegamento();
        $pdf = $this->entra($l);
        $uno = $this->pades($pdf, $this->persona());
        PdfAggiunte::controlla($pdf, $uno);
        PdfAggiunte::controlla($uno, $this->pades($uno, $this->persona(cf: 'VRDLGI75B02F205O')));
        // Chi aggiunge in fondo una versione nuova di una pagina o del testo cambia ciò che si legge, non ciò che è firmato.
        preg_match('/(\d+) 0 obj\s*<<[^>]*\/Type \/Page\b.*?endobj/s', $pdf, $pagina);
        preg_match('/\/Contents (\d+) 0 R/', $pdf, $testo);
        $coda = function (string $oggetti) use ($pdf) {
            preg_match('/trailer\s*<<(.*?)>>\s*startxref\s+(\d+)/s', $pdf, $t);
            $file = $pdf."\n";
            $indice = '';
            foreach (preg_split('/(?=^\d+ 0 obj)/m', $oggetti, -1, PREG_SPLIT_NO_EMPTY) as $x) {
                $indice .= sprintf("%d 1\n%010d 00000 n \n", (int) $x, strlen($file));
                $file .= $x;
            }

            return $file.'xref'."\n".$indice.'trailer'."\n<<{$t[1]}\n/Prev {$t[2]}>>\nstartxref\n".strlen($file)."\n%%EOF\n";
        };
        $stream = "{$testo[1]} 0 obj\n<< /Length 4 >>\nstream\nq Q\n\nendstream\nendobj\n";
        foreach (['testo' => $stream, 'pagina' => preg_replace('/\/Contents \d+ 0 R/', '/Contents 1 0 R', $pagina[0])."\n", 'script' => "9000 0 obj\n<< /S /J#61vaScript /JS (app.alert\\(1\\)) >>\nendobj\n"] as $caso => $oggetti) {
            $file = $coda($oggetti);
            try {
                PdfAggiunte::controlla($pdf, $file);
                $this->fail("Accettata un'aggiunta: $caso");
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->carica($l, $this->pades($coda($stream), $this->persona()))->assertSessionHasErrors();
        $this->carica($l, $uno)->assertSessionHasNoErrors();
        $this->assertSame('pades', $l->convenzione->fresh()->dall_azienda->verifica['formato']);
    }

    /** Senza protocollo e senza il modulo Firma digitale il dirigente firma con un suo programma, anche con la CNS. */
    public function test_due_firme_a_protocollo_spento(): void
    {
        ModuliRegistro::imposta('protocollo', false);
        $this->assertFalse(modulo('protocollo') || modulo('firma'));
        $l = $this->collegamento();
        $azienda = $this->cms($this->entra($l), $this->persona('accesso', ca: $this->cie));
        $this->carica($l, $azienda)->assertSessionHasNoErrors();
        $c = $l->convenzione->fresh();
        $this->entra_come('segreteria')->get("/scuola-lavoro/convenzioni/{$c->id}")->assertOk()->assertSee('Ora firma il dirigente')->assertDontSee('Chiedi la firma al dirigente');
        $this->assertSame($azienda, $this->get("/scuola-lavoro/documenti/{$c->dall_azienda->id}")->assertOk()->streamedContent());
        $this->utente()->forceFill(['codice_fiscale' => 'VRDLGI75B02F205O'])->save();
        $completa = $this->cms($azienda, $this->cns('VRDLGI75B02F205O'));
        $this->post("/scuola-lavoro/convenzioni/{$c->id}/documenti", ['tipo' => 'firmato', 'firma' => 'digitale', 'file' => UploadedFile::fake()->createWithContent('completa.p7m', $completa)])->assertSessionHasNoErrors();
        $c = $c->fresh();
        $this->assertSame('attiva', $c->stato);
        $this->assertSame(['cie', 'cns'], [$c->firmata->verifica['azienda']['modo'], $c->firmata->verifica['scuola']['modo']]);
        $this->get("/scuola-lavoro/convenzioni/{$c->id}")->assertOk();
    }

    public function test_firma_del_dirigente_dal_registro(): void
    {
        // Il modulo Firma digitale non ha bisogno del protocollo.
        ModuliRegistro::imposta('protocollo', false);
        ModuliRegistro::imposta('firma', true);
        $l = $this->collegamento();
        $this->carica($l, $this->pades($this->entra($l), $this->persona()))->assertSessionHasNoErrors();
        $d = $this->utente();
        $d->forceFill(['codice_fiscale' => 'VRDLGI75B02F205O'])->save();
        $c = $l->convenzione->fresh();
        $this->entra_come('segreteria')->get("/scuola-lavoro/convenzioni/{$c->id}")->assertOk()->assertSee('Chiedi la firma al dirigente');
        $this->post("/scuola-lavoro/convenzioni/{$c->id}/firma-dirigente")->assertSessionHasNoErrors();
        $this->post("/scuola-lavoro/convenzioni/{$c->id}/firma-dirigente")->assertSessionHasErrors();
        $f = Firma::where('firmatario_id', $d->id)->where('stato', 'da_firmare')->latest('id')->first();
        $this->entra_come('dirigente')->get('/firme')->assertOk()->assertSee($c->codice);
        app(FirmeDigitali::class)->accetta($f, $this->pades($f->documento->contenuto(), $this->persona(cf: 'VRDLGI75B02F205O')));
        $c = $c->fresh();
        $this->assertSame('attiva', $c->stato);
        $this->assertCount(2, $c->firmata->firmeVerificate());
    }

    private function altroDirigente(): User
    {
        return User::create(['cognome' => 'Bianchi', 'nome' => 'Laura', 'username' => 'laura.bianchi.prova', 'ruolo' => 'dirigente', 'attivo' => true, 'password' => 'Prova-1234-prova', 'codice_fiscale' => 'BNCLRA80A41F205X']);
    }

    /** La richiesta può restare aperta mentre cambia il dirigente: la firma di chi non lo è più non attiva la convenzione. */
    public function test_firma_di_chi_non_e_piu_dirigente(): void
    {
        ModuliRegistro::imposta('firma', true);
        $l = $this->collegamento();
        $this->carica($l, $this->pades($this->entra($l), $this->persona()))->assertSessionHasNoErrors();
        $d = $this->utente();
        $d->forceFill(['codice_fiscale' => 'VRDLGI75B02F205O'])->save();
        $c = $l->convenzione->fresh();
        app(FirmaConvenzioni::class)->chiediAlDirigente($c, $d);
        $f = Firma::where('firmatario_id', $d->id)->where('stato', 'da_firmare')->latest('id')->first();
        $this->altroDirigente();
        $d->forceFill(['ruolo' => 'docente'])->save();
        app(FirmeDigitali::class)->accetta($f, $this->pades($f->documento->contenuto(), $this->persona(cf: 'VRDLGI75B02F205O')));
        $this->assertSame('da_firmare', $c->fresh()->stato);
        $this->assertTrue(Avviso::where('titolo', 'Firma della convenzione non valida per la scuola')->exists());
    }

    public function test_email_permessi_e_spento_di_partenza(): void
    {
        Mail::fake();
        $c = $this->convenzione();
        $l = $this->collegamento($c);
        config(['mail.default' => 'log']);
        $this->entra_come('segreteria')->get("/scuola-lavoro/convenzioni/{$c->id}")->assertOk()->assertSee('copia il collegamento')->assertDontSee('Invia per email');
        $this->post("/scuola-lavoro/convenzioni/{$c->id}/collegamento/email", ['email' => 'azienda@example.com'])->assertSessionHasErrors();
        config(['mail.default' => 'smtp']);
        $this->get("/scuola-lavoro/convenzioni/{$c->id}")->assertSee('Invia per email');
        $this->post("/scuola-lavoro/convenzioni/{$c->id}/collegamento/email", ['email' => 'azienda@example.com'])->assertSessionHasNoErrors();
        Mail::assertSent(Messaggio::class, fn ($m) => $m->hasTo('azienda@example.com') && $m->collegamento === $l->indirizzo() && ! str_contains(implode($m->righe), self::CF));
        $this->assertSame('azienda@example.com', $l->fresh()->inviato_a);

        foreach (['docente.scienze', 'studente1', 'genitore1'] as $chi) {
            $this->entra_come($chi)->post("/scuola-lavoro/convenzioni/{$c->id}/collegamento", [])->assertForbidden();
            $this->delete("/scuola-lavoro/convenzioni/{$c->id}/collegamento")->assertForbidden();
        }
        $this->entra_come('segreteria')->put('/scuola-lavoro/firma-online', ['attiva' => 0])->assertForbidden();
        $this->entra_come('dirigente')->get('/scuola-lavoro/strutture')->assertOk()->assertSee('Firma online delle aziende');
        $this->put('/scuola-lavoro/firma-online', ['attiva' => 0])->assertSessionHasNoErrors();
        $this->get("/scuola-lavoro/convenzioni/{$c->id}")->assertOk()->assertDontSee('Oppure senza collegamento');
        $this->get("/firma-convenzione/{$l->token}")->assertNotFound();
        $this->assertTrue($l->fresh()->aperto());
    }

    /** Il servizio della CIE risponde senza scadenza: conta quando ha prodotto la risposta. */
    public function test_risposta_sulla_revoca_senza_scadenza(): void
    {
        $this->forgetMock(Revoca::class);
        [$pem] = $this->persona('accesso', ca: $this->cie);
        $c = Der::certificato(Der::daPem($pem));
        $e = Der::certificato(Der::daPem($this->cie[0]));
        $risposta = function (int $quando) use ($c, $e) {
            $ora = Der::crea(0x18, gmdate('YmdHis', $quando).'Z');
            $id = Der::crea(0x30, Der::crea(0x30, "\x06\x05\x2b\x0e\x03\x02\x1a", "\x05\x00"), Der::crea(4, sha1($e['nome'], true)), Der::crea(4, sha1($e['chiave'], true)), $c['seriale']);
            $dati = Der::crea(0x30, Der::crea(0xA2, Der::crea(4, sha1($e['chiave'], true))), $ora, Der::crea(0x30, Der::crea(0x30, $id, "\x80\x00", $ora)));
            openssl_sign($dati, $firma, $this->cie[1], 'sha256');
            $base = Der::crea(0x30, $dati, Der::crea(0x30, "\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x0b", "\x05\x00"), Der::crea(3, "\0", $firma));

            return Der::crea(0x30, "\x0a\x01\x00", Der::crea(0xA0, Der::crea(0x30, "\x06\x09\x2b\x06\x01\x05\x05\x07\x30\x01\x01", Der::crea(4, $base))));
        };
        Http::fakeSequence()->push($risposta(time()))->push($risposta(time() - 3 * 86400));
        $stato = fn () => app(Revoca::class)->stato($pem, $this->cie[0], 'https://ocsp.example.test', false);
        $this->assertSame(['valido', 'ignoto'], [$stato(), $stato()]);
    }

    public function test_revoca_cns_sconosciuta(): void
    {
        $this->assertNull(app(RevocaCarta::class)->emittente($this->persona(ca: $this->cie)[0]));
    }
}
