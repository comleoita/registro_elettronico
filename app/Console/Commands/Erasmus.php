<?php

namespace App\Console\Commands;

use App\Models\Erasmus\Mobilita;
use App\Models\Erasmus\Scadenza;
use App\Services\Notifiche;
use Illuminate\Console\Command;

class Erasmus extends Command
{
    protected $signature = 'registro:erasmus';

    protected $description = 'Ricorda le scadenze dei progetti Erasmus ed eTwinning e le mobilità da concludere';

    public function handle(Notifiche $notifiche): int
    {
        if (! modulo('erasmus')) {
            return self::SUCCESS;
        }
        $n = 0;
        foreach (Scadenza::aperte()->with('progetto')->whereNotNull('scade_il')->where('scade_il', '<=', today()->addDays(Scadenza::PREAVVISO)->format('Y-m-d'))->get() as $s) {
            if ($s->avvisata === $s->stato || $s->avvisata === 'scaduta' || in_array($s->progetto->stato, ['concluso', 'respinto'], true)) {
                continue;
            }
            $notifiche->invia($s->responsabile_id ? [$s->responsabile_id] : $s->progetto->daAvvisare(), 'erasmus', $s->stato === 'scaduta' ? 'Scadenza passata' : 'Scadenza vicina', "{$s->progetto->titolo}: {$s->titolo}, {$s->scade_il->format('d/m/Y')}.", route('erasmus.progetti.show', $s->progetto_id));
            $s->update(['avvisata' => $s->stato]);
            $n++;
        }
        // Il giorno dopo il rientro si chiede di concludere e raccogliere i documenti.
        foreach (Mobilita::with('progetto')->where('stato', 'confermata')->where('rientro', today()->subDay()->format('Y-m-d'))->get() as $m) {
            $notifiche->invia($m->progetto->daAvvisare(), 'erasmus', 'Mobilità da concludere', "{$m->titolo}: segna chi ha partecipato e raccogli attestati e biglietti.", route('erasmus.mobilita.show', $m));
            $n++;
        }
        $this->info("$n avvisi inviati.");

        return self::SUCCESS;
    }
}
