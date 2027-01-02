<?php

namespace Tests\Feature;

use App\Models\Avviso;
use App\Models\Circolare;
use App\Models\Protocollo\Registrazione;
use App\Models\Protocollo\Regola;
use App\Models\User;
use App\Services\FirmeProtocollo;
use App\Services\Protocollo;
use App\Services\Segnatura;
use App\Support\ModuliRegistro;
use Barryvdh\DomPDF\Facade\Pdf;
use FirmaTessera\Modelli\Firma;
use FirmaTessera\Servizi\Revoca;
use FirmaTessera\Servizi\VerificaFirma;
use FirmaTessera\Supporto\CertificatiDiProva;
use FirmaTessera\Supporto\Der;
use FirmaTessera\Supporto\PdfFirma;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Firma elettronica qualificata: timbro prima della firma, controllo del certificato e versioni firmate. */
class FirmaDigitaleTest extends TestCase
{
    private const FISCALE = 'RSSMRA70A01H501S';

    /** @var array{0: string, 1: mixed} */
    private array $ca;

    private User $dirigente;

    protected function setUp(): void
    {
        parent::setUp();
        ModuliRegistro::imposta('firma', true); // Il modulo parte spento.
        Storage::fake();
        Http::fake();
        $this->travelBack(); // I certificati di prova valgono dal momento vero in cui nascono.
        $this->ca = CertificatiDiProva::autorita();
        Storage::put('firma-tessera/certificatori.json', json_encode(['letto' => now()->timestamp, 'scade' => now()->addMonth()->timestamp, 'certificati' => [$this->ca[0]]]));
        $this->dirigente = User::where('ruolo', 'dirigente')->firstOrFail();
        $this->dirigente->forceFill(['codice_fiscale' => self::FISCALE])->save();
        $this->assertSame(self::FISCALE, $this->dirigente->fresh()->fiscale());
    }

    private function persona(string $fiscale = self::FISCALE, string $uso = 'firma', ?array $ca = null): array
    {
        return CertificatiDiProva::persona($ca ?? $this->ca, 'Mario', 'Rossi', $fiscale, $uso);
    }

    private function cms(string $dati, array $chi, int $opzioni = OPENSSL_CMS_DETACHED): string
    {
        [$a, $b] = [tempnam(sys_get_temp_dir(), 'f'), tempnam(sys_get_temp_dir(), 'f')];
        file_put_contents($a, $dati);
        $this->assertTrue(openssl_cms_sign($a, $b, $chi[0], $chi[1], [], OPENSSL_CMS_BINARY | $opzioni, OPENSSL_ENCODING_DER));
        $r = file_get_contents($b);
        unlink($a);
        unlink($b);

        return $r;
    }

    private function registra(string $mime = 'application/pdf'): Registrazione
    {
        $contenuto = $mime === 'application/pdf' ? Pdf::loadHTML('<h1>Decreto</h1><p>Prova</p>')->output() : 'Testo semplice';

        return app(Protocollo::class)->registra('uscita', 'Decreto di prova', [['nome' => $mime === 'application/pdf' ? 'decreto.pdf' : 'decreto.txt', 'mime' => $mime, 'contenuto' => $contenuto]], ['corrispondenti' => [['nome' => 'Comune']]]);
    }

    private function chiedi(Registrazione $r): Firma
    {
        app(FirmeProtocollo::class)->chiedi($r->documenti()->first(), [$this->dirigente->id]);

        return Firma::latest('id')->firstOrFail();
    }

    private function firmaPdf(string $file, array $chi): string
    {
        $pronto = PdfFirma::prepara($file, 'Mario Rossi', 'Prova', now()->timestamp, config('firma-tessera.scritta.testo'));

        return PdfFirma::inserisci($pronto, $this->cms(PdfFirma::ultima($pronto)['contenuto'], $chi));
    }

    private function carica(Firma $f, string $file, string $nome = 'firmato.pdf')
    {
        return $this->from('/firme')->post("/firme/{$f->id}/file", ['file' => UploadedFile::fake()->createWithContent($nome, $file)]);
    }

