<?php

namespace App\Services\Aule;

use App\Models\Aula;
use App\Models\Aule\Proposta;
use App\Models\Aule\Regola;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\OrarioBozza;
use App\Models\OrarioLezione;
use App\Models\OrarioVersione;
use App\Models\Plesso;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Propone un'aula per ogni classe secondo le regole della scuola, spiega quelle non rispettate e applica la proposta confermata. */
class Disposizione
{
    /** Due classi sono lontane se stanno su piani diversi o ad almeno questi metri. */
    public const LONTANO = 30;

    private Collection $classi;

    /** @var Collection<int, Aula> */
    private Collection $aule;

    /** Classi che si spostano nelle aule per materia: non hanno un'aula fissa. */
    private Collection $itineranti;

    private Collection $regole;

    private Collection $alunni;

    private Distanze $distanze;

    private array $opzioni;

    /** @var array<int, array{chi: list<int>, altri: list<int>, dove: list<int>}> per ogni regola: classi e aule comprese */
    private array $insiemi = [];

    public function __construct()
    {
        $tutte = Selezione::classi();
        $ambienti = new Ambienti;
        $itineranti = $ambienti->senzaAulaFissa($tutte);
        $this->itineranti = $tutte->only($itineranti)->keyBy('id');
        $this->classi = $tutte->except($itineranti)->keyBy('id');
        $this->aule = self::disponibili()->except($ambienti->aule())->keyBy('id');
        $this->regole = Regola::where('attiva', true)->orderByDesc('obbligatoria')->orderByDesc('peso')->orderBy('id')->get();
        $this->alunni = Capienza::alunni();
        $tutte = Aula::where('attiva', true)->with(['spazio.piano.spazi', 'spazio.piano.edificio'])->get()->keyBy('id');
        $this->distanze = new Distanze($tutte);
        $this->opzioni = Selezione::opzioniClassi($this->classi) + Selezione::opzioniLuoghi();
        foreach ($this->regole as $r) {
            $this->insiemi[$r->id] = ['chi' => Selezione::quali($r->scelte('chi'), $this->classi), 'altri' => Selezione::quali($r->scelte('altri'), $this->classi),
                'dove' => $r->scelte('dove') ? $tutte->filter(fn ($a) => Selezione::contiene($r->scelte('dove'), $a))->keys()->all() : []];
        }
    }

    /** Aule in cui una classe può stare tutto l'anno. */
    public static function disponibili(): Collection
    {
        return Aula::where('attiva', true)->where('tipo', 'aula')->with(['spazio.piano.spazi.aula', 'spazio.piano.edificio'])->get()->sort(fn ($a, $b) => strnatcasecmp($a->nome, $b->nome))->keyBy('id');
    }

    public function itineranti(): Collection
    {
        return $this->itineranti;
    }

    public function classi(): Collection
    {
        return $this->classi;
    }

    public function aule(): Collection
    {
        return $this->aule;
    }

    public function alunni(int $classe): int
    {
        return $this->alunni[$classe] ?? 0;
    }

    /** Regola violata da una classe in un'aula, senza guardare le altre classi. Vuoto se va bene. */
    private function problema(Regola $r, Classe $c, Aula $a): ?string
    {
        $i = $this->insiemi[$r->id];
        $sua = in_array($c->id, $i['chi'], true);
        $qui = in_array($a->id, $i['dove'], true);
        $dove = fn () => Selezione::nomi($r->scelte('dove'), $this->opzioni);

        return match ($r->tipo) {
            'capienza' => $a->posti !== null && $this->alunni($c->id) > $a->posti ? "{$this->alunni($c->id)} alunni in {$a->posti} posti" : null,
            'sede' => ! Plesso::vicini($c->sede, $a->sede) ? "l'aula è nel plesso {$a->sede}, la classe è di {$c->sede}" : null,
            'accessibile' => $sua && $a->raggiungibile() !== true ? 'non risulta che ci si arrivi senza scale' : null,
            'dentro' => $sua && ! $qui ? 'dovrebbe stare qui: '.$dove() : null,
            'riservato' => ! $sua && $qui ? $dove().': riservato a '.Selezione::nomi($r->scelte('chi'), $this->opzioni) : null,
            'fuori' => $sua && $qui ? 'non dovrebbe stare qui: '.$dove() : null,
            'vicino_a' => $sua && $i['dove'] && ($m = $this->metriDa($a->id, $i['dove'])) !== null && $m > self::LONTANO ? 'è a circa '.round($m).' metri da '.$dove() : null,
            default => null,
        };
    }

