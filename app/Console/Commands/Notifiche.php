<?php

namespace App\Console\Commands;

use App\Models\Avviso;
use App\Models\CodiceMonouso;
use App\Services\AvvisiAgenda;
use App\Services\Notifiche as Servizio;
use App\Services\Telegram;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class Notifiche extends Command
{
    protected $signature = 'registro:notifiche {--pulizia : Elimina avvisi vecchi e codici scaduti}';

    protected $description = 'Prepara gli avvisi in attesa: agenda, riepilogo delle circolari e messaggi al bot';

    public function handle(AvvisiAgenda $agenda, Servizio $notifiche, Telegram $telegram): int
    {
        Cache::forever('notifiche_ultima_esecuzione', now()->toIso8601String());
        if ($this->option('pulizia')) {
            Avviso::where('created_at', '<', now()->subYear())->orWhere('letto_il', '<', now()->subDays(90))->delete();
            Avviso::scaduti();
            CodiceMonouso::where('scade_il', '<', now()->subDay())->delete();

            return self::SUCCESS;
        }
        // Un problema in un passaggio non ferma gli altri.
        $n = rescue(fn () => $agenda->invia(), 0);
        $r = rescue(fn () => $notifiche->riepilogo(), 0);
        $t = rescue(fn () => $telegram->leggi(), 0);
        $this->line("Avvisi dell'agenda: $n. Riepiloghi: $r. Messaggi al bot: $t.");

        return self::SUCCESS;
    }
}
