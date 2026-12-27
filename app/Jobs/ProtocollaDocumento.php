<?php

namespace App\Jobs;

use App\Models\Protocollo\Attesa;
use App\Services\Protocollo;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Protocollo automatico dalla coda, per i documenti che nascono molti insieme (per esempio le pagelle). */
class ProtocollaDocumento implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $attesa)
    {
        $this->afterCommit();
    }

    public function handle(Protocollo $protocollo): void
    {
        if (($a = Attesa::find($this->attesa)) && $a->stato === 'in_coda') {
            modulo('protocollo') ? $protocollo->tenta($a) : $a->update(['stato' => 'attesa']);
        }
    }
}
