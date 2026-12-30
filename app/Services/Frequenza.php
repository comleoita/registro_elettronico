<?php

namespace App\Services;

use App\Models\Alunno;
use App\Models\Classe;
use App\Models\EventoPresenza;
use App\Models\Iscrizione;
use App\Models\Lezione;
use App\Models\OrarioLezione;
use App\Models\PeriodoEstero;
use App\Models\PresenzaOra;
use App\Models\VariazioneOrario;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Calcolo delle ore di assenza e della validità dell'anno scolastico (art. 14, c. 7, D.P.R. 122/2009). */
class Frequenza
{
    /** Ore di lezione previste per giorno della settimana (1-6). */
    public function orePerGiorno(Classe $classe): array
    {
        $ore = OrarioLezione::whereHas('cattedra', fn ($q) => $q->where('classe_id', $classe->id))
            ->select('giorno', 'ora')->distinct()->get()->groupBy('giorno')->map->count();
        $medie = (int) round($classe->ore_settimanali / 5);

        return collect(range(1, 7))->mapWithKeys(fn ($g) => [$g => $ore[$g] ?? $medie])->all();
    }

    /** @return array<int, array<int, Collection>> cattedre in orario per giorno e ora, senza il sostegno */
    private function orario(Classe $classe): array
    {
        return OrarioLezione::with('cattedra.materia')->whereHas('cattedra', fn ($q) => $q->where('classe_id', $classe->id))->get()
            ->reject(fn ($o) => $o->cattedra->sostegno())->groupBy(['giorno', 'ora'])->map(fn ($g) => $g->map->pluck('cattedra')->all())->all();
    }

    /**
     * Ore che ogni alunno deve frequentare in ciascun giorno, escluse quelle in cui è fuori da scuola per scelta.
     * Senza gruppi e per chi resta a scuola durante religione sono le ore della classe.
     *
     * @return array<int, array{ore: array<int, int[]>, fuori: array<int, int[]>}> per alunno
     */
    public function orarioPersonale(Classe $classe, Collection $alunni): array
    {
        $perGiorno = $this->orePerGiorno($classe);
        $comuni = array_map(fn ($n) => $n > 0 ? range(1, $n) : [], $perGiorno);
        $orario = $classe->articolata() || $alunni->contains(fn ($a) => $a->esceDaReligione()) ? $this->orario($classe) : [];

        return $alunni->mapWithKeys(function ($a) use ($classe, $comuni, $orario) {
            $ore = $comuni;
            $gruppo = $classe->gruppoDi($a);
            if ($gruppo) {
                foreach ($ore as $g => $x) {
                    $n = (int) round($classe->orePer($a) / 5);
                    $ore[$g] = isset($orario[$g])
                        ? array_keys(array_filter($orario[$g], fn ($c) => $c->contains(fn ($k) => in_array($k->gruppo_id, [null, $gruppo->id], true))))
                        : ($n > 0 ? range(1, $n) : []);
                    sort($ore[$g]);
                }
            }
            $fuori = [];
            if ($a->esceDaReligione()) {
                foreach ($ore as $g => $x) {
                    $religione = fn ($o) => isset($orario[$g][$o]) && $orario[$g][$o]->contains(fn ($c) => (bool) $c->materia->oraDiReligione());
                    while ($x && $religione($x[0])) {
                        $fuori[$g][] = array_shift($x);
                    }
                    while ($x && $religione(end($x))) {
                        $fuori[$g][] = array_pop($x);
                    }
                    $ore[$g] = $x;
                }
            }

            return [$a->id => ['ore' => $ore, 'fuori' => $fuori]];
        })->all();
    }

    /** Vero se l'evento fa perdere la lezione dell'ora indicata. */
    public static function perde(EventoPresenza $e, int $ora): bool
    {
        return match ($e->tipo) {
            'assenza' => true,
            'ritardo' => $ora < (int) $e->ora,
            'uscita' => $ora > (int) $e->ora,
            default => false,
        };
    }

