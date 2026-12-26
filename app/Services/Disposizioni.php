<?php

namespace App\Services;

use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Contratto;
use App\Models\Disposizione;
use App\Models\Docente;
use App\Models\Indisponibilita;
use App\Models\OraLezione;
use App\Models\OrarioLezione;
use App\Models\Sostituzione;
use App\Services\Orario\Problema;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Quante ore a disposizione ha ogni docente e dove cadono nella settimana. */
class Disposizioni
{
    /** Ore settimanali dovute, se il contratto non ne indica altre. */
    public static function orario(): int
    {
        return (int) impostazione('ore_cattedra', '18');
    }

    /** @return Collection<int, int> ore di lezione per docente, comprese le supplenze lunghe */
    public function lezioni(): Collection
    {
        $cattedre = Cattedra::whereIn('classe_id', Classe::correnti()->reorder()->select('id'))->valideIl()->get()->keyBy('id');
        $ore = $cattedre->groupBy('docente_id')->map->sum('ore_settimanali');
        foreach (Sostituzione::valideIl()->whereIn('cattedra_id', $cattedre->keys())->get() as $s) {
            $ore[$s->supplente_id] = ($ore[$s->supplente_id] ?? 0) + $cattedre[$s->cattedra_id]->ore_settimanali;
        }

        return $ore;
    }

    /** @return Collection<int, int> ore che mancano al completamento dell'orario di servizio */
    public function proposte(Collection $docenti): Collection
    {
        $lezioni = $this->lezioni();
        $contratti = Contratto::valideIl()->whereIn('docente_id', $docenti->pluck('id'))->get()->groupBy('docente_id')->map->sum('ore_settimanali');

        return $docenti->mapWithKeys(fn ($d) => [$d->id => $d->tempo_determinato && ! isset($contratti[$d->id]) ? 0 : max(0, ($d->tempo_determinato ? $contratti[$d->id] : self::orario()) - ($lezioni[$d->id] ?? 0))]);
    }

    /**
     * Porta ogni docente alle sue ore a disposizione: conserva quelle valide, toglie le eccedenti e colloca le mancanti
     * dove ce ne sono meno, preferendo le ore buche e quelle vicine alle lezioni.
     *
     * @return list<string> docenti per cui non c'è stato posto
     */
    public function colloca(): array
    {
        return DB::transaction(function () {
            $giorni = array_map('intval', Problema::regole()['giorni']);
            $ore = OraLezione::orderBy('numero')->pluck('numero')->map(fn ($n) => (int) $n)->all();
            $impegni = $classi = [];
            foreach (OrarioLezione::correnti()->with('cattedra')->get() as $l) {
                $impegni[$l->cattedra->docente_id][$l->giorno][$l->ora] = true;
                $classi["$l->giorno-$l->ora"][$l->cattedra->classe_id] = true;
            }
            $vincoli = Indisponibilita::where('tipo', 'docente')->get()->groupBy('soggetto_id')->map(fn ($v) => $v->mapWithKeys(fn ($i) => ["$i->giorno-$i->ora" => $i->livello]));
            $docenti = Docente::with('disposizioni')->where(fn ($q) => $q->where('ore_disposizione', '>', 0)->orWhereHas('disposizioni'))->orderBy('id')->get();
            $presenti = [];
            foreach ($docenti as $d) {
                $n = $d->attivo ? $d->ore_disposizione : 0;
                foreach ($d->disposizioni as $x) {
                    if ($n > 0 && in_array($x->giorno, $giorni, true) && in_array($x->ora, $ore, true) && ! isset($impegni[$d->id][$x->giorno][$x->ora])) {
                        $presenti["$x->giorno-$x->ora"] = ($presenti["$x->giorno-$x->ora"] ?? 0) + 1;
                        $impegni[$d->id][$x->giorno][$x->ora] = 'D';
                        $n--;
                    } else {
                        $x->delete();
                    }
                }
                $d->setAttribute('mancano', $n);
            }
            $massimo = max([1, ...array_map('count', $classi)]);
            $righe = $senza = [];
            // Prima chi ha meno ore da collocare: ha meno alternative.
            foreach ($docenti->where('mancano', '>', 0)->sortBy('mancano') as $d) {
                $v = $d->vincoli_orario ?? [];
                $max = $v['max_giorno'] ?? Problema::regole()['max_giorno'];
                for ($i = 0; $i < $d->mancano; $i++) {
                    $meglio = null;
                    foreach ($giorni as $g) {
                        $oggi = array_keys($impegni[$d->id][$g] ?? []);
                        $libero = ($v['giorno_libero'] ?? null) == $g;
                        if (count($oggi) >= $max || ($libero && ! empty($v['libero_tassativo']))) {
                            continue;
                        }
                        foreach ($ore as $o) {
                            $livello = $vincoli[$d->id]["$g-$o"] ?? null;
                            if (in_array($o, $oggi, true) || $livello === 'no') {
                                continue;
                            }
                            $bisogno = max(.1, count($classi["$g-$o"] ?? []) / $massimo);
                            $voto = 4 * ($presenti["$g-$o"] ?? 0) / $bisogno + ($livello === 'evita' || $libero ? 30 : 0)
                                + ($oggi === [] ? 12 : ($o > min($oggi) && $o < max($oggi) ? -6 : (in_array($o - 1, $oggi, true) || in_array($o + 1, $oggi, true) ? 0 : 8)));
                            if ($meglio === null || $voto < $meglio[0]) {
                                $meglio = [$voto, $g, $o];
                            }
                        }
                    }
                    if ($meglio === null) {
                        $senza[] = "{$d->nominativo} (".($d->mancano - $i).' h)';
                        break;
                    }
                    [, $g, $o] = $meglio;
                    $impegni[$d->id][$g][$o] = 'D';
                    $presenti["$g-$o"] = ($presenti["$g-$o"] ?? 0) + 1;
                    $righe[] = ['docente_id' => $d->id, 'giorno' => $g, 'ora' => $o];
                }
            }
            foreach (array_chunk($righe, 200) as $parte) {
                Disposizione::insert($parte);
            }

            return $senza;
        });
    }
}
