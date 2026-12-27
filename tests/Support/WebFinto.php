<?php

namespace Tests\Support;

use App\Services\RispostaWeb;
use App\Services\ScaricaWeb;
use RuntimeException;

/** Rete finta per i test: risponde solo agli indirizzi indicati, gli altri non esistono. Nessuna richiesta esce davvero. */
class WebFinto extends ScaricaWeb
{
    /** @var list<string> */
    public array $richieste = [];

    /** @param array<string, string|array|RispostaWeb> $pagine indirizzo => corpo, dati da dare in JSON o risposta completa */
    public function __construct(public array $pagine) {}

    public function prendi(string $url, int $massimo = 10_485_760, array $intestazioni = [], int $secondi = 15): RispostaWeb
    {
        $this->richieste[] = $url;
        $r = $this->pagine[$url] ?? null;
        if (is_string($r) && strlen($r) > $massimo) {
            throw new RuntimeException('Il file è troppo grande.', self::GRANDE);
        }

        return match (true) {
            $r instanceof RispostaWeb => $r,
            is_array($r) => new RispostaWeb($url, 200, json_encode($r), ['content-type' => 'application/json']),
            is_string($r) => new RispostaWeb($url, 200, $r, ['content-type' => 'text/html; charset=UTF-8']),
            default => new RispostaWeb($url, 404, ''),
        };
    }
}
