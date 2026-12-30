<?php

namespace Tests\Feature;

use App\Models\Impostazione;
use App\Models\Protocollo\Fascicolo;
use App\Models\Protocollo\Giornaliero;
use App\Models\Protocollo\Marca;
use App\Models\Protocollo\Registrazione;
use App\Models\Protocollo\Scarto;
use App\Models\Protocollo\Versamento;
use App\Services\Conservatore;
use App\Services\FirmeRicevute;
use App\Services\PacchettiProtocollo;
use App\Services\Protocollo;
use App\Support\Segreti;
use Barryvdh\DomPDF\Facade\Pdf;
use FirmaTessera\Servizi\VerificaFirma;
use FirmaTessera\Supporto\CertificatiDiProva;
use FirmaTessera\Supporto\Der;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** Scarto, copie conformi, firme ricevute e servizi esterni del protocollo. */
class ProtocolloAutenticoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        Http::preventStrayRequests();
    }

    private function registra(string $nome = 'lettera.txt', string $contenuto = 'Testo', array $o = []): Registrazione
    {
        return app(Protocollo::class)->registra('entrata', 'Lettera', [['nome' => $nome, 'mime' => str_ends_with($nome, 'pdf') ? 'application/pdf' : 'application/octet-stream', 'contenuto' => $contenuto]], $o + ['corrispondenti' => [['nome' => 'Comune']]]);
    }

    private function invecchia(Registrazione $r, int $anno): void
    {
        DB::table('protocollo_registrazioni')->where('id', $r->id)->update(['anno' => $anno, 'numero' => 9000 + $r->id, 'registrata_il' => "$anno-03-01 09:00:00"]);
    }

    public function test_lo_scarto_elimina_solo_cio_che_e_scaduto_e_autorizzato(): void
    {
        $this->come('segreteria');
        $vecchio = $this->registra('vecchio.txt', 'Uno', ['conservazione' => 6]);
        $salvato = $this->registra('salvato.txt', 'Due', ['conservazione' => 6]);
        $sempre = $this->registra('sempre.txt', 'Tre', ['conservazione' => 9999]);
        $giovane = $this->registra('giovane.txt', 'Quattro', ['conservazione' => 6]);
        $aperto = $this->registra('aperto.txt', 'Cinque', ['conservazione' => 6]);
        foreach ([$vecchio, $salvato, $sempre, $aperto] as $r) {
            $this->invecchia($r, 2015);
        }
        // Con sei anni, il 2020 finisce di essere conservato alla fine del 2026.
        $this->invecchia($giovane, 2020);
        $f = Fascicolo::firstOrFail();
        $f->update(['chiuso_il' => null]);
        $f->registrazioni()->attach($aperto->id, ['inserita_il' => now()]);

        $this->post('/protocollo/impostazioni/scarti', ['fino_a' => 2025])->assertSessionHasNoErrors();
        $s = Scarto::firstOrFail();
        $this->assertEqualsCanonicalizing([$vecchio->id, $salvato->id], $s->righe()->pluck('registrazione_id')->all());
        $this->get("/protocollo/impostazioni/scarti/{$s->id}")->assertOk()->assertSee('Conserva');
        $this->get("/protocollo/impostazioni/scarti/{$s->id}/elenco")->assertOk();
        $this->put('/protocollo/impostazioni/scarti/righe/'.$s->righe()->firstWhere('registrazione_id', $salvato->id)->id, ['motivo' => 'Contenzioso aperto'])->assertSessionHasNoErrors();
        // La segreteria prepara, ma non decide.
        $this->post("/protocollo/impostazioni/scarti/{$s->id}/invia", ['inviata_il' => '2026-12-10'])->assertForbidden();

        $this->come('dirigente');
        $this->post("/protocollo/impostazioni/scarti/{$s->id}/esegui", ['modalita' => 'Cancellazione', 'conferma' => 1])->assertStatus(422);
        $this->post("/protocollo/impostazioni/scarti/{$s->id}/invia", ['inviata_il' => '2026-12-09'])->assertSessionHasNoErrors();
        $this->post("/protocollo/impostazioni/scarti/{$s->id}/autorizza", ['autorizzazione' => 'Soprintendenza, n. 55', 'autorizzata_il' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->post("/protocollo/impostazioni/scarti/{$s->id}/esegui", ['modalita' => 'Cancellazione'])->assertSessionHasErrors('conferma');
        $file = $vecchio->documenti()->first()->percorso;
        Storage::assertExists($file);
        $this->post("/protocollo/impostazioni/scarti/{$s->id}/esegui", ['modalita' => 'Cancellazione', 'conferma' => 1])->assertSessionHasNoErrors();

        Storage::assertMissing($file);
        $this->assertNotNull($vecchio->fresh()->scartata_il);
        $this->assertThrows(fn () => $vecchio->documenti()->first()->contenuto(), RuntimeException::class);
        $this->get("/protocollo/{$vecchio->id}")->assertOk()->assertSee('eliminati con lo scarto');
        $this->get('/protocollo/documenti/'.$vecchio->documenti()->first()->id)->assertForbidden();
        foreach ([$salvato, $sempre, $giovane, $aperto] as $r) {
            $this->assertNotSame('', $r->documenti()->first()->contenuto());
        }
        $this->assertSame('eseguita', $s->fresh()->stato);
        $this->assertSame(2, $s->fresh()->verbale->documenti()->count());
    }

    public function test_copia_conforme_da_scaricare_o_da_firmare(): void
    {
        $this->come('segreteria');
        $r = $this->registra('atto.pdf', Pdf::loadHTML('<p>Atto</p>')->output());
        $d = $r->documenti()->first();
        $file = $this->post("/protocollo/documenti/{$d->id}/conforme", ['originale' => 'informatico', 'uso' => 'Concorso'])->assertOk()->getContent();
        $this->assertStringStartsWith('%PDF', $file);
        $this->assertGreaterThan(1, preg_match_all('#/Type /Page\b#', $file));
        $this->post("/protocollo/documenti/{$d->id}/conforme", ['originale' => 'carta'])->assertSessionHasErrors('confrontata');
        $this->post("/protocollo/documenti/{$d->id}/conforme", ['originale' => 'carta', 'confrontata' => 1, 'dove' => 'armadio 2', 'allega' => 1])->assertSessionHasNoErrors();
        $this->assertSame(2, $r->documenti()->count());
        $this->assertSame(2, $r->variazioni()->where('cosa', 'copia conforme')->count());
    }

    /** Busta .p7m come quelle che arrivano per PEC. */
    private function p7m(string $contenuto, array $chi): string
    {
        $dir = sys_get_temp_dir().'/p7m'.bin2hex(random_bytes(5));
        file_put_contents("$dir.in", $contenuto);
        openssl_cms_sign("$dir.in", "$dir.out", $chi[0], $chi[1], [], OPENSSL_CMS_BINARY, OPENSSL_ENCODING_DER);
        $b = file_get_contents("$dir.out");
        array_map('unlink', ["$dir.in", "$dir.out"]);

        return $b;
    }

    public function test_firme_dei_file_ricevuti(): void
    {
        $ca = CertificatiDiProva::autorita();
        file_put_contents($prova = tempnam(sys_get_temp_dir(), 'ca'), $ca[0]);
        config(['firma-tessera.certificatori.prova' => $prova]);
        Storage::disk(config('firma-tessera.archivio.disco'))->put(config('firma-tessera.archivio.cartella').'/certificatori.json', json_encode(['letto' => now()->timestamp, 'scade' => now()->addYear()->timestamp, 'certificati' => []]));
        $this->travelBack();
        $busta = $this->p7m('Contenuto firmato', CertificatiDiProva::persona($ca, 'Mario', 'Rossi', 'RSSMRA80A01H501U'));
        $this->come('segreteria');
        $buono = $this->registra('offerta.pdf.p7m', $busta)->documenti()->first();
        $this->post("/protocollo/documenti/{$buono->id}/verifica")->assertSessionHasNoErrors();
        // Il certificatore di prova non ha un servizio di revoca: la firma è integra, ma lo si dice.
        $this->assertSame('dubbia', $buono->verifica()->first()->esito);
        $this->assertSame('Mario Rossi', $buono->verifica()->first()->firme[0]['nome']);
        $this->get("/protocollo/{$buono->registrazione_id}")->assertOk()->assertSee('Mario Rossi')->assertSee('revoca non controllata');
        $this->assertSame('Contenuto firmato', $this->get("/protocollo/documenti/{$buono->id}/contenuto")->assertOk()->getContent());

        $rotto = $this->registra('rotto.p7m', str_replace('Contenuto firmato', 'Contenuto cambiat', $busta))->documenti()->first();
        $this->registra('semplice.pdf', Pdf::loadHTML('<p>Senza firma</p>')->output());
        $this->assertSame(2, app(FirmeRicevute::class)->recenti());
        $this->assertSame('non_valida', $rotto->verifica()->first()->esito);
        $this->assertSame(0, app(FirmeRicevute::class)->recenti());
        unlink($prova);
    }

    public function test_marca_temporale(): void
    {
        $this->travelBack();
        $conf = tempnam(sys_get_temp_dir(), 'cnf');
        file_put_contents($conf, "[req]\ndistinguished_name=dn\n[dn]\n[tsa]\nkeyUsage=critical,digitalSignature\nextendedKeyUsage=critical,timeStamping\n");
        $k = openssl_pkey_new($o = ['config' => $conf, 'private_key_bits' => 2048, 'digest_alg' => 'sha256']);
        openssl_x509_export(openssl_csr_sign(openssl_csr_new(['CN' => 'Marca di prova'], $k, $o), null, $k, 30, $o + ['x509_extensions' => 'tsa']), $pem);
        $altera = false;
        Http::fake(['https://marca.example/*' => function (Request $q) use ($pem, $k, &$altera) {
            $d = Der::leggi($q->body())->figli();
            $impronta = $altera ? str_replace(substr($d[1]->tutto, -4), 'xxxx', $d[1]->tutto) : $d[1]->tutto;
            $dati = Der::crea(0x30, "\x02\x01\x01", "\x06\x03\x2a\x03\x04", $impronta, "\x02\x01\x07", Der::crea(0x18, gmdate('YmdHis').'Z'), $d[2]->tutto);

            return Http::response(Der::crea(0x30, Der::crea(0x30, "\x02\x01\x00"), $this->p7m($dati, [$pem, $k])));
        }]);
        $this->come('dirigente');
        $d = $this->registra()->documenti()->first();
        $this->post("/protocollo/documenti/{$d->id}/marca")->assertNotFound();
        $this->put('/protocollo/impostazioni/servizi/marca', ['marca_url' => 'http://marca.example/tsa'])->assertSessionHasErrors('marca_url');
        $this->put('/protocollo/impostazioni/servizi/marca', ['marca_url' => 'https://marca.example/tsa', 'marca_utente' => 'scuola', 'marca_password' => 'segreta', 'marca_automatica' => 1])->assertSessionHasNoErrors();
        $this->get('/protocollo/impostazioni/servizi')->assertOk()->assertDontSee('segreta');
        $this->put('/protocollo/impostazioni/servizi/marca', ['marca_url' => 'https://altro.example/tsa'])->assertSessionHasErrors('marca_password');
        $this->post("/protocollo/documenti/{$d->id}/marca")->assertSessionHasNoErrors();
        $m = Marca::firstOrFail();
        $this->assertSame('Marca di prova', $m->autorita);
        $this->assertLessThan(120, abs($m->ora->diffInSeconds(now())));
        $this->get("/protocollo/{$d->registrazione_id}")->assertOk()->assertSee('Marca temporale del');
        $this->get("/protocollo/marche/{$m->id}")->assertOk();
        $altera = true;
        $this->post("/protocollo/documenti/{$d->id}/marca")->assertSessionHasErrors();
        $this->assertSame(1, Marca::count());
        unlink($conf);
    }

    public function test_sigillo_elettronico_della_scuola(): void
    {
        $this->travelBack();
        $scuola = CertificatiDiProva::persona(CertificatiDiProva::autorita(), 'Istituto', 'Esempio', 'RSSMRA80A01H501U');
        Storage::disk(config('firma-tessera.archivio.disco'))->put(config('firma-tessera.archivio.cartella').'/certificatori.json', json_encode(['letto' => now()->timestamp, 'scade' => now()->addYear()->timestamp, 'certificati' => []]));
        $hash = null;
        Http::fake([
            '*/oauth2/token' => Http::response(['access_token' => 'abc']),
            '*/credentials/info' => Http::response(['cert' => ['certificates' => [base64_encode(Der::daPem($scuola[0]))]]]),
            '*/credentials/authorize' => function (Request $q) use (&$hash) {
                $hash = $q['hash'][0];

                return Http::response(['SAD' => 'permesso']);
            },
            '*/signatures/signHash' => function (Request $q) use ($scuola, &$hash) {
                // Il fornitore firma un'impronta già calcolata: PKCS#1 con il prefisso di SHA-256.
                openssl_private_encrypt(hex2bin('3031300d060960864801650304020105000420').base64_decode($q['hash'][0]), $f, $scuola[1]);

                return $q['hash'][0] === $hash ? Http::response(['signatures' => [base64_encode($f)]]) : Http::response(['error' => 'hash'], 400);
            },
        ]);
        $this->come('dirigente');
        $this->put('/protocollo/impostazioni/servizi/sigillo', ['sigillo_url' => 'https://sigillo.example/csc/v1', 'sigillo_accesso' => 'oauth2', 'sigillo_utente' => 'app', 'sigillo_segreto' => 'chiave', 'sigillo_credenziale' => 'C1', 'sigillo_pin' => '1234'])->assertSessionHasNoErrors();
        $r = $this->registra('atto.pdf', Pdf::loadHTML('<p>Atto</p>')->output());
        $this->post('/protocollo/documenti/'.$r->documenti()->first()->id.'/sigilla')->assertSessionHasNoErrors();
        $d = $r->documenti()->get()->last();
        $this->assertSame('atto-sigillato.pdf', $d->nome);
        $this->assertSame('Istituto Esempio', app(VerificaFirma::class)->pdf($d->contenuto())[0]['nome']);
        $this->come('segreteria');
        $this->post('/protocollo/documenti/'.$r->documenti()->first()->id.'/sigilla')->assertForbidden();
    }

    public function test_invio_al_conservatore(): void
    {
        $this->come('dirigente');
        $dati = ['conservatore_modo' => 'sftp', 'conservatore_url' => 'sftp://conserva.example/scuola', 'conservatore_utente' => 'scuola', 'conservatore_password' => 'segreta', 'conservatore_automatico' => 1];
        $this->put('/protocollo/impostazioni/servizi/conservatore', $dati)->assertSessionHasErrors('conservatore_impronta');
        $this->put('/protocollo/impostazioni/servizi/conservatore', $dati + ['conservatore_impronta' => 'SHA256:'.str_repeat('A', 43)])->assertSessionHasNoErrors();
        $this->assertSame('segreta', Segreti::leggi('conservatore_password'));
        $this->invecchiaDi($this->registra());

        $finto = new class(app(PacchettiProtocollo::class)) extends Conservatore
        {
            public array $spediti = [];

            public bool $guasto = true;

            protected function spedisci(string $file, string $nome): void
            {
                if ($this->guasto) {
                    throw new RuntimeException('Server spento');
                }
                $this->spediti[$nome] = filesize($file);
            }
        };
        $this->assertSame('Server spento', $finto->giornaliero()->errore);
        $this->get('/protocollo/impostazioni/conservazione')->assertOk()->assertSee('Server spento')->assertSee('Invia al conservatore');
        $finto->guasto = false;
        $this->assertNotNull($finto->giornaliero()->inviato_il);
        $this->assertCount(1, $finto->spediti);
        $this->assertSame(1, Versamento::count());
        $this->assertNull($finto->giornaliero());
        Impostazione::scrivi('conservatore_automatico', '0');
        $this->assertNull($finto->giornaliero());
        $this->assertSame(0, Giornaliero::whereNull('sha256')->count());
    }

    private function invecchiaDi(Registrazione $r): void
    {
        DB::table('protocollo_registrazioni')->where('id', $r->id)->update(['registrata_il' => now()->subDay()]);
    }
}