    public function test_timbro_poi_firma_e_scaricamento_della_copia_firmata(): void
    {
        $this->come('dirigente');
        $r = $this->registra();
        $f = $this->chiedi($r);
        $d = $r->documenti()->first();
        $base = $this->get("/firme/{$f->id}/file")->assertOk()->getContent();
        $this->assertNotSame($d->contenuto(), $base, 'Il timbro va messo prima della firma');
        $this->get('/firme')->assertOk()->assertSee('Decreto di prova');
        $firmato = $this->firmaPdf($base, $this->persona());
        $this->carica($f, $firmato)->assertSessionHasNoErrors();
        $f->refresh();
        $this->assertSame(['firmata', 'pades', 'file', 'ignoto'], [$f->stato, $f->formato, $f->modo, $f->certificato['revoca']]);
        $this->assertSame($firmato, app(Segnatura::class)->timbra($d->fresh()));
        $this->assertSame($firmato, $this->get("/protocollo/documenti/{$d->id}/timbrato")->getContent() ?: $firmato);
        $this->get("/protocollo/{$r->id}")->assertOk()->assertSee('Certificatore di prova')->assertSee('Revoca non controllata');
        $this->get('/firme')->assertOk()->assertSee('Firmati');
    }

    public function test_circolare_pubblica_solo_dopo_la_firma(): void
    {
        $this->come('segreteria');
        $this->get('/impostazioni/circolari')->assertForbidden();
        $this->come('dirigente');
        $this->get('/impostazioni/circolari')->assertOk();
        $this->put('/impostazioni/circolari', ['circolari_firma' => 1])->assertSessionHasNoErrors();
        $dati = ['tipo' => 'circolare', 'titolo' => 'Da firmare', 'testo' => '<p>Testo</p>', 'destinatari' => ['docenti'], 'azione' => 'pubblica'];
        $docente = User::where('username', 'docente.italiano')->firstOrFail();

        // La scrive la segreteria: prende numero e protocollo, ma i destinatari non la vedono.
        $this->come('segreteria');
        $this->post('/circolari', $dati)->assertSessionHasNoErrors();
        $c = Circolare::latest('id')->first();
        $this->assertTrue($c->inFirma());
        $this->assertNotNull($c->numero);
        $this->assertSame(0, $c->destinatari()->count());
        $this->post("/circolari/{$c->id}/pubblica")->assertStatus(422);
        $this->put("/circolari/{$c->id}", $dati)->assertStatus(422);
        $this->delete("/circolari/{$c->id}")->assertStatus(422);
        $this->get("/circolari/{$c->id}")->assertOk()->assertSee('In coda per la firma del dirigente')->assertDontSee('Vai a firmare');
        $this->get('/circolari?vista=gestite')->assertOk()->assertSee('In coda per la firma');
        $this->actingAs($docente)->get("/circolari/{$c->id}")->assertForbidden();
        $this->get("/circolari/{$c->id}/pdf")->assertForbidden();

        // Rifiutata: torna bozza con il motivo, protocollo annullato e numero libero.
        $this->come('dirigente');
        $f = Firma::latest('id')->first();
        $this->post("/firme/{$f->id}/rifiuta", ['motivo' => 'Manca la data'])->assertSessionHasNoErrors();
        $prima = $f->documento->modello->registrazione->fresh();
        $this->assertNotNull($prima->annullata_il);
        $c->refresh();
        $this->assertSame([null, false], [$c->numero, $c->inFirma()]);
        $this->get("/circolari/{$c->id}")->assertOk()->assertSee('Manca la data');

        // Rimandata senza cambiare il testo e poi ritirata: ogni volta un protocollo nuovo.
        $this->come('segreteria');
        $this->post("/circolari/{$c->id}/pubblica")->assertSessionHasNoErrors();
        $this->assertTrue($c->refresh()->inFirma());
        $this->post("/circolari/{$c->id}/ritira")->assertSessionHasNoErrors();
        $this->assertFalse($c->refresh()->inFirma());
        $this->assertSame(0, Firma::where('stato', 'da_firmare')->count());
        $this->post("/circolari/{$c->id}/pubblica")->assertSessionHasNoErrors();

        // Firmata: si pubblica da sola e tutti scaricano la copia firmata.
        $this->come('dirigente');
        $f = Firma::where('stato', 'da_firmare')->sole();
        $this->assertNotSame($prima->id, $f->documento->modello->registrazione->id);
        $firmato = $this->firmaPdf($f->documento->originale(), $this->persona());
        $this->carica($f, $firmato)->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertNotNull($c->pubblicata_il);
        $this->assertGreaterThan(0, $c->destinatari()->count());
        $this->actingAs($docente)->get("/circolari/{$c->id}")->assertOk();
        $this->assertSame($firmato, $this->get("/circolari/{$c->id}/pdf")->assertOk()->getContent());

        // Le comunicazioni restano immediate; senza opzione anche le circolari.
        $this->come('segreteria');
        $this->post('/circolari', ['tipo' => 'comunicazione'] + $dati)->assertSessionHasNoErrors();
        $this->assertNotNull(Circolare::latest('id')->first()->pubblicata_il);
        $this->come('dirigente');
        $this->put('/impostazioni/circolari', [])->assertSessionHasNoErrors();
        $this->post('/circolari', $dati)->assertSessionHasNoErrors();
        $this->assertNotNull(Circolare::latest('id')->first()->pubblicata_il);
    }

