<?php

namespace App\Services;

use App\Support\CodiceFiscale;
use App\Support\PdfAggiunte;
use FirmaTessera\Servizi\Certificatori;
use FirmaTessera\Servizi\Revoca;
use FirmaTessera\Servizi\VerificaFirma;
use FirmaTessera\Supporto\Der;
use FirmaTessera\Supporto\PdfFirma;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Controlla un file firmato da una persona senza account. Valgono la firma digitale (qualificata) e quelle avanzate fatte
 * con la carta d'identità elettronica (CIE Sign) o con la CNS, ammesse verso una pubblica amministrazione dal DPCM 22 febbraio 2013, art. 61.
 *
 * Il file non si apre mai per mostrarlo: conta solo se contiene, byte per byte, il documento consegnato e una firma valida.
 */
class FirmaEsterna
{
    public const MODI = ['qualificata' => 'Firma digitale', 'cie' => 'Firma con carta d\'identità elettronica', 'cns' => 'Firma con CNS'];

    private const SHA2 = "\x60\x86\x48\x01\x65\x03\x04\x02";

    private const ALTRO = 'Il file firmato contiene un documento diverso: scaricalo di nuovo da questa pagina e firma quello.';

    private const RISCRITTO = 'Il programma di firma ha modificato il PDF, quindi non si può confermare che sia lo stesso documento. Firmalo di nuovo scegliendo il formato .p7m (CAdES).';

    public function __construct(private Certificatori $certificatori, private Revoca $revoca, private RevocaCarta $revocaCarta) {}

    /**
     * @param  string  $atteso  il documento consegnato, che deve essere intatto
     * @param  non-empty-list<string>  $fiscali  codici fiscali fra cui deve esserci quello di chi ha firmato
     * @param  string  $altri  messaggio se ha firmato qualcun altro
     * @return array{formato: string, modo: string, nome: string, fiscale: ?string, certificatore: string, scade: int}
     */
    public function controlla(string $file, string $atteso, array $fiscali, string $altri = 'La firma è di un\'altra persona: il codice fiscale del certificato non è quello indicato.'): array
    {
        if ($file === '' || strlen($file) > config('firma_esterna.massimo')) {
            throw new RuntimeException('Il file è vuoto oppure supera 10 MB.');
        }
        if ($file === $atteso) {
            throw new RuntimeException('Questo è il documento senza firma: firmalo e carica il file firmato.');
        }
        [$formato, $firmatari] = str_starts_with($file, '%PDF') ? ['pades', $this->pdf($file, $atteso)] : ['cades', $this->p7m($file, $atteso)];
        $ammessi = array_filter(array_map(CodiceFiscale::pulito(...), $fiscali));
        $errore = null;
        foreach ($firmatari as $pem) {
            if (! array_intersect($ammessi, self::fiscali($pem))) {
                continue;
            }
            try {
                return ['formato' => $formato] + $this->certificato($pem);
            } catch (RuntimeException $e) {
                $errore = $e;
            }
        }
        throw $errore ?? new RuntimeException($altri);
    }

    /** @return list<string> certificati di chi ha firmato */
    private function pdf(string $file, string $atteso): array
    {
        if (! str_starts_with($atteso, '%PDF')) {
            throw new RuntimeException(self::ALTRO);
        }
        try {
            PdfAggiunte::controlla($atteso, $file);
        } catch (Throwable) {
            throw new RuntimeException(self::RISCRITTO);
        }
        $f = PdfFirma::ultima($file) ?? throw new RuntimeException('Nel PDF non c\'è una firma digitale che copra tutto il documento.');

        return $this->cms($f['cms'], $f['contenuto'])[1];
    }

    /** Un .p7m può stare dentro un altro, se firmano più persone. @return list<string> */
    private function p7m(string $file, string $atteso): array
    {
        $chi = [];
        for ($giri = 0; $file !== $atteso; $giri++) {
            if ($giri === 4) {
                throw new RuntimeException(self::ALTRO);
            }
            if (($file[0] ?? '') !== "\x30") {
                $file = (string) base64_decode(preg_replace('/-----[^-]+-----|\s+/', '', $file), true);
            }
            try {
                [$file, $nuovi] = $this->cms($file);
            } catch (RuntimeException $e) {
                throw $giri ? new RuntimeException(self::ALTRO) : $e;
            }
            $chi = [...$chi, ...$nuovi];
        }

        return $chi;
    }

