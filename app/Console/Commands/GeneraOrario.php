<?php

namespace App\Console\Commands;

use App\Models\OrarioLezione;
use App\Models\OrarioVersione;
use App\Services\Orario\Generatore;
use App\Services\Orario\Problema;
use Illuminate\Console\Command;

class GeneraOrario extends Command
{
    protected $signature = 'registro:orario {--secondi=300 : Tempo massimo di calcolo} {--bozza= : Numero della bozza da riprendere}';

    protected $description = 'Genera una bozza di orario: utile per le scuole grandi, che richiedono più tempo';

    public function handle(Generatore $generatore): int
    {
        $fisse = OrarioLezione::correnti()->where('bloccata', true)->get();
        foreach ($controlli = (new Problema($fisse))->controlli() as [$tipo, $testo]) {
            $tipo === 'errore' ? $this->error($testo) : $this->warn($testo);
        }
        if (in_array('errore', array_column($controlli, 0), true)) {
            return self::FAILURE;
        }
        $v = $generatore->genera('Bozza del '.now()->format('d/m/Y H:i'), (float) $this->option('secondi'), null, $fisse, $this->option('bozza') ? OrarioVersione::findOrFail($this->option('bozza')) : null);
        $this->info("Bozza {$v->id}: {$v->esito['collocate']} ore collocate, ".count($v->esito['mancanti'])." attività mancanti, {$v->esito['buche']} ore buche.");

        return self::SUCCESS;
    }
}
