<?php

namespace App\Services;

use App\Models\CodiceMonouso;
use App\Models\Impostazione;
use App\Models\PreferenzaNotifiche;
use App\Models\User;
use App\Support\Collegamento;
use App\Support\Segreti;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Bot Telegram della scuola. Riceve solo due comandi: "/start codice" per collegare un utente e "/stop" per scollegarlo.
 * Il token fa parte dell'indirizzo delle richieste, quindi gli errori non riportano mai l'eccezione originale.
 */
class Telegram
{
    public const FORMATO_TOKEN = '/^\d{5,20}:[A-Za-z0-9_-]{30,100}$/';

    public const MODI = ['lettura' => 'Lettura ogni minuto (va bene anche in rete interna)', 'webhook' => 'Immediata (il registro deve essere raggiungibile da Internet in HTTPS)'];

    public function attivo(): bool
    {
        return impostazione('telegram_bot') && Segreti::leggi('telegram_token');
    }

    public function chiama(string $metodo, array $dati = [], ?string $token = null): mixed
    {
        $token ??= (string) Segreti::leggi('telegram_token');
        if (! preg_match(self::FORMATO_TOKEN, $token)) {
            throw new RuntimeException('Token di Telegram mancante o non valido.');
        }
        try {
            $r = Http::timeout(15)->connectTimeout(5)->withoutRedirecting()->asJson()->post("https://api.telegram.org/bot$token/$metodo", (object) $dati);
        } catch (ConnectionException) {
            throw new RuntimeException('Telegram non è raggiungibile.');
        }
        if (! $r->json('ok')) {
            throw new RuntimeException('Telegram ha risposto: '.Str::limit((string) $r->json('description', 'errore '.$r->status()), 150), $r->status());
        }

        return $r->json('result');
    }

    public function manda(string $chat, string $testo): void
    {
        try {
            $this->chiama('sendMessage', ['chat_id' => $chat, 'text' => Str::limit($testo, 3900), 'link_preview_options' => ['is_disabled' => true]]);
        } catch (RuntimeException $e) {
            if ($e->getCode() !== 403) {
                throw $e;
            }
            $this->scollega($chat); // L'utente ha bloccato il bot.
        }
    }

    private function scollega(string $chat): int
    {
        return PreferenzaNotifiche::where('telegram_chat', $chat)->update(['telegram_chat' => null]);
    }

    /** Attiva la modalità scelta; restituisce il nome del bot. */
    public function configura(string $token, string $modo): string
    {
        $bot = (string) data_get($this->chiama('getMe', [], $token), 'username');
        if ($modo === 'webhook') {
            $segreto = Str::random(48);
            $this->chiama('setWebhook', ['url' => Collegamento::verso('telegram.webhook'), 'secret_token' => $segreto, 'allowed_updates' => ['message']], $token);
            Segreti::scrivi('telegram_segreto', $segreto);
        } else {
            $this->chiama('deleteWebhook', [], $token);
            Segreti::scrivi('telegram_segreto', null);
        }

        return $bot;
    }

    /** Lettura periodica dei messaggi, in alternativa al webhook. */
    public function leggi(): int
    {
        if (! $this->attivo() || impostazione('telegram_modo', 'lettura') !== 'lettura') {
            return 0;
        }
        $messaggi = $this->chiama('getUpdates', ['offset' => (int) impostazione('telegram_offset', '0'), 'allowed_updates' => ['message']]);
        foreach ($messaggi as $m) {
            Impostazione::scrivi('telegram_offset', (string) ($m['update_id'] + 1));
            rescue(fn () => $this->ricevi($m));
        }

        return count($messaggi);
    }

    public function ricevi(array $aggiornamento): void
    {
        $chat = data_get($aggiornamento, 'message.chat.id');
        $testo = data_get($aggiornamento, 'message.text');
        // Solo conversazioni private: in un gruppo gli avvisi sarebbero letti da altri.
        if (! is_int($chat) || ! is_string($testo) || data_get($aggiornamento, 'message.chat.type') !== 'private') {
            return;
        }
        if (preg_match('#^/start ([a-f0-9]{48})$#', trim($testo), $m)) {
            $codice = CodiceMonouso::trova('telegram', $m[1]);
            if ($codice?->user->attivo && $codice->consuma()) {
                $this->collega($codice->user, (string) $chat);
                $this->manda((string) $chat, 'Collegamento riuscito: riceverai qui gli avvisi scelti nel tuo profilo. Per interrompere scrivi /stop.');
            } else {
                $this->manda((string) $chat, 'Il codice non è valido o è scaduto: creane uno nuovo dal tuo profilo nel registro.');
            }
        } elseif (trim($testo) === '/stop') {
            $this->manda((string) $chat, $this->scollega((string) $chat) ? 'Avvisi interrotti. Puoi riattivarli dal tuo profilo nel registro.' : 'Questa conversazione non è collegata al registro.');
        } else {
            $this->manda((string) $chat, 'Per ricevere gli avvisi apri il tuo profilo nel registro elettronico e scegli "Collega Telegram".');
        }
    }

    private function collega(User $u, string $chat): void
    {
        $p = PreferenzaNotifiche::firstOrNew(['user_id' => $u->id]);
        // Al primo collegamento si attivano tutti gli avvisi, poi l'utente può sceglierli.
        $p->fill(['telegram_chat' => $chat, 'telegram' => $p->telegram ?: array_keys(Notifiche::scelte($u))])->save();
    }
}
