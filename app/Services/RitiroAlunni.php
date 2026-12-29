<?php

namespace App\Services;

use App\Enums\Ruolo;
use App\Models\Alunno;
use App\Models\Classe;
use App\Models\SupplenzaOraria;
use App\Models\User;
use App\Support\TipoScuola;
use Illuminate\Support\Collection;

/** Chi può ritirare gli alunni all'uscita: genitori, tutori e persone delegate. Riguarda la primaria e il primo grado. */
class RitiroAlunni
{
    public const ORDINI = ['primaria', 'primo_grado'];

    public const MASSIMO = 10;

    public function serve(): bool
    {
        return (bool) array_intersect(self::ORDINI, TipoScuola::presenti());
    }

    public static function riguarda(Alunno $a): bool
    {
        return in_array($a->classe?->ordine, self::ORDINI, true);
    }

    /** Classi di cui l'utente può controllare i ritiri: segreteria, dirigenza e collaboratori tutte, i docenti le proprie e quelle che coprono oggi. */
    public function classi(User $u): Collection
    {
        $classi = Classe::correnti()->whereIn('ordine', self::ORDINI)->get()->toBase();
        if ($u->gestione() || $u->ruolo === Ruolo::Ata) {
            return $classi;
        }
        if (! $u->insegnante()) {
            return collect();
        }
        $sue = $u->cattedreAttive()->pluck('classe_id')->merge(SupplenzaOraria::where('supplente_id', $u->docente->id)->where('data', today()->format('Y-m-d'))->pluck('classe_id'));

        return $classi->filter(fn ($c) => $sue->contains($c->id) || $u->coordina($c))->values();
    }

    /** Figli per cui il genitore può delegare. */
    public function figli(User $u): Collection
    {
        return $u->ruolo === Ruolo::Genitore ? $u->alunniSeguiti()->toBase()->filter(fn ($a) => self::riguarda($a))->values() : collect();
    }

    public function vede(User $u): bool
    {
        return $this->serve() && ($u->famiglia() ? $this->figli($u)->isNotEmpty() : $this->classi($u)->isNotEmpty());
    }

    public function delega(User $u, Alunno $a): bool
    {
        return self::riguarda($a) && ($u->gestione() || $this->figli($u)->contains('id', $a->id));
    }

    /** Genitori e tutori dell'alunno che usano il registro. */
    public function famiglia(Alunno $a): Collection
    {
        return $a->genitori()->with('user')->get()->pluck('user')->filter()->values();
    }
}
