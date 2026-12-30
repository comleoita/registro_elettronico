<?php

namespace App\Jobs;

use App\Mail\Messaggio;
use App\Models\Avviso;
use App\Models\PreferenzaNotifiche;
use App\Services\Notifiche;
use App\Services\Posta;
use App\Services\Sms;
use App\Services\Telegram;
use App\Support\Collegamento;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Un avviso su un canale esterno. Le preferenze si ricontrollano al momento dell'invio. */
class InviaAvviso implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var int[] */
    public array $backoff = [60, 300, 1800];

    public function __construct(public int $avviso, public string $canale) {}

    public function handle(Notifiche $notifiche, Posta $posta, Telegram $telegram, Sms $sms): void
    {
        $a = Avviso::with('user')->find($this->avviso);
        $sicurezza = $a?->evento === 'accesso';
        if (! $a?->user?->attivo || ! in_array($this->canale, $notifiche->canaliAttivi(), true) || ($a->letto_il && ! $sicurezza)) {
            return;
        }
        $p = PreferenzaNotifiche::find($a->user_id);
        if (! $sicurezza && ! $p?->vuole($this->canale, $a->evento)) {
            return;
        }
        $titolo = Notifiche::titoloEsterno($a);
        $url = Collegamento::verso('avvisi.apri', $a);
        if ($this->canale === 'telegram') {
            $telegram->manda($p->telegram_chat, "$titolo\n$url");
        } elseif ($this->canale === 'sms') {
            if ($numero = Sms::numero($a->user)) {
                $sms->manda($numero, mb_substr((string) impostazione('istituto_nome', 'Scuola'), 0, 60).": $titolo. $url");
            }
        } elseif ($a->user->email && $a->user->email_verificata_il) {
            $posta->invia($a->user->email, $sicurezza
                ? new Messaggio($titolo, ['Se non sei stato tu, cambia subito la password e avvisa la segreteria.'], $url, motivo: 'Gli avvisi di sicurezza si inviano sempre.')
                : new Messaggio($titolo, ['C\'è una novità per te nel registro elettronico.'], $url));
        }
    }
}
