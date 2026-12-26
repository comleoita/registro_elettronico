<?php

namespace App\Console\Commands;

use App\Models\Protocollo\Attesa;
use App\Models\Protocollo\Registrazione;
use App\Services\CasellaProtocollo;
use App\Services\Notifiche;
use App\Services\RegistroProtocollo;
use Illuminate\Console\Command;

class Protocollo extends Command
{
    protected $signature = 'registro:protocollo {--posta : Legge solo la casella dei documenti da protocollare}';

    protected $description = 'Genera i registri giornalieri di protocollo, avvisa delle scadenze e legge la casella collegata';

    public function handle(RegistroProtocollo $registro, CasellaProtocollo $casella, Notifiche $notifiche): int
    {
        if ($this->option('posta')) {
            $this->line('Messaggi da protocollare: '.$casella->leggi().'.');

            return self::SUCCESS;
        }
        $n = rescue(fn () => $registro->genera(), 0);
        // Un lavoro perso dalla coda torna visibile tra i documenti da protocollare.
        Attesa::where('stato', 'in_coda')->where('updated_at', '<', now()->subHour())->update(['stato' => 'attesa', 'errore' => 'Il protocollo automatico non è partito.']);
        foreach (Registrazione::valide()->whereNull('risposta_il')->where('rispondere_entro', today()->addDay()->format('Y-m-d'))->with('assegnazioni')->get() as $r) {
            $notifiche->invia($r->assegnazioni->whereNull('tolta_il')->whereNull('conclusa_il')->pluck('user_id')->filter(), 'protocollo', 'Risposta in scadenza domani', "Protocollo {$r->numero_completo}", route('protocollo.show', $r));
        }
        $this->line("Registri giornalieri generati: $n.");

        return self::SUCCESS;
    }
}
