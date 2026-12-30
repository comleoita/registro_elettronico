<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Record DNS su Cloudflare, con un token che la scuola crea sul sito di Cloudflare e che vale solo per i DNS.
 * Tocca soltanto i nomi richiesti: posta, sito e ogni altro record restano come sono.
 */
class Cloudflare
{
    private const API = 'https://api.cloudflare.com/client/v4';

    public const TOKEN = '/^[A-Za-z0-9_-]{30,250}$/';

    public const PAGINA_TOKEN = 'https://dash.cloudflare.com/profile/api-tokens';

    /** Pagina di Cloudflare con i permessi già scelti: chi la apre entra con le proprie credenziali sul sito di Cloudflare. */
    public static function creaToken(): string
    {
        return self::PAGINA_TOKEN.'?'.http_build_query(['permissionGroupKeys' => json_encode([['key' => 'zone', 'type' => 'read'], ['key' => 'dns', 'type' => 'edit']]), 'accountId' => '*', 'zoneId' => 'all', 'name' => 'Registro elettronico'], '', '&', PHP_QUERY_RFC3986);
    }

    /** @return string identificativo del dominio su Cloudflare */
    public function zona(string $token, string $nome): string
    {
        $z = collect($this->chiama($token, 'get', '/zones', ['name' => $nome])['result'] ?? [])->firstWhere('name', $nome);
        if (! $z || ! preg_match('/^[a-f0-9]{32}$/', (string) ($z['id'] ?? ''))) {
            throw new RuntimeException("Il token non vede il dominio $nome. Crealo con l'account Cloudflare che lo gestisce e scegli quel dominio.");
        }
        if (($z['status'] ?? '') !== 'active') {
            throw new RuntimeException("Su Cloudflare il dominio $nome non è ancora attivo.");
        }

        return $z['id'];
    }

    /**
     * Confronta i record consigliati con quelli presenti. "mano" e "posta": la situazione non si può risolvere senza rischi.
     *
     * @param  list<array{nome: string, valore: string, perche: string}>  $consigliati
     * @return array{record: list<array<string, mixed>>, caa: bool}
     */
    public function confronta(string $token, string $zona, array $consigliati): array
    {
        $tutti = [];
        for ($p = 1, $pagine = 1; $p <= $pagine && $p <= 100; $p++) {
            $r = $this->chiama($token, 'get', "/zones/$zona/dns_records", ['per_page' => 100, 'page' => $p]);
            $tutti = [...$tutti, ...($r['result'] ?? [])];
            $pagine = (int) ($r['result_info']['total_pages'] ?? 1);
        }
        $caa = collect($tutti)->where('type', 'CAA');

        return ['record' => array_map(function ($c) use ($tutti, $consigliati) {
            $ci = collect($tutti)->filter(fn ($r) => strtolower($r['name']) === $c['nome'] && in_array($r['type'], ['A', 'AAAA', 'CNAME', 'NS'], true))->values();
            $uno = $ci->first();
            // La posta della scuola arriva a questo nome: cambiandolo smetterebbe di arrivare.
            $posta = collect($tutti)->contains(fn ($r) => $r['type'] === 'MX' && rtrim(strtolower($r['content']), '.') === $c['nome']);
            $stato = match (true) {
                $ci->isEmpty() => 'crea',
                $ci->count() > 1 || in_array($uno['type'], ['AAAA', 'NS'], true) || ($uno['meta']['read_only'] ?? false) => 'mano',
                $uno['type'] === 'A' && $uno['content'] === $c['valore'] => ($uno['proxied'] ?? false) ? 'cambia' : 'presente',
                $posta => 'posta',
                default => 'cambia',
            };

            // Chi punta a questo nome lo segue sul nuovo server.
            $seguono = $stato === 'cambia' ? collect($tutti)->filter(fn ($r) => $r['type'] === 'CNAME' && rtrim(strtolower($r['content']), '.') === $c['nome'] && ! in_array(strtolower($r['name']), array_column($consigliati, 'nome'), true))->pluck('name')->values()->all() : [];

            return $c + ['seguono' => $seguono, 'stato' => $stato, 'id' => $stato === 'cambia' ? $uno['id'] : null, 'chiave' => $stato === 'cambia' ? self::chiave($uno) : null,
                'ora' => $ci->map(fn ($r) => $r['type'].' '.$r['content'].(($r['proxied'] ?? false) ? ' (nuvola arancione)' : ''))->all()];
        }, $consigliati),
            // Con record CAA che non lo nominano, Let's Encrypt rifiuta il certificato.
            'caa' => $caa->isNotEmpty() && ! $caa->contains(fn ($r) => str_contains(strtolower($r['content']), 'letsencrypt.org'))];
    }

    /** Un record cambiato dopo l'anteprima ha un'altra chiave: non si sostituisce senza una nuova conferma. */
    private static function chiave(array $r): string
    {
        return hash('sha256', implode('|', [$r['id'], $r['type'], $r['content'], (int) ($r['proxied'] ?? false)]));
    }

    /** @param array<string, mixed> $r riga di confronta() */
    public function scrivi(string $token, string $zona, array $r): void
    {
        // Nuvola grigia: con quella arancione il registro vedrebbe gli indirizzi di Cloudflare e la CNS non funzionerebbe.
        $dati = ['type' => 'A', 'name' => $r['nome'], 'content' => $r['valore'], 'ttl' => 1, 'proxied' => false, 'comment' => 'Registro elettronico'];
        if ($r['id'] !== null && ! preg_match('/^[a-f0-9]{32}$/', $r['id'])) {
            throw new RuntimeException('Cloudflare ha dato una risposta non riconosciuta.');
        }
        $this->chiama($token, $r['id'] ? 'put' : 'post', "/zones/$zona/dns_records".($r['id'] ? '/'.$r['id'] : ''), $dati);
    }

    /** @return array<string, mixed> */
    private function chiama(string $token, string $metodo, string $percorso, array $dati = []): array
    {
        try {
            $r = Http::withToken($token)->acceptJson()->asJson()->connectTimeout(5)->timeout(20)->withoutRedirecting()->$metodo(self::API.$percorso, $dati);
        } catch (ConnectionException) {
            throw new RuntimeException('Cloudflare non risponde: riprova tra poco.');
        }
        if (in_array($r->status(), [401, 403], true) || ($r->status() === 400 && str_contains($percorso, '/zones') && in_array($r->json('errors.0.code'), [6003, 6111, 9109, 10000], true))) {
            throw new RuntimeException('Cloudflare non accetta il token: è sbagliato, scaduto o senza il permesso sui DNS.');
        }
        if (! $r->successful() || $r->json('success') !== true) {
            throw new RuntimeException('Cloudflare ha rifiutato la richiesta: '.mb_substr((string) ($r->json('errors.0.message') ?? 'errore '.$r->status()), 0, 200));
        }

        return $r->json();
    }
}
