<?php

namespace App\Jobs;

use App\Mail\Messaggio;
use App\Services\Posta;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\RateLimiter;

/** Risposta automatica a chi scrive alla scuola: messaggio ricevuto, oppure protocollato con il suo numero. */
class ConfermaPosta implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 300;

    /** Limite giornaliero per indirizzo: due risponditori automatici non si scrivono all'infinito. */
    private const AL_GIORNO = 20;

    /** @param array{casella: string, a: string, oggetto: string, id: ?string} $posta */
    public function __construct(public array $posta, public ?string $numero = null, public ?string $data = null) {}

    public static function attiva(string $casella, string $quando): bool
    {
        // La PEC ha già la ricevuta di consegna del gestore: una seconda conferma di ricezione non serve.
        return impostazione("casella_{$casella}_conferma_$quando") === '1' && ! ($casella === 'pec' && $quando === 'ricezione') && app(Posta::class)->attiva($casella);
    }

    /** @param array|null $posta dati per rispondere, presenti solo nei messaggi a cui è giusto rispondere */
    public static function manda(?array $posta, string $quando, ?string $numero = null, ?string $data = null): void
    {
        if ($posta && self::attiva($posta['casella'], $quando)) {
            self::dispatch($posta, $numero, $data)->afterCommit();
        }
    }

    public function handle(Posta $posta): void
    {
        ['casella' => $casella, 'a' => $a, 'oggetto' => $oggetto, 'id' => $id] = $this->posta;
        if (! $posta->attiva($casella) || ($this->attempts() <= 1 && RateLimiter::hit('conferma|'.sha1(strtolower($a)), 86400) > self::AL_GIORNO)) {
            return;
        }
        $righe = $this->numero
            ? ["Il messaggio \"$oggetto\" è stato registrato al protocollo della scuola con il numero {$this->numero} del {$this->data}.", 'Indica questo numero nelle prossime comunicazioni sullo stesso argomento.']
            : ["La scuola ha ricevuto il messaggio \"$oggetto\".", 'Se verrà registrato al protocollo, l\'ufficio lo tratterà secondo le procedure della scuola.'];
        $m = new Messaggio($this->numero ? "Protocollo {$this->numero}: $oggetto" : "Ricevuto: $oggetto", $righe, motivo: 'Messaggio automatico: non occorre rispondere.');
        $m->withSymfonyMessage(function ($email) use ($id) {
            // Chi riceve capisce che è una risposta automatica e non ne genera un'altra (RFC 3834).
            $email->getHeaders()->addTextHeader('Auto-Submitted', 'auto-replied');
            if ($id && preg_match('/^[^\s<>]+$/', $id)) {
                $email->getHeaders()->addTextHeader('In-Reply-To', "<$id>");
                $email->getHeaders()->addTextHeader('References', "<$id>");
            }
        });
        $posta->invia($a, $m, $casella);
    }
}
