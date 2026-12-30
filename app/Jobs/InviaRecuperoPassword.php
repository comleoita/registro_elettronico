<?php

namespace App\Jobs;

use App\Http\Middleware\ControllaUtente;
use App\Mail\Messaggio;
use App\Models\CodiceMonouso;
use App\Models\User;
use App\Services\Posta;
use App\Support\Collegamento;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;

/**
 * Cerca l'utenza e invia il collegamento per la nuova password. Tutto avviene in coda, anche la ricerca:
 * né il testo né il tempo della risposta dicono se l'utente esiste.
 */
class InviaRecuperoPassword implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public const MINUTI = 60;

    public int $tries = 2;

    public int $backoff = 60;

    public function __construct(public string $chi) {}

    public function handle(Posta $posta): void
    {
        if (! $posta->attiva()) {
            return;
        }
        // Una famiglia può usare lo stesso indirizzo per più utenze: ognuna riceve il proprio collegamento.
        $utenti = User::where('attivo', true)->whereNotNull('email')->whereNotNull('email_verificata_il')
            ->where(fn ($q) => $q->whereRaw('lower(username) = ?', [$this->chi])->orWhereRaw('lower(email) = ?', [$this->chi])->orWhereRaw('lower(codice_fiscale) = ?', [$this->chi]))->limit(5)->get()
            // Come all'accesso: vale solo il testo esatto, così il limite di richieste è uno per persona.
            ->filter(fn ($u) => in_array($this->chi, array_map(fn ($v) => Str::lower((string) $v), [$u->username, $u->email, $u->codice_fiscale]), true));
        foreach ($utenti as $u) {
            if (ControllaUtente::bloccato($u)) {
                continue;
            }
            $codice = CodiceMonouso::crea($u, 'password', self::MINUTI);
            $posta->invia($u->email, new Messaggio('Scegli una nuova password', [
                "È stata chiesta una nuova password per il nome utente {$u->username}.", 'Il collegamento vale '.self::MINUTI.' minuti e si può usare una sola volta. Se non l\'hai chiesta tu, ignora questo messaggio: la password non cambia.',
            ], Collegamento::verso('recupero.nuova', $codice), 'Scegli la password', 'Messaggio inviato dal registro elettronico della scuola. Non inoltrarlo a nessuno.'));
        }
    }
}
