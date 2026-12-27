<?php

namespace App\Services\Calendario;

use App\Models\Aula;
use App\Models\Classe;
use App\Models\Recuperi\Prova;
use App\Models\Riunione;
use App\Models\Scrutinio;
use App\Models\TipoRiunione;
use App\Models\User;
use App\Services\Riunioni;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Mette in calendario scrutini, consigli e altre riunioni senza sovrapporre lezioni, docenti e aule. */
class Convocazioni
{
    private const PASSO = 15;

    public function __construct(private Riunioni $riunioni) {}

    /** Classi con almeno uno studente da scrutinare di nuovo dopo le prove di recupero. */
    public static function conSospesi(Collection $classi, int $periodo): Collection
    {
        $ids = Scrutinio::where('periodo_id', $periodo)->where('stato', 'chiuso')->whereNull('integrativo_chiuso_il')->whereHas('esiti', fn ($q) => $q->where('esito', 'sospeso'))->pluck('classe_id');

        return $classi->whereIn('id', $ids)->values();
    }

    /**
     * Le riunioni restano "calendarizzate": nessuno riceve avvisi finché non vengono convocate.
     *
     * @param  array<int, object|null>  $soggetti  classi, materie, oppure un solo elemento vuoto
     * @param  array<string, mixed>  $o  dal, al, ora_inizio, ora_fine, durata, pausa, insieme, aule, sabato, delegato, periodo_id, integrativo, odg, titolo
     * @return array{create: list<Riunione>, problemi: list<string>}
     */
    public function calcola(TipoRiunione $tipo, array $soggetti, array $o, User $autore): array
    {
        set_time_limit(300);

        return DB::transaction(function () use ($tipo, $soggetti, $o, $autore) {
            $impegni = (new Impegni)->carica($o['dal'], $o['al']);
            $giorni = Impegni::giorni($o['dal'], $o['al'], $o['sabato']);
            $problemi = [];
            $voci = collect($soggetti)->map(function ($s) use ($tipo, $o, $autore, $impegni, $giorni, &$problemi) {
                $r = $this->bozza($tipo, $s, $o, $autore);
                $chi = $r->partecipanti()->reorder()->whereNotNull('user_id')->where('ruolo', '!=', 'dirigente')->get();
                [$presenti, $assenti] = $chi->partition(fn ($p) => collect($giorni)->contains(fn ($g) => $impegni->libera($impegni->persona($p->user_id), $g, 0, 1)));
                if ($assenti->isNotEmpty()) {
                    $problemi[] = "{$r->titolo}: ".$assenti->pluck('nome')->join(', ').' risulta assente per tutto il periodo, va previsto un sostituto.';
                }

                // I rappresentanti degli studenti hanno le lezioni della loro classe.
                $risorse = $presenti->map(fn ($p) => $impegni->persona($p->user_id))->when($r->classe_id && $presenti->contains('ruolo', 'rappresentante'), fn ($x) => $x->push("c{$r->classe_id}"))->unique()->values()->all();

                return ['r' => $r, 'risorse' => $risorse, 'dopo' => $r->integrativo ? $this->ultimaProva($r) : null];
            });
            // Prima le classi i cui docenti sono in più consigli: sono le più difficili da collocare.
            $peso = $voci->flatMap(fn ($v) => $v['risorse'])->countBy();
            $voci = $voci->sortByDesc(fn ($v) => collect($v['risorse'])->sum(fn ($x) => $peso[$x]))->values();
            $create = $this->colloca($voci, $giorni, $o, $impegni, $tipo);
            foreach ($voci->reject(fn ($v) => in_array($v['r'], $create, true)) as $v) {
                $problemi[] = "{$v['r']->titolo}: non c'è un orario in cui tutti sono liberi. Allunga il periodo o l'orario, oppure aumenta le riunioni in contemporanea.";
                $v['r']->delete();
            }

            return ['create' => $create, 'problemi' => $problemi];
        });
    }

