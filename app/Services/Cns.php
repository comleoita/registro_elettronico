<?php

namespace App\Services;

use App\Support\Collegamento;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Accesso con la Carta Nazionale dei Servizi, per esempio la Tessera Sanitaria attivata, un lettore e il PIN.
 *
 * Il certificato lo chiede e lo controlla il server web, su un indirizzo dedicato: chi non usa la carta non vede
 * richieste. Il registro ricontrolla che sia davvero una CNS, ne legge il codice fiscale e torna all'indirizzo
 * normale con un codice che vale una volta sola e solo per la sessione che lo ha chiesto.
 */
class Cns
{
    /** Identificativi del profilo AgID del certificato di autenticazione CNS; gli ultimi due sono delle prime carte lombarde. */
    private const POLITICHE = ['1.3.76.16.2.1', '1.3.159.6.1.3.2.10', '1.3.76.12.1.1.10.2.2.10'];

    private const ELENCO = 'https://eidas.agid.gov.it/TL/TSL-IT.xml';

    public const AUTORITA = 'cns/autorita.pem';

    /** Codici degli errori che hanno un messaggio proprio nella pagina di ingresso. */
    public const REVOCATA = 1;

    public const NON_CONTROLLATA = 2;

    public function __construct(private RevocaCarta $revoca) {}

    public static function indirizzo(): string
    {
        return rtrim((string) impostazione('cns_indirizzo'), '/');
    }

    public function attiva(): bool
    {
        return impostazione('cns_attivo') === '1' && str_starts_with(self::indirizzo(), 'https://');
    }

    public function avvia(Request $request): string
    {
        $stato = Str::random(40);
        $request->session()->put('accesso.cns', ['stato' => $stato, 'dal' => now()->getTimestamp()]);

        return self::indirizzo().route('accesso.carta', ['stato' => $stato], false);
    }

    /**
     * Sull'indirizzo dedicato: legge il certificato già verificato dal server web.
     * I dati arrivano dalle variabili del server, che chi visita non può scrivere: le intestazioni della richiesta iniziano sempre con HTTP_.
     */
    public function carta(Request $request): string
    {
        $stato = $request->query('stato');
        if (! is_string($stato) || ! preg_match('/^[A-Za-z0-9]{40}$/', $stato)) {
            throw new RuntimeException('Richiesta non riconosciuta.');
        }
        $s = $request->server;
        if ($request->getHost() !== parse_url(self::indirizzo(), PHP_URL_HOST) || ! $request->isSecure() || $s->get('SSL_CLIENT_VERIFY') !== 'SUCCESS' || ! is_string($s->get('SSL_CLIENT_CERT'))) {
            throw new RuntimeException('Il server non ha ricevuto un certificato valido.');
        }
        $pem = preg_replace('/\n[ \t]+/', "\n", $s->get('SSL_CLIENT_CERT'));
        $cf = self::codiceFiscale($pem);
        match ($this->revoca->stato($pem)) {
            'valido' => null,
            'revocato' => throw new RuntimeException('La carta è stata revocata.', self::REVOCATA),
            default => throw new RuntimeException('Non è stato possibile sapere se la carta è stata revocata.', self::NON_CONTROLLATA),
        };
        $codice = Str::random(60);
        Cache::put('cns.'.hash('sha256', $codice), ['stato' => $stato, 'cf' => $cf], now()->addMinute());

        return Collegamento::verso('accesso.ritorno', 'cns').'?'.http_build_query(['codice' => $codice, 'stato' => $stato]);
    }

    /** Di nuovo sull'indirizzo normale, nella sessione di partenza. */
    public function ritorno(Request $request): string
    {
        $attesa = $request->session()->pull('accesso.cns');
        $codice = $request->query('codice');
        $d = is_string($codice) ? Cache::pull('cns.'.hash('sha256', $codice)) : null;
        if (! $attesa || ! $d || $attesa['dal'] < now()->subMinutes(10)->getTimestamp() || ! hash_equals($attesa['stato'], $d['stato'])) {
            throw new RuntimeException('Richiesta di accesso scaduta o non riconosciuta.');
        }

        return $d['cf'];
    }

