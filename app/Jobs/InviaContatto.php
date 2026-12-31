<?php

namespace App\Jobs;

use App\Mail\MessaggioDalSito;
use App\Models\Sito\MessaggioContatto;
use App\Models\User;
use App\Services\Posta;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Email a chi riceve i messaggi di un modulo di contatto. Che la riceva ancora si ricontrolla al momento dell'invio. */
class InviaContatto implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var int[] */
    public array $backoff = [60, 300, 1800];

    public function __construct(public int $messaggio, public int $utente) {}

    public function handle(Posta $posta): void
    {
        $m = MessaggioContatto::with('contatto')->find($this->messaggio);
        $u = User::find($this->utente);
        if ($m && filled($u?->email) && $posta->attiva() && $m->contatto->riceventi()->contains($u)) {
            $posta->invia($u->email, new MessaggioDalSito($m));
        }
    }
}