    public function test_firme_non_accettate(): void
    {
        $this->come('dirigente');
        $f = $this->chiedi($this->registra());
        $base = $f->documento->originale();
        $altraCa = CertificatiDiProva::autorita('Falso');
        $buono = $this->firmaPdf($base, $this->persona());
        foreach ([
            'altra persona' => $this->firmaPdf($base, $this->persona('VRDLGU80A01H501Q')),
            'certificatore falso' => $this->firmaPdf($base, $this->persona(ca: $altraCa)),
            'certificato di accesso' => $this->firmaPdf($base, $this->persona(uso: 'accesso')),
            'senza firma' => $base,
            'altro documento' => $this->firmaPdf(Pdf::loadHTML('Altro')->output(), $this->persona()),
            'aggiunta dopo la firma' => $buono."\n% aggiunta",
            'cambiato dentro' => substr_replace($buono, 'X', strlen($base) + 12, 1),
            'p7m di altro' => $this->cms('Altro testo', $this->persona(), 0),
        ] as $caso => $file) {
            $this->carica($f, $file)->assertSessionHasErrors();
            $this->assertSame('da_firmare', $f->fresh()->stato, $caso);
        }
        $this->come('segreteria');
        $this->carica($f, $buono)->assertNotFound();
    }

    public function test_seconda_firma_conserva_la_prima(): void
    {
        $this->come('dirigente');
        $r = $this->registra();
        $f = $this->chiedi($r);
        $this->carica($f, $primo = $this->firmaPdf($f->documento->originale(), $this->persona()))->assertSessionHasNoErrors();
        $vice = User::where('ruolo', 'vicedirigente')->firstOrFail();
        $vice->forceFill(['codice_fiscale' => 'VRDLGU80A01H501Q'])->save();
        app(FirmeProtocollo::class)->chiedi($r->documenti()->first(), [$vice->id, $this->dirigente->id]);
        $this->assertSame(2, Firma::count());
        $g = Firma::latest('id')->first();
        $this->actingAs($vice);
        $this->carica($g, $this->firmaPdf($primo, $this->persona('VRDLGU80A01H501Q')))->assertSessionHasNoErrors();
        $this->assertStringStartsWith($primo, $g->fresh()->contenuto());
        $this->assertSame(2, substr_count($g->fresh()->contenuto(), '/ByteRange'));
        $this->assertSame(2, substr_count($g->fresh()->contenuto(), '(Documento informatico firmato digitalmente da MARIO ROSSI ai sensi del D.Lgs 82/2005 s.m.i. e norme collegate)'));
    }