    /** @param list<int> $luoghi */
    private function metriDa(int $aula, array $luoghi): ?float
    {
        $m = array_filter(array_map(fn ($l) => $this->distanze->metri($aula, $l), $luoghi), fn ($x) => $x !== null);

        return $m ? min($m) : null;
    }

    /** Da 0 (stesso posto) verso 1 (lontanissimo). Una distanza sconosciuta sta a metà. */
    private static function lontananza(?float $metri): float
    {
        return $metri === null ? 0.5 : $metri / ($metri + 60);
    }

    /** Le classi "vicine" stanno sullo stesso piano, le "lontane" su piani diversi o a una certa distanza. Vuoto se manca il disegno. */
    private function viola(string $tipo, int $a, int $b): ?bool
    {
        if (($p = $this->distanze->piano($a)) === null || ($q = $this->distanze->piano($b)) === null) {
            return null;
        }

        return $tipo === 'vicine' ? $p !== $q : $p === $q && $this->distanze->metri($a, $b) < self::LONTANO;
    }

    /**
     * Calcola una disposizione.
     *
     * @param  array<int, ?int>  $bloccate  classe => aula da non cambiare
     * @return array<int, ?int> classe => aula
     */
    public function calcola(array $bloccate = [], int $seme = 1): array
    {
        $classi = $this->classi->values();
        $aule = $this->aule->values();
        $costi = [];
        foreach ($classi as $i => $c) {
            foreach ($aule as $j => $a) {
                // A parità di tutto, le aule grandi restano alle classi grandi.
                $x = $a->posti !== null ? 0.3 * max(0, $a->posti - $this->alunni($c->id)) : 0;
                foreach ($this->regole as $r) {
                    $chi = in_array($c->id, $this->insiemi[$r->id]['chi'], true);
                    if ($r->tipo === 'conserva') {
                        $x += $c->aula_id && $c->aula_id !== $a->id ? ($r->obbligatoria ? Assegnatore::VIETATO : 20 * $r->peso) : 0;
                    } elseif ($r->tipo === 'vicino_a' && $chi && $this->insiemi[$r->id]['dove'] && ! $r->obbligatoria) {
                        $x += 100 * $r->peso * self::lontananza($this->metriDa($a->id, $this->insiemi[$r->id]['dove']));
                    } elseif ($this->problema($r, $c, $a) !== null) {
                        $x += $r->obbligatoria ? Assegnatore::VIETATO : 100 * $r->peso;
                    }
                }
                $costi[$i][$j] = $x;
            }
        }
        $righe = $classi->pluck('id')->flip();
        $colonne = $aule->pluck('id')->flip();
        $legami = [];
        foreach ($this->regole->whereIn('tipo', ['vicine', 'lontane']) as $r) {
            ['chi' => $chi, 'altri' => $altri] = $this->insiemi[$r->id];
            $coppie = [];
            foreach ($chi as $x) {
                foreach ($r->tipo === 'vicine' ? $chi : $altri as $y) {
                    if ($x !== $y) {
                        $coppie[min($x, $y).'-'.max($x, $y)] = [$righe[$x], $righe[$y]];
                    }
                }
            }
            // Il peso si divide tra le coppie: una regola su molte classi non schiaccia le altre.
            $quante = count(array_unique(array_merge(...array_values($coppie) ?: [[]])));
            foreach ($coppie as [$x, $y]) {
                foreach ([[$x, $y], [$y, $x]] as [$p, $q]) {
                    $legami[$p][] = [$q, $r->tipo, 100 * $r->peso * $quante / count($coppie)];
                    if ($r->obbligatoria) {
                        $legami[$p][] = [$q, $r->tipo.'!', Assegnatore::VIETATO];
                    }
                }
            }
        }
        $fisse = [];
        foreach ($bloccate as $c => $a) {
            if (isset($righe[$c]) && ($a === null || isset($colonne[$a]))) {
                $fisse[$righe[$c]] = $a === null ? null : $colonne[$a];
            }
        }
        $r = (new Assegnatore)->risolvi($costi, $legami, $legami ? $this->matrici($aule) : [], $fisse, seme: $seme);

        return $classi->mapWithKeys(fn ($c, $i) => [$c->id => $r[$i] === null ? null : $aule[$r[$i]]->id])->all();
    }

