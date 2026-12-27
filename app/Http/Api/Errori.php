<?php

namespace App\Http\Api;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Tutti gli errori delle API hanno la stessa forma: codice per il programma, messaggio per la persona. */
class Errori
{
    /** Codice => [stato, significato]: usato anche dalla descrizione OpenAPI. */
    public const CODICI = [
        'richiesta_non_valida' => [400, 'La richiesta non è scritta nel modo giusto.'],
        'token_mancante' => [401, 'Manca il token di accesso.'],
        'token_non_valido' => [401, 'Il token non vale più: va rinnovato e, se il rinnovo non riesce, bisogna entrare di nuovo.'],
        'token_scaduto' => [401, 'Il token di accesso è scaduto: va rinnovato.'],
        'non_consentito' => [403, 'La persona non ha il permesso per questa operazione.'],
        'accesso_da_completare' => [403, 'Prima bisogna scegliere una nuova password o attivare il codice temporaneo dal sito.'],
        'non_trovato' => [404, 'L\'elemento non esiste.'],
        'modulo_spento' => [404, 'La scuola non usa questa funzione.'],
        'metodo_non_ammesso' => [405, 'Metodo HTTP non previsto per questo indirizzo.'],
        'dati_non_validi' => [422, 'I dati inviati non sono validi: il dettaglio è in "campi".'],
        'operazione_non_possibile' => [422, 'L\'operazione non si può fare con questi dati o in questo momento.'],
        'troppe_richieste' => [429, 'Troppe richieste: riprovare dopo i secondi indicati in Retry-After.'],
        'errore_interno' => [500, 'Errore del server.'],
        'api_spente' => [503, 'La scuola non ha attivato le API.'],
        'manutenzione' => [503, 'Il registro è in manutenzione.'],
    ];

    public static function risposta(string $codice, ?string $messaggio = null, array $campi = [], array $intestazioni = [], array $altro = []): JsonResponse
    {
        [$stato, $testo] = self::CODICI[$codice];

        return response()->json(['errore' => ['codice' => $codice, 'messaggio' => $messaggio ?: $testo, 'campi' => (object) $campi] + $altro], $stato, $intestazioni + ['Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function da(Throwable $e): JsonResponse
    {
        if ($e instanceof ValidationException) {
            // Senza nome di campo è un messaggio generale, come quelli in cima alle pagine.
            $campi = array_filter($e->errors(), fn ($k) => is_string($k) && $k !== '', ARRAY_FILTER_USE_KEY);
            $primo = collect($e->errors())->flatten()->first();

            return self::risposta($campi ? 'dati_non_validi' : 'operazione_non_possibile', $primo, $campi);
        }
        if ($e instanceof ModelNotFoundException) {
            return self::risposta('non_trovato');
        }
        if ($e instanceof AuthorizationException) {
            return self::risposta('non_consentito');
        }
        if ($e instanceof AuthenticationException) {
            return self::risposta('token_mancante');
        }
        $stato = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;
        $intestazioni = $e instanceof HttpExceptionInterface ? array_intersect_key($e->getHeaders(), array_flip(['Retry-After', 'Allow'])) : [];
        $codice = match (true) {
            $stato === 401 => 'token_non_valido',
            $stato === 403 => 'non_consentito',
            $stato === 404 => 'non_trovato',
            $stato === 405 => 'metodo_non_ammesso',
            $stato === 422, $stato === 409 => 'operazione_non_possibile',
            $stato === 429 => 'troppe_richieste',
            $stato === 503 => 'manutenzione',
            $stato >= 400 && $stato < 500 => 'richiesta_non_valida',
            default => 'errore_interno',
        };
        // I messaggi scritti da noi sono in italiano; quelli del framework e degli errori interni non si mostrano.
        $nostro = $stato < 500 && ! in_array($stato, [404, 405, 429], true) && ! in_array($e->getMessage(), ['This action is unauthorized.', 'Forbidden', 'Unprocessable Entity'], true) ? $e->getMessage() : null;

        return self::risposta($codice, $nostro ?: null, [], $intestazioni);
    }
}
