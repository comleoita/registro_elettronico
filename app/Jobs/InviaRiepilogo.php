<?php

namespace App\Jobs;

use App\Mail\Messaggio;
use App\Models\Avviso;
use App\Models\PreferenzaNotifiche;
use App\Models\User;
use App\Services\Notifiche;
use App\Services\Posta;
use App\Services\Telegram;
use App\Support\Collegamento;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Riepilogo giornaliero delle circolari per un utente su un canale. */
class InviaRiepilogo implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var int[] */
    public array $backoff = [60, 300, 1800];

    /** @param int[] $avvisi */
    public function __construct(public int $utente, public string $canale, public array $avvisi) {}

    public function handle(Notifiche $notifiche, Posta $posta, Telegram $telegram): void
    {
        $u = User::find($this->utente);
        $p = PreferenzaNotifiche::find($this->utente);
        $titoli = Avviso::whereIn('id', $this->avvisi)->where('user_id', $this->utente)->whereNull('letto_il')->orderBy('id')->pluck('titolo');
        if (! $u?->attivo || $titoli->isEmpty() || ! $p?->vuole($this->canale, 'circolare') || ! in_array($this->canale, $notifiche->canaliAttivi(), true)) {
            return;
        }
        $oggetto = $titoli->count() === 1 ? 'Una nuova circolare' : $titoli->count().' nuove circolari';
        $righe = $titoli->take(15)->when($titoli->count() > 15, fn ($t) => $t->push('e altre '.($titoli->count() - 15)))->all();
        $url = Collegamento::verso('circolari.index');
        if ($this->canale === 'telegram') {
            $telegram->manda($p->telegram_chat, $oggetto."\n- ".implode("\n- ", $righe)."\n$url");
        } elseif ($u->email && $u->email_verificata_il) {
            $posta->invia($u->email, new Messaggio($oggetto, $righe, $url));
        }
    }
}