    /** @return array<string, list<list<float>>> */
    private function matrici(Collection $aule): array
    {
        $m = [];
        foreach ($aule as $i => $a) {
            foreach ($aule as $j => $b) {
                $l = self::lontananza($this->distanze->metri($a->id, $b->id));
                foreach (['vicine' => $l, 'lontane' => 1 - $l] as $tipo => $v) {
                    $no = $this->viola($tipo, $a->id, $b->id) ? 1.0 : 0.0;
                    $m[$tipo][$i][$j] = ($v + $no) / 2;
                    $m[$tipo.'!'][$i][$j] = $no;
                }
            }
        }

        return $m;
    }

    /**
     * Spiega una disposizione: per ogni classe le regole non rispettate, per ogni regola quante classi la rispettano.
     *
     * @return array{classi: array<int, list<array{testo: string, obbligatoria: bool}>>, regole: list<array{regola: Regola, no: int}>, obbligatorie: int, preferenze: int, fuori: int, cambiano: int}
     */
    public function valuta(array $assegnazioni): array
    {
        // Raccolta semplice: quella di Eloquent sceglierebbe per codice di aula e non di classe.
        $dove = $this->classi->toBase()->map(fn ($c) => $this->aule[$assegnazioni[$c->id] ?? 0] ?? null);
        $per = $this->classi->map(fn () => [])->all();
        $regole = [];
        foreach ($dove->filter()->groupBy('id', true) as $insieme) {
            foreach ($insieme->count() > 1 ? $insieme->keys() : [] as $c) {
                $per[$c][] = ['testo' => 'l\'aula è anche di '.$insieme->keys()->reject(fn ($x) => $x === $c)->map(fn ($x) => $this->classi[$x]->nome)->join(', ', ' e '), 'obbligatoria' => true];
            }
        }
        foreach ($this->regole as $r) {
            ['chi' => $chi, 'altri' => $altri] = $this->insiemi[$r->id];
            $no = 0;
            foreach ($dove->filter() as $id => $a) {
                $c = $this->classi[$id];
                $testo = match ($r->tipo) {
                    'conserva' => $c->aula_id && $c->aula_id !== $a->id ? '' : null,
                    'vicine' => in_array($id, $chi, true) ? $this->isolata($a, $dove->filter()->only($chi)->except($id)) : null,
                    'lontane' => $this->troppoVicine($id, $a, $dove, $chi, $altri),
                    default => $this->problema($r, $c, $a),
                };
                if ($testo !== null) {
                    $no++;
                    // Chi cambia aula si conta soltanto: segnalarlo su ogni classe coprirebbe il resto.
                    if ($testo !== '' || $r->obbligatoria) {
                        $per[$id][] = ['testo' => $testo ?: "deve restare in {$c->aula?->nome}", 'obbligatoria' => $r->obbligatoria];
                    }
                }
            }
            $regole[] = ['regola' => $r, 'no' => $no];
        }
        foreach ($dove as $id => $a) {
            if (! $a) {
                $per[$id][] = ['testo' => $this->perche($this->classi[$id]), 'obbligatoria' => false];
            }
        }
        $tutti = collect($per)->flatten(1);

        return ['classi' => $per, 'regole' => $regole, 'obbligatorie' => $tutti->where('obbligatoria', true)->count(), 'preferenze' => collect($per)->filter(fn ($p, $c) => $dove[$c] && collect($p)->contains('obbligatoria', false))->count(),
            'fuori' => $dove->reject()->count(), 'cambiano' => $dove->filter(fn ($a, $c) => $a?->id !== $this->classi[$c]->aula_id)->count()];
    }

    /** La classe è su un piano diverso da quello con più classi del gruppo. */
    private function isolata(Aula $a, Collection $altre): ?string
    {
        $piani = $altre->map(fn ($x) => $x->spazio?->piano_id)->filter()->countBy();
        $mio = $a->spazio?->piano_id;

        return $mio && $piani->isNotEmpty() && ($piani[$mio] ?? 0) < $piani->max() ? 'è su un piano diverso dalle classi a cui dovrebbe stare vicina' : null;
    }

    private function troppoVicine(int $id, Aula $a, Collection $dove, array $chi, array $altri): ?string
    {
        $contro = array_diff(array_merge(in_array($id, $chi, true) ? $altri : [], in_array($id, $altri, true) ? $chi : []), [$id]);
        $vicine = $dove->filter()->only($contro)->filter(fn ($b) => $this->viola('lontane', $a->id, $b->id));

        return $vicine->isEmpty() ? null : 'è a meno di '.self::LONTANO.' metri da '.$vicine->keys()->map(fn ($c) => $this->classi[$c]->nome)->take(4)->join(', ', ' e ');
    }

