<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Una materia del quadro orario: ore settimanali per anno ("4", "2-3", "0" se assente, "?" se non fissate) e classi di concorso. */
class QuadroOrario extends Model
{
    protected $table = 'quadri_orari';

    protected $guarded = ['id'];

    public $timestamps = false;

    public function ore(int $anno): string
    {
        return (string) $this->{"ore$anno"};
    }

    public function prevista(int $anno): bool
    {
        return ! in_array($this->ore($anno), ['0', ''], true);
    }

    /** Ore da proporre nell'assegnazione: il minimo dell'intervallo, almeno una. */
    public function oreProposte(int $anno): int
    {
        return max(1, (int) $this->ore($anno));
    }

    public function codici(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->classi_concorso))));
    }
}
