<?php

namespace App\Services\Azioni;

use App\Models\Scrutinio;
use App\Models\User;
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

    /** Dopo lo scrutinio il registro di quei giorni è chiuso: può intervenire solo il dirigente, oppure si riapre lo scrutinio. */
    protected function primaDelloScrutinio(User $u, int $classe, mixed $data): void
    {
        if (! $u->dirigente() && $s = Scrutinio::chiusoPer($classe, $data)) {
            $this->rifiuta(['data' => "Lo scrutinio del periodo \"{$s->periodo->nome}\" è chiuso: lezioni, assenze e note fino a quel giorno non si modificano. Può farlo solo il dirigente scolastico."]);
        }
    }

    protected function rifiuta(string|array $errori): never
    {
        throw ValidationException::withMessages((array) $errori);
    }
}
