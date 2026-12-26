<?php

namespace App\Services;

use App\Models\Impostazione;
use App\Support\ClienteImap;
use App\Support\Segreti;
use Throwable;

/** Casella PEC o email da cui arrivano i documenti da protocollare: spenta finché non si inseriscono i dati di accesso. */
class CasellaProtocollo
{
    public function attiva(): bool
    {
        return impostazione('protocollo_imap_attiva', '0') === '1' && impostazione('protocollo_imap_host') && impostazione('protocollo_imap_utente') && Segreti::leggi('protocollo_imap_password');
    }

    private function connetti(): ClienteImap
    {
        return new ClienteImap((string) impostazione('protocollo_imap_host'), (int) impostazione('protocollo_imap_porta', '993'), (string) impostazione('protocollo_imap_utente'), (string) Segreti::leggi('protocollo_imap_password'), impostazione('protocollo_imap_protezione', 'ssl') === 'ssl');
    }

    /** Prova l'accesso senza scaricare nulla. */
    public function prova(): void
    {
        $c = $this->connetti();
        $c->apri(impostazione('protocollo_imap_cartella') ?: 'INBOX');
        $c->chiudi();
    }

    /** Alla prima lettura parte dai messaggi che arrivano da quel momento: la posta vecchia non si importa da sola. */
    public function leggi(): int
    {
        if (! $this->attiva()) {
            return 0;
        }
        try {
            $c = $this->connetti();
            $validita = $c->apri(impostazione('protocollo_imap_cartella') ?: 'INBOX');
            [$prima, $ultimo] = [...explode(':', (string) impostazione('protocollo_imap_ultimo', ':')), ''];
            if ($prima !== $validita) {
                $ultimo = max([0, ...$c->dopo(0)]);
                Impostazione::scrivi('protocollo_imap_ultimo', "$validita:$ultimo");
            }
            $n = 0;
            foreach (array_slice($c->dopo((int) $ultimo), 0, 50) as $uid) {
                app(PostaProtocollo::class)->messaggio($c->messaggio($uid));
                Impostazione::scrivi('protocollo_imap_ultimo', "$validita:$uid");
                $n++;
            }
            $c->chiudi();
            Impostazione::scrivi('protocollo_imap_errore', null);
            Impostazione::scrivi('protocollo_imap_letta', now()->format('Y-m-d H:i:s'));

            return $n;
        } catch (Throwable $e) {
            report($e);
            Impostazione::scrivi('protocollo_imap_errore', mb_substr($e->getMessage(), 0, 250));

            return 0;
        }
    }
}
