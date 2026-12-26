<?php

namespace App\Services;

use App\Mail\Messaggio;
use App\Support\Segreti;
use Illuminate\Support\Facades\Mail;

/** Invio delle email con il server indicato in Impostazioni o, in mancanza, con quello del file .env. */
class Posta
{
    public const PROTEZIONI = ['starttls' => 'STARTTLS (porta 587)', 'ssl' => 'SSL/TLS (porta 465)', 'nessuna' => 'Nessuna (solo server interni)'];

    public function attiva(): bool
    {
        return (bool) impostazione('posta_host') || config('mail.default') !== 'log';
    }

    public function invia(string $indirizzo, Messaggio $messaggio): void
    {
        $nome = impostazione('istituto_nome', config('app.name'));
        if (! impostazione('posta_host')) {
            Mail::to($indirizzo)->send($messaggio->from(config('mail.from.address'), $nome));

            return;
        }
        $protezione = impostazione('posta_protezione', 'starttls');
        config(['mail.mailers.registro' => [
            'transport' => 'smtp', 'scheme' => $protezione === 'ssl' ? 'smtps' : 'smtp', 'host' => impostazione('posta_host'), 'port' => (int) impostazione('posta_porta', '587'),
            'username' => impostazione('posta_utente'), 'password' => Segreti::leggi('posta_password'), 'timeout' => 15, 'require_tls' => $protezione === 'starttls', 'auto_tls' => $protezione !== 'nessuna',
        ]]);
        Mail::purge('registro'); // Le impostazioni possono cambiare mentre la coda è attiva.
        Mail::mailer('registro')->to($indirizzo)->send($messaggio->from(impostazione('posta_mittente'), $nome));
    }
}
