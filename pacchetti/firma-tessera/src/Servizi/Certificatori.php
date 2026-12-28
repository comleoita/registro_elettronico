<?php

namespace FirmaTessera\Servizi;

use FirmaTessera\Supporto\Der;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/** Certificatori qualificati italiani, dall'elenco di fiducia che AgID pubblica per legge. */
class Certificatori
{
    /** @return list<string> certificati in PEM */
    public function elenco(): array
    {
        $d = json_decode((string) self::disco()->get(self::file()), true);
        if (! $d || $d['letto'] < now()->subWeek()->timestamp) {
            try {
                $d = $this->aggiorna();
            } catch (Throwable $e) {
                // Senza rete vale la copia precedente, finché l'elenco non scade.
                report($e);
                if (! $d || $d['scade'] < now()->timestamp) {
                    throw new RuntimeException('Non riesco a leggere l\'elenco ufficiale dei certificatori: riprova fra qualche minuto.');
                }
            }
        }

        return [...$d['certificati'], ...$this->prova()];
    }

    /** Autorità di prova per chi sviluppa: fuori dagli ambienti locali non conta mai. */
    private function prova(): array
    {
        $file = config('firma-tessera.certificatori.prova');

        return $file && app()->environment('local', 'testing') && is_file($file) ? [(string) file_get_contents($file)] : [];
    }

    private static function disco(): Filesystem
    {
        return Storage::disk(config('firma-tessera.archivio.disco'));
    }

    private static function file(): string
    {
        return config('firma-tessera.archivio.cartella').'/certificatori.json';
    }

    /** @return array{letto: int, scade: int, certificati: list<string>} */
    public function aggiorna(): array
    {
        $xml = Http::timeout(40)->withOptions(['allow_redirects' => false])->get(config('firma-tessera.certificatori.indirizzo'))->throw()->body();
        preg_match('/<(?:\w+:)?NextUpdate>\s*<(?:\w+:)?dateTime>([^<]+)</', $xml, $m) || throw new RuntimeException('Elenco dei certificatori non riconosciuto.');
        $certificati = [];
        preg_match_all('/<(?:\w+:)?TSPService>.*?<\/(?:\w+:)?TSPService>/s', $xml, $servizi);
        foreach ($servizi[0] as $s) {
            $s = preg_split('/<(?:\w+:)?ServiceHistory>/', $s)[0];
            // Solo servizi attivi che rilasciano certificati qualificati di firma.
            if (str_contains($s, '/Svctype/CA/QC<') && str_contains($s, '/Svcstatus/granted<') && str_contains($s, '/ForeSignatures<') && preg_match_all('/X509Certificate>([^<]+)</', $s, $c)) {
                foreach ($c[1] as $b) {
                    $pem = Der::pem(base64_decode(html_entity_decode($b)));
                    // Un certificato scritto male nell'elenco non deve fermare gli altri.
                    openssl_x509_parse($pem) && $certificati[] = $pem;
                }
            }
        }
        if (! $certificati) {
            throw new RuntimeException('L\'elenco dei certificatori è vuoto.');
        }
        $d = ['letto' => now()->timestamp, 'scade' => strtotime($m[1]), 'certificati' => array_values(array_unique($certificati))];
        self::disco()->put(self::file(), json_encode($d));

        return $d;
    }

    /** Certificatore dell'elenco che ha davvero rilasciato questo certificato. */
    public function emittente(string $pem): ?string
    {
        $nome = Der::certificato(Der::daPem($pem))['emittente'];
        foreach ($this->elenco() as $ca) {
            if (Der::certificato(Der::daPem($ca))['nome'] === $nome && openssl_x509_verify($pem, $ca) === 1) {
                return $ca;
            }
        }

        return null;
    }
}
