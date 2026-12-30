<?php

namespace App\Services;

use App\Support\Segreti;
use FirmaTessera\Servizi\VerificaFirma;
use FirmaTessera\Supporto\Der;
use FirmaTessera\Supporto\PdfFirma;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Sigillo elettronico della scuola sui PDF, con un servizio a distanza che segue le API della Cloud Signature Consortium (CSC, versione 1).
 * La chiave resta dal fornitore: a lui arriva solo l'impronta da firmare.
 */
class SigilloElettronico
{
    public const ACCESSI = ['oauth2' => 'Identificativo e segreto dell\'applicazione (OAuth 2.0)', 'basic' => 'Utente e password'];

    private const DATI = "\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x07\x01";

    private const SHA256 = "\x06\x09\x60\x86\x48\x01\x65\x03\x04\x02\x01";

    private const RSA = ['1.2.840.113549.1.1.11', "\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x0b"];

    private const EC = ['1.2.840.10045.4.3.2', "\x06\x08\x2a\x86\x48\xce\x3d\x04\x03\x02"];

    public function __construct(private VerificaFirma $verifica) {}

    public static function attivo(): bool
    {
        return impostazione('sigillo_url') && impostazione('sigillo_credenziale') && Segreti::leggi('sigillo_segreto');
    }

    /** Copia del PDF con il sigillo; il file di partenza non cambia. */
    public function sigilla(string $pdf): string
    {
        $h = $this->accedi();
        $id = (string) impostazione('sigillo_credenziale');
        $info = $this->chiama($h, 'credentials/info', ['credentialID' => $id, 'certificates' => 'chain', 'certInfo' => false]);
        $certificati = array_map(fn ($c) => (string) base64_decode((string) $c, true), array_values((array) ($info['cert']['certificates'] ?? [])));
        if (! $certificati || ! ($c = openssl_x509_parse(Der::pem($certificati[0])))) {
            throw new RuntimeException('Il servizio di sigillo non ha dato un certificato valido.');
        }
        if ($c['validTo_time_t'] < now()->timestamp) {
            throw new RuntimeException('Il certificato del sigillo è scaduto.');
        }
        $chiave = openssl_pkey_get_details(openssl_pkey_get_public(Der::pem($certificati[0])));
        $algoritmo = $chiave['type'] === OPENSSL_KEYTYPE_EC ? self::EC : self::RSA;
        $nome = VerificaFirma::nome(Der::pem($certificati[0]));
        $pronto = PdfFirma::prepara($pdf, $nome, 'Sigillo elettronico', now()->timestamp, 'Sigillo elettronico di :nome, '.now()->format('d/m/Y H:i'));

        $pezzi = Der::certificato($certificati[0]);
        $attributi = [
            Der::crea(0x30, "\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x09\x03", Der::crea(0x31, self::DATI)),
            Der::crea(0x30, "\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x09\x04", Der::crea(0x31, Der::crea(4, hash('sha256', PdfFirma::ultima($pronto)['contenuto'], true)))),
            // Lega la firma a questo certificato (signingCertificateV2).
            Der::crea(0x30, "\x06\x0b\x2a\x86\x48\x86\xf7\x0d\x01\x09\x10\x02\x2f", Der::crea(0x31, Der::crea(0x30, Der::crea(0x30, Der::crea(0x30, Der::crea(4, hash('sha256', $certificati[0], true))))))),
        ];
        sort($attributi, SORT_STRING);
        $impronta = base64_encode(hash('sha256', Der::crea(0x31, ...$attributi), true));

        $sad = $this->chiama($h, 'credentials/authorize', ['credentialID' => $id, 'numSignatures' => 1, 'hash' => [$impronta]] + array_filter(['PIN' => Segreti::leggi('sigillo_pin')]))['SAD'] ?? throw new RuntimeException('Il servizio di sigillo non ha autorizzato la firma.');
        $firma = base64_decode((string) ($this->chiama($h, 'signatures/signHash', ['credentialID' => $id, 'SAD' => $sad, 'hash' => [$impronta], 'hashAlgo' => '2.16.840.1.101.3.4.2.1', 'signAlgo' => $algoritmo[0]])['signatures'][0] ?? ''), true);
        if (! $firma) {
            throw new RuntimeException('Il servizio di sigillo non ha restituito la firma.');
        }
        $digest = Der::crea(0x30, self::SHA256);
        $chi = Der::crea(0x30, "\x02\x01\x01", Der::crea(0x30, $pezzi['emittente'], $pezzi['seriale']), $digest, Der::crea(0xA0, ...$attributi), Der::crea(0x30, $algoritmo[1], $algoritmo === self::RSA ? "\x05\x00" : ''), Der::crea(4, $firma));
        $cms = Der::crea(0x30, "\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x07\x02", Der::crea(0xA0, Der::crea(0x30, "\x02\x01\x01", Der::crea(0x31, $digest), Der::crea(0x30, self::DATI), Der::crea(0xA0, ...$certificati), Der::crea(0x31, $chi))));
        $file = PdfFirma::inserisci($pronto, $cms);
        // Si conserva solo un sigillo che regge al controllo.
        $this->verifica->pdf($file);

        return $file;
    }

    private function accedi(): PendingRequest
    {
        $utente = (string) impostazione('sigillo_utente');
        $segreto = (string) Segreti::leggi('sigillo_segreto');
        $h = Http::connectTimeout(5)->timeout(30)->withOptions(['allow_redirects' => false])->acceptJson();
        $r = impostazione('sigillo_accesso', 'oauth2') === 'basic'
            ? $this->chiama((clone $h)->withBasicAuth($utente, $segreto), 'auth/login', ['rememberMe' => false])
            : $this->chiama($h, 'oauth2/token', ['grant_type' => 'client_credentials', 'client_id' => $utente, 'client_secret' => $segreto]);

        return $h->withToken($r['access_token'] ?? throw new RuntimeException('Il servizio di sigillo non ha accettato le credenziali.'));
    }

    private function chiama(PendingRequest $h, string $cosa, array $dati): array
    {
        $base = rtrim((string) impostazione('sigillo_url'), '/');
        if (! str_starts_with($base, 'https://')) {
            throw new RuntimeException('Il servizio di sigillo non è configurato.');
        }
        try {
            $r = $h->post("$base/$cosa", $dati);
        } catch (Throwable) {
            throw new RuntimeException('Il servizio di sigillo non risponde.');
        }
        if (! $r->successful()) {
            throw new RuntimeException('Il servizio di sigillo ha risposto con un errore: '.mb_substr((string) ($r->json('error_description') ?? $r->json('error') ?? $r->status()), 0, 200));
        }

        return (array) $r->json();
    }
}