    public function test_programma_sul_computer_firma_pdf_e_altri_file(): void
    {
        $this->come('dirigente');
        $pdf = $this->chiedi($this->registra());
        $testo = $this->chiedi($this->registra('text/plain'));
        $pagina = $this->post('/firme/computer', ['firme' => [$pdf->id, $testo->id]])->assertOk()->getContent();
        preg_match('/firma-tessera:\?([^"]+)/', $pagina, $m);
        parse_str(html_entity_decode($m[1]), $q);
        $this->app['auth']->forgetGuards();
        $h = ['Authorization' => 'Bearer '.$q['c']];
        $this->getJson('/firme/programma')->assertUnauthorized();
        $this->getJson('/firme/programma', $h)->assertStatus(426);
        $h['X-Firma-Protocollo'] = '1';
        $this->getJson('/firme/programma', $h)->assertOk()->assertJsonPath('fiscale', self::FISCALE)->assertJsonCount(2, 'documenti');
        $chi = $this->persona();
        $avvisi = fn () => Avviso::where('user_id', $this->dirigente->id)->where('url', '/firme')->whereNull('letto_il')->count();
        Avviso::where('url', '/firme')->update(['letto_il' => null]);
        $this->assertSame(2, $avvisi());
        foreach ([[$pdf, 'pades'], [$testo, 'cades']] as [$f, $formato]) {
            $this->assertSame(2, $avvisi(), 'Finché resta un documento da firmare gli avvisi restano');
            $prima = $this->get("/firme/programma/{$f->id}", $h)->assertOk()->getContent();
            $file = $this->call('POST', "/firme/programma/{$f->id}/prepara", server: $this->transformHeadersToServerVars($h), content: Der::daPem($chi[0]))->assertOk()->assertHeader('X-Formato', $formato)->getContent();
            $this->assertStringStartsWith($prima, $file);
            $dati = $formato === 'pades' ? PdfFirma::ultima($file)['contenuto'] : $file;
            $this->call('POST', "/firme/programma/{$f->id}", server: $this->transformHeadersToServerVars($h), content: $this->cms($dati, $chi))->assertOk();
            $this->assertSame(['firmata', $formato, 'tessera'], array_values($f->fresh()->only(['stato', 'formato', 'modo'])));
        }
        $this->assertSame(0, $avvisi(), 'Firmato tutto dal programma, gli avvisi si spengono');
        $this->assertSame('Testo semplice', app(VerificaFirma::class)->p7m($testo->fresh()->contenuto())['contenuto']);
        // Sul documento c'è il nome del certificato, non quello dell'account.
        $this->assertNotSame('Mario Rossi', trim("{$this->dirigente->nome} {$this->dirigente->cognome}"));
        $this->assertStringContainsString('digitalmente da MARIO ROSSI ai sensi', $pdf->fresh()->contenuto());
        $altra = $this->chiedi($this->registra());
        $this->get("/firme/programma/{$altra->id}", $h)->assertNotFound();
    }

    public function test_regola_e_rifiuto(): void
    {
        $this->come('dirigente');
        $this->put('/protocollo/impostazioni/documenti/circolare', ['modo' => 'automatico', 'firma' => 'dirigente'])->assertSessionHasNoErrors();
        $this->assertSame('dirigente', Regola::per('circolare')->firma);
        $this->get('/protocollo/impostazioni/documenti')->assertOk()->assertSee('Firma digitale: dirigente scolastico');
        $d = $this->registra()->documenti()->first();
        $this->come('segreteria');
        $this->post("/firme/documenti/{$d->id}", ['persone' => [$this->dirigente->id]])->assertSessionHasNoErrors();
        $f = Firma::firstOrFail();
        $this->actingAs($this->dirigente)->post("/firme/{$f->id}/rifiuta", ['motivo' => 'Data sbagliata'])->assertSessionHasNoErrors();
        $this->assertSame('rifiutata', $f->fresh()->stato);
        $this->come('docente.italiano');
        $this->post("/firme/documenti/{$d->id}", ['persone' => [$this->dirigente->id]])->assertForbidden();
    }

    public function test_codice_fiscale_della_dirigenza(): void
    {
        $this->come('dirigente');
        $dati = ['cognome' => $this->dirigente->cognome, 'nome' => $this->dirigente->nome];
        $url = "/anagrafica/personale/{$this->dirigente->id}";
        $this->put($url, $dati + ['codice_fiscale' => 'SBAGLIATO'])->assertSessionHasErrors('codice_fiscale');
        $this->put($url, $dati + ['codice_fiscale' => 'rssmra85t10a562s'])->assertSessionHasNoErrors();
        $this->assertSame('RSSMRA85T10A562S', $this->dirigente->fresh()->fiscale());
        $this->come('segreteria');
        $this->put($url, $dati + ['codice_fiscale' => 'RSSMRA80A01H501U'])->assertForbidden();
    }

