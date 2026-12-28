<?php

namespace FirmaTessera\Tests;

use FirmaTessera\FirmaTesseraServiceProvider;
use FirmaTessera\Servizi\FirmeDigitali;
use FirmaTessera\Supporto\CertificatiDiProva;
use FirmaTessera\Supporto\PdfFirma;
use FPDF;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Orchestra\Testbench\TestCase as Base;

abstract class TestCase extends Base
{
    use RefreshDatabase;

    protected const FISCALE = 'RSSMRA70A01H501S';

    protected const ALTRO = 'VRDLGU80A01H501X';

    /** @var array{0: string, 1: mixed} creata una volta sola: le chiavi sono lente da fare */
    private static ?array $ca = null;

    private static array $persone = [];

    protected Utente $mario;

    protected function getPackageProviders($app): array
    {
        return [FirmaTesseraServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('cache.default', 'array');
    }

    protected function defineDatabaseMigrations(): void
    {
        foreach (['utenti', 'pratiche'] as $tabella) {
            Schema::dropIfExists($tabella);
        }
        Schema::create('utenti', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('codice_fiscale')->nullable();
            $t->boolean('sospeso')->default(false);
        });
        Schema::create('pratiche', fn (Blueprint $t) => $t->id());
    }

    protected function defineRoutes($router): void
    {
        Route::get('login', fn () => 'login')->name('login');
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        $this->fiducia([self::ca()[0]]);
        // Il nome dell'account è diverso da quello del certificato, per vedere quale finisce sul documento.
        $this->mario = Utente::create(['name' => 'Account di Mario', 'codice_fiscale' => self::FISCALE]);
    }

    protected function fiducia(array $certificati): void
    {
        Storage::disk('local')->put('firma-tessera/certificatori.json', json_encode(['letto' => time(), 'scade' => time() + 86400, 'certificati' => $certificati]));
    }

    protected static function ca(): array
    {
        return self::$ca ??= CertificatiDiProva::autorita();
    }

    /** Certificato e chiave di Mario Rossi. */
    protected static function persona(string $fiscale = self::FISCALE, string $uso = 'firma'): array
    {
        return self::$persone["$fiscale-$uso"] ??= CertificatiDiProva::persona(self::ca(), 'Mario', 'Rossi', $fiscale, $uso);
    }

    protected function firme(): FirmeDigitali
    {
        return $this->app->make(FirmeDigitali::class);
    }

    protected static function pdf(string $testo = 'Documento di prova', int $pagine = 1): string
    {
        $f = new FPDF;
        $f->SetFont('Helvetica', '', 14);
        for ($i = 0; $i < $pagine; $i++) {
            $f->AddPage();
            $f->Cell(0, 10, $testo);
        }

        return $f->Output('S');
    }

    protected function cms(string $dati, array $chi, int $opzioni = OPENSSL_CMS_DETACHED): string
    {
        [$a, $b] = [tempnam(sys_get_temp_dir(), 'f'), tempnam(sys_get_temp_dir(), 'f')];
        file_put_contents($a, $dati);
        $this->assertTrue(openssl_cms_sign($a, $b, $chi[0], $chi[1], [], OPENSSL_CMS_BINARY | $opzioni, OPENSSL_ENCODING_DER));
        $r = file_get_contents($b);
        unlink($a);
        unlink($b);

        return $r;
    }

    protected function firmaPdf(string $file, array $chi): string
    {
        $pronto = PdfFirma::prepara($file, 'Mario Rossi', 'Prova', 1_800_000_000, config('firma-tessera.scritta.testo'));

        return PdfFirma::inserisci($pronto, $this->cms(PdfFirma::ultima($pronto)['contenuto'], $chi));
    }
}
