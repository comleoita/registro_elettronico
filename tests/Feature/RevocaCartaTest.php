<?php

namespace Tests\Feature;

use App\Services\Cns;
use App\Services\RevocaCarta;
use FirmaTessera\Supporto\CertificatiDiProva;
use FirmaTessera\Supporto\Der;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Elenco dei revocati con un ente di prova. Il servizio OCSP è provato nel pacchetto della firma. */
class RevocaCartaTest extends TestCase
{
    private const URL = 'http://crl.example.test/CRL04.crl';

    private function carta(array $ca, int $seriale): string
    {
        $conf = tempnam(sys_get_temp_dir(), 'cnf');
        file_put_contents($conf, "[req]\ndistinguished_name=dn\n[dn]\n[x]\ncrlDistributionPoints=URI:".self::URL."\n");
        $o = ['config' => $conf, 'private_key_bits' => 2048, 'digest_alg' => 'sha256'];
        $k = openssl_pkey_new($o);
        openssl_x509_export(openssl_csr_sign(openssl_csr_new(['CN' => 'Prova'], $k, $o), $ca[0], $ca[1], 10, $o + ['x509_extensions' => 'x'], $seriale), $pem);
        unlink($conf);

        return $pem;
    }

    /** @param list<string> $revocate certificati in PEM */
    private function crl(array $ca, mixed $chiave, array $revocate, string $scade = '+1 day', ?string $parziale = null): string
    {
        $alg = Der::crea(0x30, "\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x0b", "\x05\x00");
        $data = fn (string $q) => Der::crea(0x17, gmdate('ymdHis', strtotime($q)).'Z');
        $voci = array_map(fn ($p) => Der::crea(0x30, Der::certificato(Der::daPem($p))['seriale'], $data('-1 day')), $revocate);
        $est = $parziale ? Der::crea(0xA0, Der::crea(0x30, Der::crea(0x30, "\x06\x03\x55\x1d\x1c", Der::crea(4, Der::crea(0x30, Der::crea(0xA0, Der::crea(0xA0, Der::crea(0x86, $parziale)))))))) : '';
        $dati = Der::crea(0x30, "\x02\x01\x01", $alg, Der::certificato(Der::daPem($ca[0]))['nome'], $data('-1 hour'), $data($scade), $voci ? Der::crea(0x30, ...$voci) : '', $est);
        openssl_sign($dati, $firma, $chiave, 'sha256');

        return Der::crea(0x30, $dati, $alg, Der::crea(3, "\0", $firma));
    }

    public function test_elenco_dei_revocati(): void
    {
        $this->travelBack(); // I certificati di prova valgono da adesso.
        Storage::fake();
        $ca = CertificatiDiProva::autorita();
        $altra = CertificatiDiProva::autorita('Altro ente');
        Storage::put(Cns::AUTORITA, $altra[0]."\n".$ca[0]);
        [$buona, $rubata] = [$this->carta($ca, 70001), $this->carta($ca, 70002)];
        $casi = [
            [$buona, $this->crl($ca, $ca[1], [$rubata]), 'valido'],
            [$rubata, $this->crl($ca, $ca[1], [$rubata]), 'revocato'],
            [$rubata, $this->crl($ca, $ca[1], [$rubata], parziale: self::URL), 'revocato'],
            [$buona, $this->crl($ca, $ca[1], []), 'valido'],
            [$rubata, $this->crl($ca, $altra[1], []), 'ignoto'],                                             // firmato da altri
            [$rubata, $this->crl($ca, $ca[1], [], '-1 day'), 'ignoto'],                                      // vecchio
            [$rubata, $this->crl($ca, $ca[1], [], parziale: 'http://crl.example.test/CRL01.crl'), 'ignoto'], // parte sbagliata
            [$rubata, $this->crl($altra, $altra[1], []), 'ignoto'],                                          // di un altro ente
            [$rubata, 'illeggibile', 'ignoto'],
        ];
        $risposte = Http::fakeSequence();
        foreach ($casi as [, $crl]) {
            $risposte->push($crl);
        }
        $risposte->push('', 500);
        foreach ($casi as $n => [$carta, , $atteso]) {
            Cache::flush();
            $this->assertSame($atteso, app(RevocaCarta::class)->stato($carta), "caso $n");
        }
        Cache::flush();
        $this->assertSame('ignoto', app(RevocaCarta::class)->stato($buona));
        // Un certificato di un ente non riconosciuto non si controlla nemmeno.
        $this->assertSame('ignoto', app(RevocaCarta::class)->stato($this->carta(CertificatiDiProva::autorita('Finto'), 5)));
    }
}