    /** Perché una classe è rimasta senza aula. */
    private function perche(Classe $c): string
    {
        if ($this->aule->isEmpty()) {
            return 'non ci sono aule tra cui scegliere';
        }
        $adatte = $this->aule;
        foreach ($this->regole->where('obbligatoria', true) as $r) {
            $prima = $adatte;
            $adatte = $adatte->filter(fn ($a) => $r->tipo === 'conserva' ? ! $c->aula_id || $c->aula_id === $a->id : $this->problema($r, $c, $a) === null);
            if ($adatte->isEmpty()) {
                return 'nessuna aula va bene: '.($r->tipo === 'capienza' ? "servono {$this->alunni($c->id)} posti, l'aula più grande ne ha {$prima->max('posti')}" : lcfirst($this->descrivi($r)));
            }
        }

        return 'aule che andrebbero bene: '.$adatte->count().', ma servono ad altre classi';
    }

    public function descrivi(Regola $r): string
    {
        $chi = Selezione::nomi($r->scelte('chi'), $this->opzioni);
        $dove = Selezione::nomi($r->scelte('dove'), $this->opzioni);

        return Regola::BASE[$r->tipo] ?? match ($r->tipo) {
            'dentro' => "$chi: in $dove",
            'riservato' => "$dove: solo per $chi",
            'fuori' => "$chi: non in $dove",
            'vicine' => "$chi: vicine tra loro, sullo stesso piano",
            'lontane' => "$chi: lontane da ".Selezione::nomi($r->scelte('altri'), $this->opzioni),
            'vicino_a' => "$chi: vicino a $dove",
            'accessibile' => "$chi: dove si arriva senza scale",
        };
    }

    /** Che cosa succede all'orario se le classi cambiano aula: ore in cui la nuova aula è già usata da altri. @return list<string> */
    public function collisioni(): array
    {
        $insieme = Aula::pluck('classi_insieme', 'id');

        return OrarioLezione::correnti()->whereNotNull('aula_id')->with(['cattedra.classe', 'aulaAssegnata'])->get()->groupBy(fn ($l) => "$l->aula_id-$l->giorno-$l->ora")
            ->filter(fn ($g) => $g->pluck('cattedra.classe_id')->unique()->count() > $insieme[$g[0]->aula_id])
            ->map(fn ($g) => "{$g[0]->aulaAssegnata->nome}, ".mb_strtolower(etichetta('giorni', $g[0]->giorno))." {$g[0]->ora}ª ora: ".$g->map(fn ($l) => $l->cattedra->classe->nome)->unique()->join(', ', ' e '))->values()->all();
    }

    public function conferma(Proposta $p): void
    {
        $nuove = $this->classi->mapWithKeys(fn ($c) => [$c->id => $p->assegnazioni[$c->id] ?? null])->all();
        DB::transaction(function () use ($p, $nuove) {
            Proposta::where('anno_scolastico_id', $p->anno_scolastico_id)->whereNotNull('confermata_il')->get()->each->update(['confermata_il' => null]);
            $p->update(['prima' => $this->classi->map->aula_id->all(), 'confermata_il' => now()]);
            $this->applica($nuove);
        });
    }

    /** Rimette le aule che c'erano prima dell'ultima conferma. */
    public function ripristina(Proposta $p): void
    {
        DB::transaction(function () use ($p) {
            $this->applica(array_intersect_key($p->prima, $this->classi->all()));
            $p->update(['prima' => null, 'confermata_il' => null]);
        });
    }

    /** Cambia l'aula delle classi e, con lei, le ore di orario che si svolgevano nell'aula di prima. @param array<int, ?int> $nuove */
    private function applica(array $nuove): void
    {
        $nomi = Aula::pluck('nome', 'id');
        $bozze = OrarioVersione::where('anno_scolastico_id', anno_corrente()->id)->pluck('id');
        foreach ($nuove as $id => $aula) {
            $c = $this->classi[$id];
            $vecchia = $c->aula_id;
            $aula = isset($nomi[$aula]) ? $aula : null;
            if ($vecchia === $aula) {
                continue;
            }
            $c->update(['aula_id' => $aula]);
            $cattedre = Cattedra::where('classe_id', $id)->select('id');
            $sue = fn ($q) => $q->whereIn('cattedra_id', $cattedre)->where('aula_id', $vecchia);
            $sue(OrarioLezione::query())->when($vecchia === null, fn ($q) => $q->where(fn ($w) => $w->whereNull('aula')->orWhere('aula', '')))->update(['aula_id' => $aula, 'aula' => $aula ? mb_substr($nomi[$aula], 0, 40) : null]);
            $sue(OrarioBozza::query()->whereIn('versione_id', $bozze))->update(['aula_id' => $aula]);
        }
    }
}