    /** Stato in un'ora: vale quello segnato per la singola ora, altrimenti quello che risulta dalla giornata. */
    public static function stato(Collection $eventiGiorno, int $ora, ?string $singola = null): string
    {
        return $singola ?? match (true) {
            $eventiGiorno->contains(fn ($e) => self::perde($e, $ora)) => 'assente',
            $eventiGiorno->contains('tipo', 'gita') => 'gita',
            default => 'presente',
        };
    }

    /** Ore perse da un singolo alunno nella giornata, senza contare due volte eventi sovrapposti; con $deroga si tolgono quelle in deroga. */
    private function orePerse(Collection $eventiGiorno, array $ore, Collection $singole, bool $deroga = false): int
    {
        return collect($ore)->filter(fn ($o) => self::stato($eventiGiorno, $o, $singole[$o] ?? null) === 'assente'
            && ! ($deroga && $eventiGiorno->contains(fn ($e) => self::perde($e, $o)) && ! $eventiGiorno->contains(fn ($e) => ! $e->deroga && self::perde($e, $o))))->count();
    }

    /** Lo studio all'estero vale come frequenza: ciò che risulta segnato in quei giorni non conta. */
    private function senzaEstero(Collection $righe, Collection $alunni): Collection
    {
        $periodi = PeriodoEstero::di($alunni);

        return $periodi->isEmpty() ? $righe->toBase() : $righe->toBase()->reject(fn ($x) => ($periodi[$x->alunno_id] ?? collect())->contains(fn ($p) => $p->comprende($x->data)));
    }

    /** @return Collection<int, array> riepilogo per alunno_id */
    public function riepilogo(Classe $classe, Collection $alunni): Collection
    {
        // Chi ha cambiato classe durante l'anno porta con sé le assenze: ogni giorno vale con l'orario della classe di allora.
        $ids = $alunni->pluck('id');
        $eventi = $this->senzaEstero(EventoPresenza::whereIn('classe_id', $classe->dellAnno())->whereIn('alunno_id', $ids)->get(), $ids)->groupBy('alunno_id');
        $singole = $this->senzaEstero(PresenzaOra::whereIn('classe_id', $classe->dellAnno())->whereIn('alunno_id', $ids)->get(), $ids)->groupBy('alunno_id');
        $personale = $this->orarioPersonale($classe, $alunni);
        $orari = [$classe->id => $personale];
        $tolte = [$classe->id => VariazioneOrario::oreTolte($classe->id)];
        foreach (Classe::findMany($eventi->flatten(1)->concat($singole->flatten(1))->pluck('classe_id')->unique()->reject(fn ($id) => $id === $classe->id)) as $altra) {
            $orari[$altra->id] = $this->orarioPersonale($altra, $alunni);
            $tolte[$altra->id] = VariazioneOrario::oreTolte($altra->id);
        }

        return $alunni->mapWithKeys(function ($a) use ($eventi, $personale, $orari, $classe, $singole, $tolte) {
            // L'orario annuale è quello personalizzato: del gruppo e senza le ore in cui l'alunno non è tenuto a esserci.
            $monte = max(1, ($classe->orePer($a) - array_sum(array_map('count', $personale[$a->id]['fuori']))) * 33);
            $e = $eventi[$a->id] ?? collect();
            $perGiorno = $e->groupBy(fn ($x) => $x->data->format('Y-m-d'));
            $sue = $singole[$a->id] ?? collect();
            $dove = $sue->concat($e)->mapWithKeys(fn ($x) => [$x->data->format('Y-m-d') => $x->classe_id]);
            $oreSingole = $sue->groupBy(fn ($x) => $x->data->format('Y-m-d'))->map->pluck('stato', 'ora');
            $ore = fn (bool $deroga) => $perGiorno->keys()->merge($oreSingole->keys())->unique()
                ->sum(fn ($d) => $this->orePerse($perGiorno[$d] ?? collect(), array_diff($orari[$dove[$d]][$a->id]['ore'][Carbon::parse($d)->dayOfWeekIso], $tolte[$dove[$d]][$d] ?? []), $oreSingole[$d] ?? collect(), $deroga));
            $totali = $ore(false);
            $senzaDeroga = $ore(true);

            return [$a->id => [
                'assenze' => $e->where('tipo', 'assenza')->count(),
                'ritardi' => $e->where('tipo', 'ritardo')->count(),
                'brevi' => $e->where('tipo', 'breve')->count(),
                'uscite' => $e->where('tipo', 'uscita')->count(),
                'da_giustificare' => $e->whereNull('giustificata_il')->count(),
                'ore' => $totali,
                'ore_conteggiate' => $senzaDeroga,
                'percentuale' => round($senzaDeroga * 100 / $monte, 1),
                'limite' => (int) floor($monte * config('registro.soglia_assenze') / 100),
            ]];
        });
    }

