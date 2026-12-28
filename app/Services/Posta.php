<?php

namespace App\Services;

use App\Models\Impostazione;
use App\Support\Segreti;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Le due caselle della scuola: ordinaria (peo) e certificata (pec), configurate insieme in Impostazioni, Posta elettronica.
 * Gli avvisi e le altre comunicazioni del registro possono avere un indirizzo proprio (registro); altrimenti usano la posta ordinaria.
 * L'invio ordinario, se manca il server, usa quello del file .env.
 */
class Posta
{
    public const CASELLE = ['peo' => 'Posta ordinaria (PEO)', 'pec' => 'Posta certificata (PEC)'];

    public const PROTEZIONI = ['starttls' => 'STARTTLS (porta 587)', 'ssl' => 'SSL/TLS (porta 465)', 'nessuna' => 'Nessuna (solo server interni)'];

    /** Nome dell'impostazione del server in uscita. */
    public static function chiave(string $casella, string $campo): string
    {
        return (['pec' => 'pec_', 'registro' => 'registro_posta_'][$casella] ?? 'posta_').$campo;
    }

    /** Vero se le comunicazioni del registro hanno un indirizzo proprio. */
    public static function separata(): bool
    {
        return impostazione('registro_posta_attiva') === '1';
    }

    /** Le comunicazioni del registro, che sono il caso abituale, partono dall'indirizzo riservato o dalla posta ordinaria. */
    public function attiva(string $casella = 'registro'): bool
    {
        if ($casella === 'registro') {
            return self::separata() || $this->attiva('peo');
        }

        return (bool) impostazione(self::chiave($casella, 'host')) || ($casella === 'peo' && config('mail.default') !== 'log');
    }

    public function invia(string $indirizzo, Mailable $messaggio, string $casella = 'registro', bool $ripiego = true): void
    {
        if ($casella === 'registro' && ! self::separata()) {
            $casella = 'peo';
        }
        if ($casella === 'registro' && PostaRegistro::modo() === 'google') {
            $this->conGoogle($indirizzo, $messaggio, $ripiego);

            return;
        }
        $nome = impostazione('istituto_nome', config('app.name'));
        $v = fn (string $campo, ?string $altrimenti = null) => impostazione(self::chiave($casella, $campo), $altrimenti);
        if (! $v('host')) {
            abort_if($casella === 'pec', 422, 'L\'invio con la PEC non è configurato.');
            Mail::to($indirizzo)->send($messaggio->from(config('mail.from.address'), $nome));

            return;
        }
        $protezione = $v('protezione', 'starttls');
        config(["mail.mailers.registro_$casella" => [
            'transport' => 'smtp', 'scheme' => $protezione === 'ssl' ? 'smtps' : 'smtp', 'host' => $v('host'), 'port' => (int) $v('porta', '587'),
            'username' => $v('utente'), 'password' => Segreti::leggi(self::chiave($casella, 'password')), 'timeout' => 15, 'require_tls' => $protezione === 'starttls', 'auto_tls' => $protezione !== 'nessuna',
        ]]);
        Mail::purge("registro_$casella"); // Le impostazioni possono cambiare mentre la coda è attiva.
        Mail::mailer("registro_$casella")->to($indirizzo)->send($messaggio->from($v('mittente'), $nome));
    }

    private function conGoogle(string $indirizzo, Mailable $messaggio, bool $ripiego): void
    {
        $da = (string) impostazione('registro_posta_google');
        config(['mail.mailers.registro_google' => ['transport' => 'gmail_registro', 'indirizzo' => $da]]);
        Mail::purge('registro_google');
        try {
            Mail::mailer('registro_google')->to($indirizzo)->send((clone $messaggio)->from($da, impostazione('istituto_nome', config('app.name'))));
        } catch (TransportExceptionInterface|RuntimeException $e) {
            // Google può impiegare qualche minuto ad attivare un indirizzo nuovo: solo fino al primo invio riuscito si usa la posta ordinaria.
            if (! $ripiego || impostazione('registro_posta_google_pronta') === '1' || ! $this->attiva('peo')) {
                throw $e;
            }
            $this->invia($indirizzo, $messaggio, 'peo');

            return;
        }
        if (impostazione('registro_posta_google_pronta') !== '1') {
            Impostazione::scrivi('registro_posta_google_pronta', '1');
        }
    }
}
