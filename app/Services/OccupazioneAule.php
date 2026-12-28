<?php

namespace App\Services;

use App\Models\Aula;
use App\Models\Chiusura;
use App\Models\Classe;
use App\Models\Incontro;
use App\Models\OraLezione;
use App\Models\OrarioLezione;
use App\Models\Plesso;
use App\Models\Riunione;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Chi usa un locale in una certa data: lezioni, attività extrascolastiche e riunioni. */
class OccupazioneAule
{
    /** @return Collection<int, string> descrizione di ogni impegno che si sovrappone all'orario indicato */
    public function impegni(int $aula, mixed $data, string $inizio, string $fine, ?object $escluso = null): Collection
    {
        $giorno = Carbon::parse($data);
        $g = $giorno->format('Y-m-d');
        $impegni = collect();
        if (! $giorno->isSunday() && ! Chiusura::sospesa($giorno) && ($a = anno_corrente()) && $giorno->betweenIncluded($a->inizio, $a->fine)) {
            $ore = OraLezione::where('inizio', '<', $fine)->where('fine', '>', $inizio)->pluck('numero');
            $impegni = OrarioLezione::correnti()->where('aula_id', $aula)->where('giorno', $giorno->dayOfWeekIso)->whereIn('ora', $ore)->with('cattedra.classe')->get()
                ->map(fn ($l) => 'lezione della '.$l->cattedra->classe_gruppo)->unique()->values();
        }
        foreach ($this->fonti() as [$modello, $descrivi, $filtro]) {
            $impegni = $impegni->concat($filtro($modello::query())->where('aula_id', $aula)->where('data', $g)->where('inizio', '<', $fine)->where('fine', '>', $inizio)
                ->when($escluso instanceof $modello && $escluso->exists, fn ($q) => $q->whereKeyNot($escluso->getKey()))->get()->map($descrivi));
        }

        return $impegni->values();
    }

    /** Messaggio se il locale è già al completo, altrimenti null. */
    public function conflitto(?int $aula, mixed $data, string $inizio, string $fine, ?object $escluso = null): ?string
    {
        $locale = $aula ? Aula::find($aula) : null;
        if (! $locale) {
            return null;
        }
        $impegni = $this->impegni($aula, $data, $inizio, $fine, $escluso);

        return $impegni->count() >= $locale->classi_insieme ? "{$locale->nome} il ".Carbon::parse($data)->format('d/m/Y')." dalle $inizio alle $fine è occupata: ".$impegni->join(', ').'.' : null;
    }

    /** Prossimi impegni del locale fuori dall'orario delle lezioni. */
    public function prossimi(int $aula): Collection
    {
        return collect($this->fonti())->flatMap(fn ($f) => $f[2]($f[0]::query())->where('aula_id', $aula)->where('data', '>=', today()->format('Y-m-d'))->orderBy('data')->limit(20)->get()
            ->map(fn ($x) => ['data' => $x->data, 'inizio' => $x->inizio, 'fine' => $x->fine, 'cosa' => $f[1]($x)]))
            ->sortBy(fn ($x) => $x['data']->format('Y-m-d').$x['inizio'])->take(20)->values();
    }

    /** Aule del plesso senza lezioni a quell'ora della settimana e con abbastanza posti. @return Collection<int, string> */
    public function libere(Classe $classe, int $giorno, int $ora, int $alunni): Collection
    {
        $piene = OrarioLezione::correnti()->where(['giorno' => $giorno, 'ora' => $ora])->with('cattedra.classe')->get()->map(fn ($l) => $l->aula_id ?? $l->cattedra->classe->aula_id)->push($classe->aula_id)->all();

        return Aula::where('attiva', true)->where('tipo', 'aula')->whereNotIn('id', array_filter($piene))->where(fn ($q) => $q->whereNull('posti')->orWhere('posti', '>=', $alunni))->orderBy('nome')->get()
            ->filter(fn ($a) => Plesso::vicini($a->sede, $classe->sede))->pluck('nome')->values();
    }

    private function fonti(): array
    {
        return [
            [Incontro::class, fn ($i) => 'attività '.$i->attivita->titolo, fn ($q) => $q],
            [Riunione::class, fn ($r) => 'riunione '.$r->titolo, fn ($q) => $q->where('stato', '!=', 'annullata')],
        ];
    }
}
