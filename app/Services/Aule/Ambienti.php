<?php

namespace App\Services\Aule;

use App\Models\Aule\Ambiente;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Plesso;
use Illuminate\Support\Collection;

/** Didattica per ambienti di apprendimento (DADA): aule dedicate alle materie, per tutta la scuola o solo per alcune classi. */
class Ambienti
{
    private Collection $tutti;

    public function __construct()
    {
        $this->tutti = self::attivi() ? Ambiente::whereHas('aula', fn ($q) => $q->where('attiva', true))->with(['aula', 'materia'])->orderBy('id')->get() : collect();
    }

    /** Senza il modulo orario le aule per materia non servono: gli spostamenti li decide l'orario. */
    public static function attivi(): bool
    {
        return modulo('aule') && modulo('orario') && impostazione('dada_attiva') === '1';
    }

    /** Se le aule della materia sono piene la lezione si fa nell'aula della classe? */
    public static function ripiego(): bool
    {
        return impostazione('dada_ripiego', '1') === '1';
    }

    public function vuoti(): bool
    {
        return $this->tutti->isEmpty();
    }

    /** Aule dedicate alla materia per una classe, nel suo plesso. @return list<int> */
    public function per(int $materia, Classe $c): array
    {
        return $this->tutti->filter(fn ($a) => $a->materia_id === $materia && Plesso::vicini($a->aula->sede, $c->sede) && Selezione::comprende($a->chi, $c))->pluck('aula_id')->all();
    }

    /** @return list<int> aule dedicate, che non possono essere anche l'aula fissa di una classe */
    public function aule(): array
    {
        return $this->tutti->pluck('aula_id')->unique()->values()->all();
    }

    /** Materie di ogni aula. @return Collection<int, string> */
    public function materie(): Collection
    {
        return $this->tutti->groupBy('aula_id')->map(fn ($g) => $g->pluck('materia.nome')->join(', '));
    }

    /**
     * Classi che passano tutte le ore nelle aule per materia: non serve un'aula fissa.
     *
     * @param  Collection<int, Classe>  $classi
     * @return list<int>
     */
    public function senzaAulaFissa(Collection $classi): array
    {
        if ($this->vuoti() || self::ripiego()) {
            return [];
        }
        $cattedre = Cattedra::whereIn('classe_id', $classi->pluck('id'))->where('tipo', 'titolare')->where(fn ($q) => $q->whereNull('al')->orWhere('al', '>=', today()->format('Y-m-d')))->with('materia')->get()
            ->reject(fn ($c) => in_array($c->materia->tipo, ['civica', 'sostegno'], true))->groupBy('classe_id');

        return $classi->filter(fn ($c) => isset($cattedre[$c->id]) && $cattedre[$c->id]->every(fn ($k) => $this->per($k->materia_id, $c)))->pluck('id')->values()->all();
    }
}
