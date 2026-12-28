<?php

namespace FirmaTessera\Tests;

use FirmaTessera\Servizi\Certificatori;
use FirmaTessera\Servizi\Revoca;
use FirmaTessera\Supporto\Der;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Elenco di fiducia, autorità di prova e risposte sulla revoca. */
class CertificatoriTest extends TestCase
{
    private static function servizio(string $pem, string $tipo = 'CA/QC', string $stato = 'granted', string $uso = 'ForeSignatures'): string
    {
        return "<TSPService><X>http://uri.etsi.org/TrstSvc/Svctype/$tipo</X><X>http://uri.etsi.org/TrstSvc/TrustedList/Svcstatus/$stato</X><X509Certificate>".base64_encode(Der::daPem($pem))."</X509Certificate><X>http://uri.etsi.org/$uso</X><ServiceHistory><X>/Svcstatus/granted</X></ServiceHistory></TSPService>";
    }

    public function test_dall_elenco_si_prendono_solo_i_servizi_di_firma_attivi(): void
    {
        $ca = self::ca()[0];
        Http::fake(['eidas.agid.gov.it/*' => Http::response('<L><NextUpdate><dateTime>'.now()->addMonth()->toIso8601String().'</dateTime></NextUpdate>'.self::servizio($ca).self::servizio(self::persona()[0], stato: 'withdrawn').self::servizio(self::persona()[0], tipo: 'TSA/QTST').self::servizio(self::persona()[0], uso: 'ForeSeals').'</L>')]);
        $this->artisan('firma-tessera:certificatori')->assertSuccessful();
        $this->assertSame([Der::daPem($ca)], array_map(Der::daPem(...), app(Certificatori::class)->elenco()));
        $this->assertNotNull(app(Certificatori::class)->emittente(self::persona()[0]));
    }

    public function test_senza_rete_vale_la_copia_finche_non_scade(): void
    {
        Http::fake(['*' => Http::response('', 500)]);
        $copia = fn (int $scade) => Storage::disk('local')->put('firma-tessera/certificatori.json', json_encode(['letto' => time() - 864000, 'scade' => $scade, 'certificati' => ['uno']]));
        $copia(time() + 1000);
        $this->assertSame(['uno'], app(Certificatori::class)->elenco());
        $copia(time() - 1000);
        $this->expectException(RuntimeException::class);
        app(Certificatori::class)->elenco();
    }

    public function test_l_autorita_di_prova_non_vale_in_produzione(): void
    {
        $this->fiducia([]);
        $this->artisan('firma-tessera:certificato-di-prova', ['fiscale' => self::FISCALE, 'nome' => 'Mario', 'cognome' => 'Rossi'])->assertSuccessful();
        config(['firma-tessera.certificatori.prova' => storage_path('app/firma-tessera-prova/ca.pem')]);
        $this->assertCount(1, app(Certificatori::class)->elenco());
        $this->app['env'] = 'production';
        $this->assertCount(0, app(Certificatori::class)->elenco());
        $this->artisan('firma-tessera:certificato-di-prova', ['fiscale' => self::FISCALE, 'nome' => 'Mario', 'cognome' => 'Rossi'])->assertFailed();
    }

    public function test_risposte_sulla_revoca(): void
    {
        // Certificato con l'indirizzo del servizio di revoca, rilasciato dall'autorità di prova.
        $ca = self::ca();
        $conf = tempnam(sys_get_temp_dir(), 'cnf');
        file_put_contents($conf, "[req]\ndistinguished_name=dn\n[dn]\n[x]\nauthorityInfoAccess=OCSP;URI:http://ocsp.example.test/\n");
        $o = ['config' => $conf, 'private_key_bits' => 2048, 'digest_alg' => 'sha256'];
        $k = openssl_pkey_new($o);
        openssl_x509_export(openssl_csr_sign(openssl_csr_new(['CN' => 'Prova'], $k, $o), $ca[0], $ca[1], 10, $o + ['x509_extensions' => 'x'], 4321), $pem);
        unlink($conf);

        $scade = gmdate('YmdHis', time() + 600).'Z';
        $casi = [
            'valido' => $this->risposta($pem, "\x80\x00", $scade, $ca[1]),
            'revocato' => $this->risposta($pem, Der::crea(0xA1, Der::crea(0x18, '20260101000000Z')), $scade, $ca[1]),
            'vecchia' => $this->risposta($pem, "\x80\x00", '20200101000000Z', $ca[1]),
            'firmata da altri' => $this->risposta($pem, "\x80\x00", $scade, $k),
            'illeggibile' => 'x',
        ];
        Http::fakeSequence()->push($casi['valido'])->push($casi['revocato'])->push($casi['vecchia'])->push($casi['firmata da altri'])->push($casi['illeggibile'])->push('', 500);
        $stati = array_map(fn () => app(Revoca::class)->stato($pem, $ca[0]), range(1, 6));
        $this->assertSame(['valido', 'revocato', 'ignoto', 'ignoto', 'ignoto', 'ignoto'], $stati);
        $this->assertSame('ignoto', app(Revoca::class)->stato(self::persona()[0], $ca[0]));
    }

    private function risposta(string $pem, string $stato, string $scade, mixed $chiave): string
    {
        $c = Der::certificato(Der::daPem($pem));
        $e = Der::certificato(Der::daPem(self::ca()[0]));
        $ora = Der::crea(0x18, gmdate('YmdHis').'Z');
        $id = Der::crea(0x30, Der::crea(0x30, "\x06\x05\x2b\x0e\x03\x02\x1a", "\x05\x00"), Der::crea(4, sha1($e['nome'], true)), Der::crea(4, sha1($e['chiave'], true)), $c['seriale']);
        $dati = Der::crea(0x30, Der::crea(0xA2, Der::crea(4, sha1($e['chiave'], true))), $ora, Der::crea(0x30, Der::crea(0x30, $id, $stato, $ora, Der::crea(0xA0, Der::crea(0x18, $scade)))));
        openssl_sign($dati, $firma, $chiave, 'sha256');
        $base = Der::crea(0x30, $dati, Der::crea(0x30, "\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x0b", "\x05\x00"), Der::crea(3, "\0", $firma));

        return Der::crea(0x30, "\x0a\x01\x00", Der::crea(0xA0, Der::crea(0x30, "\x06\x09\x2b\x06\x01\x05\x05\x07\x30\x01\x01", Der::crea(4, $base))));
    }
}