    public function alunno(Alunno $alunno, Classe $classe): array
    {
        return $this->riepilogo($classe, collect([$alunno]))[$alunno->id];
    }

    /** Ore di assenza per alunno in una materia, calcolate sulle lezioni firmate nell'intervallo, anche nella classe di prima per chi l'ha cambiata. */
    public function orePerMateria(Classe $classe, int $materiaId, Carbon $dal, Carbon $al): array
    {
        $ore = $this->oreInClasse($classe, $materiaId, $dal, $al);
        $altrove = Iscrizione::whereIn('alunno_id', $classe->iscrizioni()->whereNull('al')->select('alunno_id'))->where('classe_id', '!=', $classe->id)->whereIn('classe_id', $classe->dellAnno())->get()->groupBy('classe_id');
        foreach (Classe::findMany($altrove->keys()) as $altra) {
            foreach (array_intersect_key($this->oreInClasse($altra, $materiaId, $dal, $al), $altrove[$altra->id]->keyBy('alunno_id')->all()) as $id => $n) {
                $ore[$id] = ($ore[$id] ?? 0) + $n;
            }
        }

        return $ore;
    }

    /** @return array<int, int> ore di assenza per alunno nelle lezioni di una classe */
    private function oreInClasse(Classe $classe, int $materiaId, Carbon $dal, Carbon $al): array
    {
        $giorni = [$dal->format('Y-m-d'), $al->format('Y-m-d')];
        $lezioni = Lezione::where('classe_id', $classe->id)->where('materia_id', $materiaId)->whereBetween('data', $giorni)
            ->where('tipo', '!=', 'sostegno')->with('materia')->get(['data', 'ora', 'gruppo_id', 'materia_id'])->unique(fn ($l) => $l->data->format('Y-m-d').'#'.$l->ora.'#'.$l->gruppo_id);
        $iscritti = $classe->iscrizioni()->pluck('alunno_id');
        $eventi = $this->senzaEstero(EventoPresenza::where('classe_id', $classe->id)->whereBetween('data', $giorni)->get(), $iscritti)
            ->groupBy([fn ($e) => $e->data->format('Y-m-d'), 'alunno_id']);
        $singole = $this->senzaEstero(PresenzaOra::where('classe_id', $classe->id)->whereBetween('data', $giorni)->get(), $iscritti)->groupBy([fn ($x) => $x->data->format('Y-m-d'), 'ora']);
        $alunni = $lezioni->contains(fn ($l) => ! $l->interaClasse()) ? $classe->alunni()->get()->keyBy('id') : collect();
        $ore = [];
        foreach ($lezioni as $l) {
            $g = $l->data->format('Y-m-d');
            $delGiorno = $eventi[$g] ?? collect();
            $dellOra = ($singole[$g][$l->ora] ?? collect())->pluck('stato', 'alunno_id');
            foreach ($delGiorno->keys()->merge($dellOra->keys())->unique() as $alunnoId) {
                if (self::stato($delGiorno[$alunnoId] ?? collect(), $l->ora, $dellOra[$alunnoId] ?? null) === 'assente' && ($l->interaClasse() || (isset($alunni[$alunnoId]) && $l->riguarda($alunni[$alunnoId], $classe)))) {
                    $ore[$alunnoId] = ($ore[$alunnoId] ?? 0) + 1;
                }
            }
        }

        return $ore;
    }
}
