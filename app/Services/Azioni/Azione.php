<?php

namespace App\Services\Azioni;

use Illuminate\Validation\ValidationException;

/**
 * Azioni del registro usate sia dalle pagine sia dalle API: permessi, controlli ed effetti stanno solo qui.
 * Chi non può riceve 403; una richiesta non valida o rifiutata è un errore di compilazione.
 */
abstract class Azione
{
    use Comuni;

    protected function fatto(string $messaggio, ?string $rotta = null, mixed $parametri = []): Esito
    {
        return new Esito($messaggio, $rotta, $parametri);
    }

    protected function rifiuta(string|array $errori): never
    {
        throw ValidationException::withMessages((array) $errori);
    }
}
