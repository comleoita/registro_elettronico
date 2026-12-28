<?php

namespace FirmaTessera\Servizi;

use FirmaTessera\Supporto\CertificatiDiProva;
use FirmaTessera\Supporto\PdfFirma;
use Illuminate\Support\Facades\File;
use RuntimeException;

/** Controlla una firma: integrità, certificato qualificato, certificatore riconosciuto e revoca. */
class VerificaFirma
{
    private const SHA2 = "\x60\x86\x48\x01\x65\x03\x04\x02";

    public function __construct(private Certificatori $certificatori, private Revoca $revoca) {}

    /** @return list<array> firme dell'ultima versione di un PDF */
    public function pdf(string $pdf): array
    {
        $f = PdfFirma::ultima($pdf) ?? throw new RuntimeException('Nel PDF non c\'è una firma che copra tutto il documento.');

        return $this->cms($f['cms'], $f['contenuto'])['firme'];
    }

    /** @return array{contenuto: string, firme: list<array>} un file .p7m e ciò che contiene */
    public function p7m(string $file): array
    {
        if (($file[0] ?? '') !== "\x30") {
            $file = (string) base64_decode(preg_replace('/-----[^-]+-----|\s+/', '', $file), true);
        }

        return $this->cms($file);
    }

    private function cms(string $cms, ?string $contenuto = null): array
    {
        $dir = storage_path('framework/cache/firma-tessera-'.bin2hex(random_bytes(8)));
        mkdir($dir, 0700, true);
        try {
            file_put_contents("$dir/cms", $cms);
            $contenuto !== null && file_put_contents("$dir/dati", $contenuto);
            while (openssl_error_string());
            $ok = $contenuto !== null
                ? openssl_cms_verify("$dir/dati", OPENSSL_CMS_NOVERIFY | OPENSSL_CMS_BINARY | OPENSSL_CMS_DETACHED, "$dir/chi", [], null, null, null, "$dir/cms", OPENSSL_ENCODING_DER)
                : openssl_cms_verify("$dir/cms", OPENSSL_CMS_NOVERIFY | OPENSSL_CMS_BINARY, "$dir/chi", [], null, "$dir/fuori", null, null, OPENSSL_ENCODING_DER);
            if ($ok !== true || ! str_contains(substr($cms, 0, 90), self::SHA2)) {
                throw new RuntimeException('La firma non è valida: il file non è firmato, oppure è stato cambiato dopo la firma.');
            }
            preg_match_all('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', (string) @file_get_contents("$dir/chi"), $m);

            return ['contenuto' => $contenuto ?? (string) file_get_contents("$dir/fuori"), 'firme' => array_map($this->certificato(...), $m[0])];
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /** Nome e cognome scritti nel certificato di firma. */
    public static function nome(string $pem): string
    {
        $s = array_map(fn ($v) => is_array($v) ? end($v) : $v, openssl_x509_parse($pem)['subject'] ?? throw new RuntimeException('Il certificato della tessera non si legge.'));

        return trim(($s['GN'] ?? '').' '.($s['SN'] ?? '')) ?: ($s['CN'] ?? '');
    }

    private function certificato(string $pem): array
    {
        $c = openssl_x509_parse($pem);
        $s = array_map(fn ($v) => is_array($v) ? end($v) : $v, $c['subject']);
        $der = base64_decode(preg_replace('/-----[^-]+-----|\s+/', '', $pem));
        $ca = $this->certificatori->emittente($pem);
        // Dichiarazioni del certificatore: certificato qualificato e chiave dentro un dispositivo sicuro.
        $qualificato = str_contains($der, "\x04\x00\x8e\x46\x01\x01") && str_contains($der, "\x04\x00\x8e\x46\x01\x04");

        return [
            'nome' => self::nome($pem),
            'fiscale' => preg_match('/'.CertificatiDiProva::FISCALE.'/', strtoupper(($s['serialNumber'] ?? '').' '.($s['dnQualifier'] ?? '')), $m) ? $m[0] : null,
            'certificatore' => is_array($n = $c['issuer']['O'] ?? $c['issuer']['CN'] ?? '') ? end($n) : $n,
            'seriale' => $c['serialNumberHex'],
            'dal' => $c['validFrom_time_t'], 'al' => $c['validTo_time_t'],
            'firma' => str_contains($c['extensions']['keyUsage'] ?? '', 'Non Repudiation'),
            'qualificata' => $ca !== null && $qualificato,
            'revoca' => $ca ? $this->revoca->stato($pem, $ca) : 'ignoto',
        ];
    }
}