    /** @return array{0: string, 1: list<string>} contenuto e certificati, solo se tutte le firme corrispondono */
    private function cms(string $cms, ?string $contenuto = null): array
    {
        $dir = storage_path('framework/cache/firma-esterna-'.bin2hex(random_bytes(8)));
        File::makeDirectory($dir, 0700, true);
        try {
            file_put_contents("$dir/cms", $cms);
            $contenuto !== null && file_put_contents("$dir/dati", $contenuto);
            while (openssl_error_string());
            // La catena del certificato si controlla dopo, con l'elenco giusto per ogni tipo di firma.
            $ok = $contenuto !== null
                ? @openssl_cms_verify("$dir/dati", OPENSSL_CMS_NOVERIFY | OPENSSL_CMS_BINARY | OPENSSL_CMS_DETACHED, "$dir/chi", [], null, null, null, "$dir/cms", OPENSSL_ENCODING_DER)
                : @openssl_cms_verify("$dir/cms", OPENSSL_CMS_NOVERIFY | OPENSSL_CMS_BINARY, "$dir/chi", [], null, "$dir/fuori", null, null, OPENSSL_ENCODING_DER);
            preg_match_all('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', (string) @file_get_contents("$dir/chi"), $m);
            if ($ok !== true || ! $m[0] || ! str_contains(substr($cms, 0, 90), self::SHA2)) {
                throw new RuntimeException('La firma non è valida: il file non è firmato, oppure è stato cambiato dopo la firma.');
            }

            return [$contenuto ?? (string) file_get_contents("$dir/fuori"), $m[0]];
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /** Codici fiscali scritti nei campi che il certificatore riserva alla persona. @return list<string> */
    private static function fiscali(string $pem): array
    {
        $s = openssl_x509_parse($pem)['subject'] ?? [];
        $testo = strtoupper(implode(' ', array_map(fn ($k) => implode(' ', (array) ($s[$k] ?? '')), ['serialNumber', 'dnQualifier', 'CN'])));
        preg_match_all('/(?<![A-Z0-9])[A-Z0-9]{16}(?![A-Z0-9])/', $testo, $m);

        return array_values(array_unique(array_filter($m[0], CodiceFiscale::valido(...))));
    }

    /** Chi ha rilasciato il certificato, se vale per firmare e se è stato revocato. */
    private function certificato(string $pem): array
    {
        $c = openssl_x509_parse($pem);
        $ora = now()->timestamp;
        if ($c['validFrom_time_t'] > $ora || $c['validTo_time_t'] < $ora) {
            throw new RuntimeException('Il certificato usato per firmare è scaduto.');
        }
        if ($ca = $this->cie($pem)) {
            [$modo, $revoca] = ['cie', $this->revoca->stato($pem, $ca, config('firma_esterna.cie_revoca'), config('firma_esterna.cie_revoca_tls'))];
        } elseif ($ca = $this->certificatori->emittente($pem)) {
            $der = Der::daPem($pem);
            // Le due dichiarazioni del certificatore: certificato qualificato e chiave dentro un dispositivo sicuro.
            if (! str_contains($c['extensions']['keyUsage'] ?? '', 'Non Repudiation') || ! str_contains($der, "\x04\x00\x8e\x46\x01\x01") || ! str_contains($der, "\x04\x00\x8e\x46\x01\x04")) {
                $ca = null;
            } else {
                [$modo, $revoca] = ['qualificata', $this->revoca->stato($pem, $ca)];
            }
        }
        if (! $ca) {
            if (! $this->cns($pem)) {
                throw new RuntimeException('Il certificato usato non vale per questa firma: serve una firma digitale, la carta d\'identità elettronica o una CNS.');
            }
            [$modo, $revoca] = ['cns', $this->revocaCarta->stato($pem)];
        }
        match ($revoca) {
            'valido' => null,
            'revocato' => throw new RuntimeException('Il certificato usato per firmare è stato revocato o sospeso.'),
            default => throw new RuntimeException('Non è stato possibile sapere se il certificato è stato revocato: riprova fra qualche minuto.'),
        };
        $ente = $c['issuer']['O'] ?? $c['issuer']['CN'] ?? '';

        return ['modo' => $modo, 'nome' => VerificaFirma::nome($pem), 'fiscale' => self::fiscali($pem)[0] ?? null, 'certificatore' => is_array($ente) ? end($ente) : $ente, 'scade' => $c['validTo_time_t']];
    }

    private function cie(string $pem): ?string
    {
        preg_match_all('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', (string) file_get_contents(config('firma_esterna.cie')), $m);
        foreach ($m[0] as $ca) {
            if (@openssl_x509_verify($pem, $ca) === 1) {
                return $ca;
            }
        }

        return null;
    }

    private function cns(string $pem): bool
    {
        try {
            Cns::codiceFiscale($pem);
        } catch (RuntimeException) {
            return false;
        }
        // L'elenco degli enti che rilasciano le CNS serve anche se l'accesso con la carta è spento.
        if (! Storage::exists(Cns::AUTORITA)) {
            rescue(fn () => app(Cns::class)->aggiornaAutorita());
        }

        return $this->revocaCarta->emittente($pem) !== null;
    }
}
