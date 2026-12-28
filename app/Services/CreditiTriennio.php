<?php

namespace App\Services;

use App\Models\Classe;
use App\Models\CreditoPrecedente;
use App\Models\ScrutinioEsito;
use Illuminate\Support\Collection;

/** Credito scolastico del triennio: gli anni già conclusi più quello in corso, su un totale di 40 (art. 15 D.Lgs. 62/2017). */
class CreditiTriennio
{
    public const TOTALE = 40;

    /** Minimo e massimo che la tabella prevede per il terzo e il quarto anno. */
    public const LIMITI = [3 => [7, 12], 4 => [8, 13]];

    public const ANNI = [3 => 'Terzo anno', 4 => 'Quarto anno', 5 => 'Quinto anno'];

    /**
     * Crediti degli anni prima di quello della classe. Vale lo scrutinio finale più recente; dove manca, il credito inserito a mano.
     *
     * @return Collection<int, array<int, array{credito: int, scrutinio: bool}>> per alunno e anno di corso
     */
    public function precedenti(Classe $classe, Collection $alunni): Collection
    {
        if (! $classe->haCredito() || $classe->anno < 4) {
            return collect();
        }
        $ids = $alunni->pluck('id');
        $esiti = ScrutinioEsito::with('scrutinio.classe.annoScolastico')->whereIn('alunno_id', $ids)->whereNotNull('credito')
            ->whereHas('scrutinio', fn ($q) => $q->where('stato', 'chiuso')->whereRelation('periodo', 'finale', true)
                ->whereHas('classe', fn ($w) => $w->where('ordine', 'secondo_grado')->whereBetween('anno', [3, $classe->anno - 1])->where('anno_scolastico_id', '!=', $classe->anno_scolastico_id)))
            ->get()->sortBy('scrutinio.classe.annoScolastico.inizio')->groupBy('alunno_id');
        $mano = CreditoPrecedente::whereIn('alunno_id', $ids)->where('anno_corso', '<', $classe->anno)->get()->groupBy('alunno_id');

        return $ids->mapWithKeys(function ($id) use ($esiti, $mano) {
            $crediti = ($mano[$id] ?? collect())->mapWithKeys(fn ($c) => [$c->anno_corso => ['credito' => $c->credito, 'scrutinio' => false]])->all();
            foreach ($esiti[$id] ?? [] as $e) {
                $crediti[$e->scrutinio->classe->anno] = ['credito' => $e->credito, 'scrutinio' => true];
            }
            ksort($crediti);

            return [$id => $crediti];
        });
    }

    /**
     * Somma con il credito dell'anno in corso, per alunno. Il totale c'è solo quando non manca nessun anno.
     *
     * @param  Collection<int, ScrutinioEsito>  $esiti  per alunno
     * @return Collection<int, array{anni: array<int, array{credito: int, scrutinio: bool}>, mancano: list<int>, totale: ?int}>
     */
    public function riepilogo(Classe $classe, Collection $alunni, Collection $esiti): Collection
    {
        return $this->precedenti($classe, $alunni)->map(function ($anni, $id) use ($classe, $esiti) {
            $mancano = array_values(array_diff(range(3, $classe->anno - 1), array_keys($anni)));
            $attuale = $esiti->get($id)?->credito;

            return ['anni' => $anni, 'mancano' => $mancano, 'totale' => $mancano || $attuale === null ? null : array_sum(array_column($anni, 'credito')) + $attuale];
        });
    }

    /** Per esempio "terzo anno 9, quarto anno 10, totale 31 su 40". */
    public static function testo(array $r): string
    {
        $parti = [];
        foreach ($r['anni'] as $anno => $c) {
            $parti[] = mb_strtolower(self::ANNI[$anno]).' '.$c['credito'];
        }
        foreach ($r['mancano'] as $anno) {
            $parti[] = mb_strtolower(self::ANNI[$anno]).' da inserire';
        }
        if ($r['totale'] !== null) {
            $parti[] = "totale {$r['totale']} su ".self::TOTALE;
        }

        return implode(', ', $parti);
    }
}
