<?php

namespace App\Services;

use FirmaTessera\Servizi\Revoca;
use FirmaTessera\Supporto\Der;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Controlla se una CNS è stata revocata, per esempio dopo un furto: prima chiede al servizio dell'ente (OCSP),
 * poi cerca nell'elenco dei revocati (CRL). Gli indirizzi sono quelli scritti nel certificato, già verificato dal server web.
 */
class RevocaCarta
{
    private const FIRME = ['2a864886f70d01010b' => 'sha256', '2a864886f70d01010c' => 'sha384', '2a864886f70d01010d' => 'sha512', '2a8648ce3d040302' => 'sha256', '2a8648ce3d040303' => 'sha384'];

    private const MASSIMO = 30 * 1024 * 1024;

    public function __construct(private Revoca $servizio) {}

    /** @return string valido, revocato oppure ignoto (nessuna risposta affidabile) */
    public function stato(string $pem): string
    {
        $ente = $this->emittente($pem);
        if (! $ente) {
            return 'ignoto';
        }
        $stato = $this->servizio->stato($pem, $ente);

        return $stato === 'ignoto' ? $this->elenco($pem, $ente) : $stato;
    }

    /** Ente riconosciuto da AgID che ha rilasciato la carta. */
    public function emittente(string $pem): ?string
    {
        preg_match_all('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', (string) Storage::get(Cns::AUTORITA), $m);
        foreach ($m[0] as $ca) {
            if (@openssl_x509_verify($pem, $ca) === 1) {
                return $ca;
            }
        }

        return null;
    }

    private function elenco(string $pem, string $ente): string
    {
        preg_match_all('/URI:(https?:\/\/\S+)/', (string) (openssl_x509_parse($pem)['extensions']['crlDistributionPoints'] ?? ''), $m);
        foreach ($m[1] as $url) {
            try {
                return $this->cerca($this->scarica($url), $url, $pem, $ente);
            } catch (Throwable $x) {
                report($x);
            }
        }

        return 'ignoto';
    }

    private function scarica(string $url): string
    {
        $chiave = 'cns.crl.'.hash('sha256', $url);
        $file = 'cns/crl-'.hash('sha256', $url);
        // L'elenco si rilegge ogni ora anche se l'ente lo dichiara valido più a lungo.
        if (Cache::has($chiave) && Storage::exists($file)) {
            return Storage::get($file);
        }
        $r = Http::timeout(30)->withOptions(['allow_redirects' => false, 'progress' => function ($totale, $letti) {
            if (max($totale, $letti) > self::MASSIMO) {
                throw new RuntimeException('L\'elenco dei revocati è troppo grande.');
            }
        }])->get($url)->throw()->body();
        $r = str_starts_with($r, '-----') ? Der::daPem($r) : $r;
        Storage::put($file, $r);
        Cache::put($chiave, true, now()->addHour());

        return $r;
    }

    private function cerca(string $crl, string $url, string $pem, string $ente): string
    {
        $c = Der::certificato(Der::daPem($pem));
        [$dati, $algoritmo, $firma] = Der::leggi($crl)->figli();
        $hash = self::FIRME[bin2hex($algoritmo->figli()[0]->valore)] ?? throw new RuntimeException('Firma dell\'elenco dei revocati non riconosciuta.');
        if (openssl_verify($dati->tutto, substr($firma->valore, 1), $ente, $hash) !== 1) {
            throw new RuntimeException('L\'elenco dei revocati non è firmato dall\'ente della carta.');
        }
        $p = $dati->figli();
        $i = $p[0]->tipo === 0x02 ? 1 : 0; // la versione può mancare
        $data = fn (Der $d) => in_array($d->tipo, [0x17, 0x18], true) ? strtotime($d->tipo === 0x17 ? '20'.$d->valore : $d->valore) : false;
        $scade = isset($p[$i + 3]) ? $data($p[$i + 3]) : false;
        if ($p[$i + 1]->tutto !== $c['emittente'] || ! $scade || $scade < now()->subMinutes(5)->getTimestamp()) {
            throw new RuntimeException('L\'elenco dei revocati è vecchio o di un altro ente.');
        }
        $fine = end($p);
        // Un elenco parziale dichiara a quale indirizzo corrisponde: deve essere quello scritto nella carta.
        if ($fine->tipo === 0xA0 && str_contains($fine->valore, "\x06\x03\x55\x1d\x1c") && ! str_contains($fine->valore, $url)) {
            throw new RuntimeException('L\'elenco dei revocati è parziale e non riguarda questa carta.');
        }
        $revocati = $p[$i + 4] ?? null;
        if ($revocati?->tipo !== 0x30) {
            return 'valido';
        }

        // Ogni voce è "numero di serie, data": si cerca la coppia senza scomporre elenchi che possono avere centinaia di migliaia di voci.
        return preg_match('/'.preg_quote($c['seriale'], '/').'[\x17\x18]/s', $revocati->valore) ? 'revocato' : 'valido';
    }
}
