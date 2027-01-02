<?php

namespace FirmaTessera\Servizi;

use FirmaTessera\Supporto\Der;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/** Chiede al certificatore (OCSP) se un certificato è ancora valido o è stato revocato. */
class Revoca
{
    private const FIRME = ['2a864886f70d01010b' => 'sha256', '2a864886f70d01010c' => 'sha384', '2a864886f70d01010d' => 'sha512', '2a8648ce3d040302' => 'sha256', '2a8648ce3d040303' => 'sha384', '2a864886f70d010105' => 'sha1'];

    /**
     * @param  ?string  $servizio  indirizzo da usare al posto di quello scritto nel certificato
     * @param  bool  $tls  controlla anche il certificato https del servizio; la risposta è comunque firmata dall'ente e si controlla sempre
     * @return string valido, revocato oppure ignoto (servizio non raggiungibile)
     */
    public function stato(string $pem, string $emittente, ?string $servizio = null, bool $tls = true): string
    {
        $accesso = openssl_x509_parse($pem)['extensions']['authorityInfoAccess'] ?? '';
        $servizio ??= preg_match('/OCSP - URI:(https?:\/\/\S+)/', $accesso, $m) ? $m[1] : null;
        if (! $servizio) {
            return 'ignoto';
        }
        try {
            $c = Der::certificato(Der::daPem($pem));
            $e = Der::certificato(Der::daPem($emittente));
            $id = Der::crea(0x30, Der::crea(0x30, "\x06\x05\x2b\x0e\x03\x02\x1a", "\x05\x00"), Der::crea(4, sha1($e['nome'], true)), Der::crea(4, sha1($e['chiave'], true)), $c['seriale']);
            $domanda = Der::crea(0x30, Der::crea(0x30, Der::crea(0x30, Der::crea(0x30, $id))));
            $r = Http::timeout(15)->withOptions(['allow_redirects' => false] + ($tls ? [] : ['verify' => false]))->withBody($domanda, 'application/ocsp-request')->post($servizio)->throw()->body();

            return $this->leggi($r, $c['seriale'], $e, $emittente);
        } catch (Throwable $x) {
            report($x);

            return 'ignoto';
        }
    }

    private function leggi(string $r, string $seriale, array $e, string $emittente): string
    {
        [$esito, $corpo] = [...Der::leggi($r)->figli(), null, null];
        if ($esito->valore !== "\0" || ! $corpo) {
            throw new RuntimeException('Il servizio di revoca non ha risposto.');
        }
        $base = Der::leggi(Der::leggi($corpo->valore)->figli()[1]->valore)->figli();
        [$dati, $algoritmo, $firma] = $base;
        $hash = self::FIRME[bin2hex($algoritmo->figli()[0]->valore)] ?? throw new RuntimeException('Firma della risposta non riconosciuta.');
        $chi = [$emittente];
        if (isset($base[3])) {
            foreach (Der::leggi($base[3]->valore)->figli() as $c) {
                $pem = Der::pem($c->tutto);
                $usi = openssl_x509_parse($pem)['extensions']['extendedKeyUsage'] ?? '';
                if (str_contains($usi, 'OCSP Signing') && openssl_x509_verify($pem, $emittente) === 1) {
                    $chi[] = $pem;
                }
            }
        }
        if (! array_filter($chi, fn ($c) => openssl_verify($dati->tutto, substr($firma->valore, 1), $c, $hash) === 1)) {
            throw new RuntimeException('La risposta sulla revoca non è firmata dal certificatore.');
        }
        foreach ($dati->figli() as $p) {
            if ($p->tipo !== 0x30) {
                continue;
            }
            foreach ($p->figli() as $x) {
                $v = $x->tipo === 0x30 ? $x->figli() : [];
                $id = isset($v[0]) && $v[0]->tipo === 0x30 ? $v[0]->figli() : [];
                if (count($id) !== 4 || $id[3]->tutto !== $seriale || $id[2]->valore !== sha1($e['chiave'], true)) {
                    continue;
                }
                $scade = isset($v[3]) && $v[3]->tipo === 0xA0 ? strtotime(Der::leggi($v[3]->valore)->valore) : null;
                // Senza scadenza la risposta vale solo se è appena stata prodotta: altrimenti se ne potrebbe riusare una vecchia.
                if ($scade ? $scade < now()->subMinutes(5)->timestamp : strtotime($v[2]->valore) < now()->subDay()->timestamp) {
                    throw new RuntimeException('La risposta sulla revoca è vecchia.');
                }

                return match ($v[1]->tipo) {
                    0x80 => 'valido', 0xA1 => 'revocato', default => 'ignoto'
                };
            }
        }

        return 'ignoto';
    }
}
