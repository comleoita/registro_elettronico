<?php

namespace App\Jobs;

use App\Models\Protocollo\Invio;
use App\Services\PostaProtocollata;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Spedisce un'email protocollata; un errore resta scritto accanto al destinatario. */
class InviaPosta implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public Invio $invio) {}

    public function handle(PostaProtocollata $posta): void
    {
        $posta->spedisci($this->invio);
    }
}
