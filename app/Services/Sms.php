<?php

namespace App\Services;

use App\Models\User;
use App\Support\Segreti;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * SMS attraverso il fornitore scelto dalla scuola: quasi tutti accettano una richiesta HTTPS con numero e testo.
 * Costano, quindi la scuola decide per quali avvisi si possono chiedere e quanti al giorno.
 */
class Sms
{
    public const ACCESSI = ['bearer' => 'Token (Authorization: Bearer)', 'basic' => 'Utente e password (utente:password)', 'intestazione' => 'Chiave in un\'intestazione a scelta'];

    public const FORMATI = ['json' => 'JSON', 'form' => 'Modulo web'];

    /** Le circolari sono troppe per un SMS; gli avvisi di sicurezza vanno sempre per email. */
    public const ESCLUSI = ['circolare', 'accesso'];

    public const PREDEFINITI = ['colloquio', 'comunicazione', 'sostituzione'];

    public function attivo(): bool
    {
        return impostazione('sms_url') && Segreti::leggi('sms_chiave');
    }

    /** @return list<string> avvisi per cui un utente può chiedere l'SMS */
    public static function eventi(): array
    {
        return array_values(array_diff(array_filter(explode(',', (string) impostazione('sms_eventi', implode(',', self::PREDEFINITI)))), self::ESCLUSI));
    }

    /** Cellulare italiano o estero in formato internazionale; niente per i numeri fissi. */
    public static function normalizza(?string $numero): ?string
    {
        $n = preg_replace('/[^\d+]/', '', (string) $numero);
        $n = preg_replace('/^00/', '+', $n);
        if (preg_match('/^3\d{8,9}$/', $n)) {
            $n = "+39$n";
        }

        return preg_match('/^(\+393\d{8,9}|\+(?!39)[1-9]\d{7,14})$/', $n) ? $n : null;
    }

    public static function numero(User $u): ?string
    {
        foreach (array_filter([$u->genitore, $u->docente, $u->alunno, $u]) as $scheda) {
            if ($n = self::normalizza($scheda->cellulare) ?? self::normalizza($scheda->telefono)) {
                return $n;
            }
        }

        return null;
    }

    public function manda(string $numero, string $testo): void
    {
        $chiave = (string) Segreti::leggi('sms_chiave');
        $url = (string) impostazione('sms_url');
        if ($chiave === '' || ! str_starts_with($url, 'https://')) {
            throw new RuntimeException('Il servizio SMS non è configurato.');
        }
        $massimo = (int) impostazione('sms_massimo', '200');
        $conto = 'sms.'.today()->format('Y-m-d');
        Cache::add($conto, 0, now()->endOfDay());
        if (Cache::increment($conto) > $massimo) {
            throw new RuntimeException("Raggiunto il massimo di $massimo SMS al giorno.");
        }
        $dati = [impostazione('sms_campo_numero', 'to') => $numero, impostazione('sms_campo_testo', 'text') => mb_substr($testo, 0, 300)];
        if ($mittente = impostazione('sms_mittente')) {
            $dati[impostazione('sms_campo_mittente', 'from')] = $mittente;
        }
        $http = Http::timeout(15)->connectTimeout(5)->withoutRedirecting()->acceptJson();
        $http = match (impostazione('sms_accesso', 'bearer')) {
            'basic' => $http->withBasicAuth(...array_pad(explode(':', $chiave, 2), 2, '')),
            'intestazione' => $http->withHeaders([impostazione('sms_intestazione', 'X-Api-Key') => $chiave]),
            default => $http->withToken($chiave),
        };
        try {
            $r = (impostazione('sms_formato', 'json') === 'form' ? $http->asForm() : $http->asJson())->post($url, $dati);
        } catch (ConnectionException) {
            throw new RuntimeException('Il servizio SMS non è raggiungibile.');
        }
        // La risposta può contenere il numero o la chiave: si riporta solo il codice.
        if (! $r->successful()) {
            throw new RuntimeException('Il servizio SMS ha rifiutato il messaggio (codice '.$r->status().').');
        }
    }
}
