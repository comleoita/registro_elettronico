<?php

namespace App\Services;

use App\Support\Segreti;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;

/**
 * Le due caselle della scuola: ordinaria (peo) e certificata (pec), configurate insieme in Impostazioni, Posta elettronica.
 * L'invio ordinario, se manca il server, usa quello del file .env.
 */
class Posta
{
    public const CASELLE = ['peo' => 'Posta ordinaria (PEO)', 'pec' => 'Posta certificata (PEC)'];

    public const PROTEZIONI = ['starttls' => 'STARTTLS (porta 587)', 'ssl' => 'SSL/TLS (porta 465)', 'nessuna' => 'Nessuna (solo server interni)'];

    /** Nome dell'impostazione del server in uscita. */
    public static function chiave(string $casella, string $campo): string
    {
        return ($casella === 'pec' ? 'pec_' : 'posta_').$campo;
    }

    public function attiva(string $casella = 'peo'): bool
    {
        return (bool) impostazione(self::chiave($casella, 'host')) || ($casella === 'peo' && config('mail.default') !== 'log');
    }

    public function invia(string $indirizzo, Mailable $messaggio, string $casella = 'peo'): void
    {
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
}
