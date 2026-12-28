<?php

namespace App\Support;

use App\Services\Google\Directory;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/** Spedisce con Gmail a nome dell'indirizzo del registro, con l'account di servizio di Google Workspace: non serve una password. */
class TrasportoGmail extends AbstractTransport
{
    public const AMBITO = 'https://www.googleapis.com/auth/gmail.send';

    public function __construct(private Directory $google, private string $indirizzo)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $raw = rtrim(strtr(base64_encode($message->toString()), '+/', '-_'), '=');
        try {
            $r = Http::withToken($this->google->gettone($this->indirizzo, [self::AMBITO]))->timeout(30)->withoutRedirecting()->acceptJson()
                ->post('https://gmail.googleapis.com/gmail/v1/users/me/messages/send', ['raw' => $raw]);
        } catch (ConnectionException) {
            throw new TransportException('Google non è raggiungibile.');
        }
        if ($r->status() === 401) {
            $this->google->dimentica($this->indirizzo);
        }
        if (! $r->successful()) {
            throw new TransportException('Google: '.Str::limit((string) ($r->json('error.message') ?: 'errore '.$r->status()), 250));
        }
    }

    public function __toString(): string
    {
        return 'gmail-registro';
    }
}