    public function test_certificato_revocato(): void
    {
        $this->come('dirigente');
        $f = $this->chiedi($this->registra());
        $this->mock(Revoca::class)->shouldReceive('stato')->andReturn('revocato');
        $this->carica($f, $this->firmaPdf($f->documento->originale(), $this->persona()))->assertSessionHasErrors();
        $this->assertSame('da_firmare', $f->fresh()->stato);
    }

    public function test_modulo_disattivo(): void
    {
        $this->come('dirigente');
        $this->put('/impostazioni/circolari', ['circolari_firma' => 1])->assertSessionHasNoErrors();
        $this->put('/protocollo/impostazioni/documenti/circolare', ['modo' => 'automatico', 'firma' => 'dirigente'])->assertSessionHasNoErrors();
        $firmato = $this->chiedi($r = $this->registra());
        $this->carica($firmato, $file = $this->firmaPdf($firmato->documento->originale(), $this->persona()))->assertSessionHasNoErrors();
        $this->chiedi($this->registra());
        $this->get('/impostazioni/moduli')->assertOk()->assertSee('Firma digitale')->assertSee('1 documento aspetta ancora la firma');

        ModuliRegistro::imposta('firma', false);
        $this->assertFalse(modulo('firma'));
        $this->get('/firme')->assertNotFound();
        $this->getJson('/firme/programma')->assertNotFound();
        $this->get('/impostazioni/circolari')->assertOk()->assertSee('la firma è disattiva');
        $this->put('/impostazioni/circolari', ['circolari_firma' => 1])->assertSessionHasErrors();
        // La copia firmata resta quella che si scarica dal protocollo.
        $this->get("/protocollo/{$r->id}")->assertOk()->assertSee('Certificatore di prova')->assertDontSee('Chiedi la firma digitale');
        $this->assertSame($file, app(Segnatura::class)->timbra($r->documenti()->first()));
        // Le circolari si pubblicano subito e la regola nascosta non si perde.
        $this->post('/circolari', ['tipo' => 'circolare', 'titolo' => 'Subito', 'testo' => '<p>Testo</p>', 'destinatari' => ['docenti'], 'azione' => 'pubblica'])->assertSessionHasNoErrors();
        $this->assertNotNull(Circolare::latest('id')->first()->pubblicata_il);
        $this->assertSame(2, Firma::count());
        $this->put('/protocollo/impostazioni/documenti/circolare', ['modo' => 'automatico'])->assertSessionHasNoErrors();
        $this->assertSame('dirigente', Regola::per('circolare')->firma);

    }

    /** Senza protocollo il modulo resta acceso: si chiudono le firme già chieste, ma circolari e documenti nuovi non ci passano. */
    public function test_protocollo_disattivo(): void
    {
        $this->come('dirigente');
        $this->put('/impostazioni/circolari', ['circolari_firma' => 1])->assertSessionHasNoErrors();
        $f = $this->chiedi($r = $this->registra());
        $this->get('/impostazioni/moduli')->assertOk()->assertSee('Le circolari nuove si pubblicano subito');
        ModuliRegistro::imposta('protocollo', false);
        $this->assertTrue(modulo('firma'));
        $this->get('/firme')->assertOk()->assertSee($r->numero_completo);
        $this->post("/firme/documenti/{$r->documenti()->first()->id}", ['persone' => [auth()->id()]])->assertNotFound();
        $this->get('/impostazioni/circolari')->assertOk()->assertSee('il protocollo è disattivo');
        $this->put('/impostazioni/circolari', ['circolari_firma' => 1])->assertSessionHasErrors();
        $this->post('/circolari', ['tipo' => 'circolare', 'titolo' => 'Subito', 'testo' => '<p>Testo</p>', 'destinatari' => ['docenti'], 'azione' => 'pubblica'])->assertSessionHasNoErrors();
        $this->assertNotNull(Circolare::latest('id')->first()->pubblicata_il);
        $this->carica($f, $this->firmaPdf($f->documento->originale(), $this->persona()))->assertSessionHasNoErrors();
        $this->assertSame('firmata', $f->fresh()->stato);
    }
}
