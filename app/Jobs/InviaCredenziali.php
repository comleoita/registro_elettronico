<?php

namespace App\Jobs;

use App\Models\ConsegnaCredenziali;
use App\Services\LettereCredenziali;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/** Una lettera con le credenziali per email. Nella coda c'è solo il numero della consegna, mai la password. */
class InviaCredenziali implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var int[] */
    public array $backoff = [300, 1800];

    public function __construct(public int $consegna) {}

    public function handle(LettereCredenziali $lettere): void
    {
        if ($c = ConsegnaCredenziali::with('user')->find($this->consegna)) {
            $lettere->consegna($c);
        }
    }

    public function failed(?Throwable $x): void
    {
        ConsegnaCredenziali::whereKey($this->consegna)->where('stato', 'in_coda')->update(['stato' => 'errore', 'errore' => Str::limit((string) $x?->getMessage(), 200)]);
    }
}