    private function bozza(TipoRiunione $tipo, ?object $s, array $o, User $autore): Riunione
    {
        $nome = $o['titolo'] ?? ($o['integrativo'] ? 'Scrutinio differito' : $tipo->nome);
        $r = Riunione::create(['anno_scolastico_id' => anno_corrente()->id, 'tipo_id' => $tipo->id, 'titolo' => $nome.($s ? " - {$s->nome}" : ''), 'classe_id' => $s instanceof Classe ? $s->id : null, 'materia_id' => $s && ! $s instanceof Classe ? $s->id : null,
            'data' => $o['dal'], 'inizio' => $o['ora_inizio'], 'fine' => $o['ora_fine'], 'firma' => $tipo->firma, 'firmatari' => $tipo->firmatari, 'autore_id' => $autore->id, 'periodo_id' => $tipo->scrutinio ? $o['periodo_id'] : null, 'integrativo' => $tipo->scrutinio && $o['integrativo']]);
        foreach (array_values(array_filter(array_map('trim', explode("\n", $o['odg'] ?? $tipo->odg ?? '')))) as $i => $t) {
            $r->punti()->create(['ordine' => $i + 1, 'titolo' => mb_substr($t, 0, 300)]);
        }
        $this->riunioni->componi($r);
        // Con la delega presiede il coordinatore: più consigli possono riunirsi insieme.
        if ($o['delegato'] && $tipo->con_dirigente && $coordinatore = $r->classe?->coordinatore?->user_id) {
            $r->partecipanti()->reorder()->where('ruolo', 'presidente')->update(['ruolo' => 'dirigente']);
            $r->partecipanti()->reorder()->where('user_id', $coordinatore)->update(['ruolo' => 'presidente']);
        }

        return $r;
    }

    /** Scorre giorni e orari e in ogni momento fa partire tutte le riunioni possibili. @return list<Riunione> */
    private function colloca(Collection $voci, array $giorni, array $o, Impegni $impegni, TipoRiunione $tipo): array
    {
        $aule = Aula::whereIn('id', $o['aule'])->orderBy('nome')->get();
        $insieme = $aule->isEmpty() ? $o['insieme'] : min($o['insieme'], $aule->count());
        [$apre, $chiude, $durata] = [Impegni::minuti($o['ora_inizio']), Impegni::minuti($o['ora_fine']), (int) $o['durata']];
        $restano = $voci->all();
        $create = [];
        foreach ($giorni as $g) {
            for ($t = $apre; $t + $durata <= $chiude && $restano; $t += self::PASSO) {
                $fine = $t + $durata;
                foreach ($restano as $k => $v) {
                    // Un posto fra quelli in contemporanea; la pausa vale fra una riunione e la successiva dello stesso posto.
                    $posto = collect(range(1, $insieme))->first(fn ($n) => $impegni->libera("x$n", $g, $t, $fine));
                    if (! $posto) {
                        break;
                    }
                    if (($v['dopo'] && $v['dopo'] > $g.Impegni::ora($t)) || ! $impegni->libere($v['risorse'], $g, $t, $fine)) {
                        continue;
                    }
                    $aula = $aule->first(fn ($a) => $impegni->libera("a{$a->id}", $g, $t, $fine) && (! $a->posti || $a->posti >= count($v['risorse'])));
                    if ($aule->isNotEmpty() && ! $aula) {
                        continue;
                    }
                    $impegni->occupa([...$v['risorse'], ...($aula ? ["a{$aula->id}"] : [])], $g, $t, $fine);
                    $impegni->occupa(["x$posto"], $g, $t, $fine + $o['pausa']);
                    $v['r']->update(['data' => $g, 'inizio' => Impegni::ora($t), 'fine' => Impegni::ora($fine), 'aula_id' => $aula?->id]);
                    $create[] = $v['r'];
                    unset($restano[$k]);
                }
            }
        }

        return $create;
    }

    /** Lo scrutinio differito viene dopo l'ultima prova di recupero della classe. */
    private function ultimaProva(Riunione $r): ?string
    {
        return Prova::whereRelation('studenti', 'classe_id', $r->classe_id)->get()->map(fn ($p) => $p->data->format('Y-m-d').$p->fine)->max();
    }
}