    /** Il nome del titolare è "CODICEFISCALE/numero-carta.impronta" (struttura del certificato CNS, AgID). L'impronta è in base64: può contenere altre barre. */
    public static function codiceFiscale(string $certificato): string
    {
        // Nginx può passare il certificato con gli a capo rientrati.
        $c = @openssl_x509_parse(preg_replace('/\n[ \t]+/', "\n", $certificato));
        $ora = now()->getTimestamp();
        if (! $c || $ora < $c['validFrom_time_t'] || $ora > $c['validTo_time_t']) {
            throw new RuntimeException('Certificato illeggibile o scaduto.');
        }
        preg_match_all('/Policy: ([\d.]+)/', (string) ($c['extensions']['certificatePolicies'] ?? ''), $p);
        if (! array_intersect($p[1], self::POLITICHE) || ! str_contains((string) ($c['extensions']['extendedKeyUsage'] ?? ''), 'TLS Web Client Authentication')) {
            throw new RuntimeException('Il certificato non è quello di autenticazione di una CNS.');
        }
        $nome = $c['subject']['CN'] ?? '';
        if (! is_string($nome) || ! preg_match('#^([A-Z]{6}[\dLMNPQRSTUV]{2}[A-Z][\dLMNPQRSTUV]{2}[A-Z][\dLMNPQRSTUV]{3}[A-Z])/\S+$#i', $nome, $m)) {
            throw new RuntimeException('Il certificato non contiene un codice fiscale.');
        }

        return strtoupper($m[1]);
    }

    /**
     * Prepara per il server web l'elenco dei certificatori riconosciuti, preso da quello pubblicato da AgID.
     *
     * @return int certificati scritti
     */
    public function aggiornaAutorita(): int
    {
        $r = Http::timeout(60)->get(self::ELENCO);
        if (! $r->successful()) {
            throw new RuntimeException('L\'elenco di AgID non è raggiungibile.');
        }
        $xml = new \XMLReader;
        if (! $xml->XML($r->body(), null, LIBXML_NONET)) {
            throw new RuntimeException('L\'elenco di AgID non è leggibile.');
        }
        $pem = [];
        while (@$xml->read()) {
            if ($xml->nodeType !== \XMLReader::ELEMENT || $xml->localName !== 'ServiceInformation') {
                continue;
            }
            $s = $xml->readOuterXml();
            if (! preg_match('#Svctype/IdV\s*<#', $s) || ! preg_match('#Svcstatus/recognisedatnationallevel\s*<#', $s)) {
                continue;
            }
            preg_match_all('#<(?:\w+:)?X509Certificate>([^<]+)<#', $s, $m);
            foreach ($m[1] as $b64) {
                $x = "-----BEGIN CERTIFICATE-----\n".chunk_split(preg_replace('/\s+/', '', $b64), 64, "\n").'-----END CERTIFICATE-----';
                $c = @openssl_x509_parse($x);
                if ($c && $c['validTo_time_t'] > now()->getTimestamp()) {
                    $nome = is_array($c['subject']['CN'] ?? '') ? implode(' ', $c['subject']['CN']) : ($c['subject']['CN'] ?? '');
                    $pem[openssl_x509_fingerprint($x, 'sha256')] = '# '.preg_replace('/[^\x20-\x7e]/', '?', $nome)."\n$x\n";
                }
            }
        }
        // Un elenco vuoto o monco non deve sostituire quello buono.
        if (count($pem) < 5) {
            throw new RuntimeException('L\'elenco di AgID non contiene certificatori utilizzabili.');
        }
        Storage::put(self::AUTORITA, '# Certificatori riconosciuti da AgID, '.(new DateTimeImmutable)->format('d/m/Y')."\n".implode("\n", $pem));

        return count($pem);
    }
}
