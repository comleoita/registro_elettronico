<?php

namespace App\Services\Orario;

use App\Models\Aula;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Impostazione;
use App\Models\Indisponibilita;
use App\Models\Iscrizione;
use App\Models\OraLezione;
use App\Models\Plesso;
use App\Services\Aule\Ambienti;
use Illuminate\Support\Collection;

/** Traduce cattedre, locali e vincoli della scuola nelle attività da collocare, e controlla prima che i conti tornino. */
class Problema
{
    public const REGOLE = ['giorni' => [1, 2, 3, 4, 5], 'max_giorno' => 5, 'max_consecutive' => 5, 'max_buche' => 2, 'cambio_sede' => true];

    public array $regole;

    public array $giorni;

    public array $ore;

    public Collection $classi;

    public Collection $cattedre;

    public Collection $aule;

    /** Attività da collocare: vedi Risolutore. */
    public array $attivita = [];

    /** Cattedre che affiancano la classe senza occuparla: sostegno, potenziamento, compresenze senza titolare. */
    public Collection $affiancate;

    /** Aule dedicate alle materie: vuoto se la scuola non le usa, e allora nulla cambia. */
    public Ambienti $ambienti;

    private array $no = [];

    private array $evita = [];

    /** Studenti di ogni gruppo delle classi articolate. */
    private Collection $perGruppo;

    /** @param iterable $fisse lezioni bloccate da conservare (cattedra_id, giorno, ora, aula_id) */
    public function __construct(iterable $fisse = [])
    {
        $this->regole = self::regole();
        $this->giorni = array_values(array_map('intval', $this->regole['giorni']));
        $this->ore = OraLezione::orderBy('numero')->pluck('numero')->map(fn ($n) => (int) $n)->all();
        $oggi = today()->format('Y-m-d');
        $this->classi = Classe::correnti()->with('gruppi')->withCount(['iscrizioni' => fn ($q) => $q->where(fn ($w) => $w->whereNull('al')->orWhere('al', '>=', $oggi))])->get()->keyBy('id');
        $this->perGruppo = Iscrizione::whereNotNull('gruppo_id')->where(fn ($w) => $w->whereNull('al')->orWhere('al', '>=', $oggi))->pluck('gruppo_id')->countBy();
        $this->aule = Aula::with('materie:id')->where('attiva', true)->orderBy('nome')->get()->keyBy('id');
        $this->cattedre = Cattedra::with(['docente', 'classe', 'materia', 'alunniSeguiti'])->whereIn('classe_id', $this->classi->keys())
            ->where(fn ($q) => $q->whereNull('al')->orWhere('al', '>=', $oggi))->orderBy('id')->get()
            ->reject(fn ($c) => $c->materia->tipo === 'civica')->keyBy('id');
        $this->ambienti = new Ambienti;
        if (! $this->ambienti->vuoti()) {
            $this->classi->loadMissing(['indirizzoStudio', 'gruppi.indirizzoStudio']);
        }
        foreach (Indisponibilita::all() as $i) {
            $g = array_search((int) $i->giorno, $this->giorni, true);
            $o = array_search((int) $i->ora, $this->ore, true);
            if ($g !== false && $o !== false) {
                $i->livello === 'no' ? $this->no[$i->tipo][$i->soggetto_id][$g * count($this->ore) + $o] = true : $this->evita[$i->tipo][$i->soggetto_id][$g * count($this->ore) + $o] = true;
            }
        }
        $this->costruisci(collect($fisse));
    }

    public static function regole(): array
    {
        return array_replace(self::REGOLE, json_decode((string) impostazione('orario_regole'), true) ?: []);
    }

    public static function salvaRegole(array $regole): void
    {
        Impostazione::scrivi('orario_regole', json_encode($regole));
    }

    /** Divide le ore di una cattedra in blocchi: quelli indicati dalla scuola, oppure ore singole con doppie solo se servono. */
    public static function blocchi(int $ore, ?string $scelta, int $giorni): array
    {
        $b = array_filter(array_map('intval', preg_split('/\D+/', (string) $scelta)));
        if ($b && array_sum($b) === $ore) {
            rsort($b);

            return $b;
        }
        $doppie = min(intdiv($ore, 2), max(0, $ore - $giorni));

        return array_merge(array_fill(0, $doppie, 2), array_fill(0, $ore - 2 * $doppie, 1));
    }

    /** Sceglie i blocchi che coprono esattamente $n ore, spezzandone uno se occorre. Restituisce [blocchi, indici coperti]. */
    public static function copri(array $blocchi, int $n): array
    {
        $presi = [];
        foreach ($blocchi as $i => $b) {
            if ($b <= $n) {
                $presi[] = $i;
                $n -= $b;
            }
        }
        if ($n > 0) {
            foreach ($blocchi as $i => $b) {
                if (! in_array($i, $presi, true)) {
                    $blocchi[$i] = $n;
                    $blocchi[] = $b - $n;
                    $presi[] = $i;
                    break;
                }
            }
        }

        return [$blocchi, $presi];
    }

    public function oreSpeciali(Cattedra $c): int
    {
        $locali = $this->localiPer($c);

        return min($c->ore_settimanali, $locali->isEmpty() ? 0 : ($c->ore_speciali ?? ($locali->contains('tipo', 'palestra') ? $c->ore_settimanali : 0)));
    }

    /** Laboratori e palestre abbinati alla materia, nella sede della classe. */
    public function localiPer(Cattedra $c): Collection
    {
        return $this->aule->filter(fn ($a) => $a->tipo !== 'aula' && $a->materie->contains('id', $c->materia_id) && $this->stessaSede($a->sede, $this->classi[$c->classe_id]->sede));
    }

    private function stessaSede(?string $a, ?string $b): bool
    {
        return Plesso::vicini($a, $b);
    }

    /** Cattedre con la stessa chiave si svolgono insieme: codice scelto dalla scuola, oppure ora di religione della classe. */
    private function chiave(Cattedra $c): string
    {
        $religione = $c->materia->oraDiReligione() && $c->gruppo_id === null
            ? $this->cattedre->filter(fn ($x) => $x->classe_id === $c->classe_id && $x->gruppo_id === null && $x->materia->oraDiReligione()) : collect();
        $codice = $c->gruppo_parallelo ?: $religione->firstWhere('gruppo_parallelo')?->gruppo_parallelo;

        return $codice ? 'p'.mb_strtolower($codice) : ($religione->count() > 1 ? 'r'.$c->classe_id : 'c'.$c->id);
    }

    /**
     * Mette in contemporanea, ora per ora, le lezioni di due gruppi di una classe articolata: mai lo stesso docente in entrambi.
     * Quello che avanza da una parte resta da solo.
     *
     * @param  list<array{membri: list<Cattedra>, durata: int, speciali: array}>  $a
     * @param  list<array{membri: list<Cattedra>, durata: int, speciali: array}>  $b
     */
    private static function abbina(array $a, array $b): array
    {
        $docenti = fn (array $x) => array_unique(array_map(fn ($m) => $m->docente_id, $x['membri']));
        $carico = fn (array $x, array $altri) => array_sum(array_map(fn ($y) => array_intersect($docenti($x), $docenti($y)) ? $y['durata'] : 0, $altri));
        $esito = [];
        while ($a && $b) {
            $scelta = null;
            foreach ($a as $i => $x) {
                foreach ($b as $j => $y) {
                    if (array_intersect($docenti($x), $docenti($y))) {
                        continue;
                    }
                    // Prima chi insegna in tutti e due i gruppi, poi i blocchi della stessa durata.
                    $voto = [$carico($x, $b) + $carico($y, $a), $x['durata'] === $y['durata'], min($x['durata'], $y['durata'])];
                    if ($scelta === null || $voto > $scelta[0]) {
                        $scelta = [$voto, $i, $j];
                    }
                }
            }
            if ($scelta === null) {
                break;
            }
            [, $i, $j] = $scelta;
            $d = min($a[$i]['durata'], $b[$j]['durata']);
            $esito[] = ['membri' => [...$a[$i]['membri'], ...$b[$j]['membri']], 'durata' => $d, 'speciali' => $a[$i]['speciali'] + $b[$j]['speciali']];
            if (($a[$i]['durata'] -= $d) === 0) {
                unset($a[$i]);
            }
            if (($b[$j]['durata'] -= $d) === 0) {
                unset($b[$j]);
            }
        }

        return [...$esito, ...array_values($a), ...array_values($b)];
    }

    /** Unisce le lezioni dei gruppi di ogni classe articolata; un'ora bloccata trascina con sé quella dell'altro gruppo. */
    private function articola(array $pezzi, array $bloccate, Collection $fisse): void
    {
        $n = count($this->ore);
        foreach (array_unique([...array_keys($pezzi), ...array_keys($bloccate)]) as $classe) {
            $perGruppo = $pezzi[$classe] ?? [];
            foreach ($bloccate[$classe] ?? [] as $spazio => $righe) {
                $qui = $righe->map(fn ($f) => $this->cattedre[$f->cattedra_id])->sortBy(fn ($m) => [$m->tipo === 'compresenza', $m->id])->values()->all();
                $stanze = array_map(fn ($m) => $righe->firstWhere('cattedra_id', $m->id)->aula_id, $qui);
                $occupati = $fisse->filter(fn ($f) => $this->spazio($f) === $spazio)->map(fn ($f) => $this->cattedre[$f->cattedra_id]->docente_id)->all();
                foreach ($perGruppo as $g => $lista) {
                    if (in_array($g, array_column($qui, 'gruppo_id'), true)) {
                        continue;
                    }
                    foreach ($lista as $i => $p) {
                        if (! array_intersect(array_column($p['membri'], 'docente_id'), $occupati)) {
                            $casa = $this->classi[$classe]->aula_id;
                            foreach ($p['membri'] as $m) {
                                $qui[] = $m;
                                $stanze[] = in_array($casa, $stanze, true) ? null : $casa;
                            }
                            if (--$perGruppo[$g][$i]['durata'] === 0) {
                                unset($perGruppo[$g][$i]);
                            }
                            break;
                        }
                    }
                }
                $this->attivita[] = $this->attivita($qui, 1, []) + ['fissa' => $spazio, 'fissaStanze' => $stanze];
            }
            ksort($perGruppo);
            foreach (array_reduce($perGruppo, fn ($fatti, $lista) => $fatti === null ? array_values($lista) : self::abbina($fatti, array_values($lista))) ?? [] as $x) {
                usort($x['membri'], fn ($a, $b) => [$a->tipo === 'compresenza', $a->id] <=> [$b->tipo === 'compresenza', $b->id]);
                $this->attivita[] = $this->attivita($x['membri'], $x['durata'], $x['speciali']) + ['fissa' => null];
            }
            $this->mettiInFondo($classe, count($this->classi[$classe]->gruppi));
        }
    }

    /** Un'ora in cui un solo gruppo ha lezione va a fine giornata: gli altri escono prima invece di aspettare in mezzo. */
    private function mettiInFondo(int $classe, int $gruppi): void
    {
        $sole = array_filter($this->attivita, fn ($a) => $a['classi'] === [$classe] && $a['fissa'] === null
            && ($g = array_unique(array_map(fn ($k) => $this->cattedre[$k]->gruppo_id, $a['cattedre']))) && ! in_array(null, $g, true) && count($g) < $gruppi);
        $fondo = (int) ceil(array_sum(array_column($sole, 'durata')) / max(1, count($this->giorni)));
        foreach (array_keys($sole) as $i) {
            $this->attivita[$i]['fondo'] = max($fondo, $this->attivita[$i]['durata']);
        }
    }

    private function spazio(object $f): int
    {
        return array_search((int) $f->giorno, $this->giorni, true) * count($this->ore) + array_search((int) $f->ora, $this->ore, true);
    }

    private function costruisci(Collection $fisse): void
    {
        $gruppi = $pezzi = $bloccate = [];
        $this->affiancate = collect();
        foreach ($this->cattedre as $c) {
            if (in_array($c->tipo, ['sostegno', 'potenziamento'], true) || $c->materia->tipo === 'sostegno') {
                $this->affiancate->push($c);

                continue;
            }
            $chiave = $this->chiave($c);
            if ($c->tipo === 'compresenza') {
                $t = $this->cattedre->first(fn ($x) => $x->classe_id === $c->classe_id && $x->materia_id === $c->materia_id && $x->gruppo_id === $c->gruppo_id && $x->tipo === 'titolare' && $x->docente_id !== $c->docente_id);
                if (! $t) {
                    $this->affiancate->push($c);

                    continue;
                }
                $chiave = $this->chiave($t);
            }
            $gruppi[$chiave][] = $c;
        }
        $fisse = $fisse->filter(fn ($f) => isset($this->cattedre[$f->cattedra_id]) && in_array((int) $f->giorno, $this->giorni, true) && in_array((int) $f->ora, $this->ore, true));
        foreach ($gruppi as $chiave => $membri) {
            usort($membri, fn ($a, $b) => [$a->tipo === 'compresenza', $a->id] <=> [$b->tipo === 'compresenza', $b->id]);
            $ids = array_column($membri, 'id');
            $mie = $fisse->whereIn('cattedra_id', $ids);
            // Le materie di un gruppo di classe articolata si abbinano dopo a quelle degli altri gruppi.
            $diGruppo = $chiave[0] === 'c' ? $membri[0]->gruppo_id : null;
            foreach ($diGruppo ? $mie : [] as $f) {
                $bloccate[$membri[0]->classe_id][$this->spazio($f)] = ($bloccate[$membri[0]->classe_id][$this->spazio($f)] ?? collect())->push($f);
            }
            foreach (($diGruppo ? collect() : $mie)->groupBy(fn ($f) => $f->giorno.'-'.$f->ora) as $insieme) {
                $qui = array_values(array_filter($membri, fn ($m) => $insieme->contains('cattedra_id', $m->id)));
                $f = $insieme->first();
                $this->attivita[] = $this->attivita($qui, 1, []) + [
                    'fissa' => $this->spazio($f),
                    'fissaStanze' => array_map(fn ($m) => $insieme->firstWhere('cattedra_id', $m->id)->aula_id, $qui),
                ];
            }
            $resto = [];
            foreach ($membri as $m) {
                $resto[$m->id] = max(0, $m->ore_settimanali - $mie->where('cattedra_id', $m->id)->count());
            }
            $max = max($resto);
            if ($max === 0) {
                continue;
            }
            $primo = collect($membri)->first(fn ($m) => $m->blocchi) ?? $membri[0];
            $blocchi = self::blocchi($max, $max === $primo->ore_settimanali ? $primo->blocchi : null, count($this->giorni));
            // Le ore in laboratorio si scelgono per prime: così la compresenza cade su quelle.
            $speciali = [];
            foreach ($membri as $m) {
                $speciali[$m->id] = [];
                if ($m->tipo !== 'compresenza') {
                    [$blocchi, $speciali[$m->id]] = self::copri($blocchi, min($resto[$m->id], $this->oreSpeciali($m)));
                }
            }
            $presenti = [];
            foreach ($membri as $m) {
                [$blocchi, $presenti[$m->id]] = self::copri($blocchi, $resto[$m->id]);
            }
            foreach ($blocchi as $i => $durata) {
                $qui = array_values(array_filter($membri, fn ($m) => in_array($i, $presenti[$m->id], true)));
                $locali = array_filter($speciali, fn ($s) => in_array($i, $s, true));
                if ($qui && $diGruppo) {
                    $pezzi[$membri[0]->classe_id][$diGruppo][] = ['membri' => $qui, 'durata' => $durata, 'speciali' => $locali];
                } elseif ($qui) {
                    $this->attivita[] = $this->attivita($qui, $durata, $locali) + ['fissa' => null];
                }
            }
        }
        $this->articola($pezzi, $bloccate, $fisse);
    }

    /**
     * Quando una classe si divide, chi resta nella sua aula: il gruppo con più studenti, salvo che la scuola gliene abbia scelta un'altra.
     *
     * @param  list<Cattedra>  $membri
     * @return array<int, int> classe => posizione in $membri
     */
    private function inAula(array $membri, array $speciali, \Closure $quanti): array
    {
        $voti = [];
        foreach ($membri as $n => $m) {
            $classe = $this->classi[$m->classe_id];
            if ($m->tipo === 'compresenza' || isset($speciali[$m->id])) {
                continue;
            }
            $ambienti = $this->ambienti->per($m->materia_id, $classe);
            if ($ambienti && (! Ambienti::ripiego() || in_array($classe->aula_id, $ambienti, true))) {
                continue;
            }
            $altrove = $m->gruppo_id && $classe->gruppi->firstWhere('id', $m->gruppo_id)?->aula_id;
            $voto = [(bool) $ambienti, $altrove, -$quanti($m), $m->gruppo_id ?? 0, $n];
            if (! isset($voti[$m->classe_id]) || $voto < $voti[$m->classe_id]) {
                $voti[$m->classe_id] = $voto;
            }
        }

        return array_map(fn ($v) => $v[4], $voti);
    }

    /** @param list<Cattedra> $membri */
    private function attivita(array $membri, int $durata, array $speciali): array
    {
        $stanze = [];
        $perClasse = array_count_values(array_map(fn ($m) => $m->classe_id, array_filter($membri, fn ($m) => $m->tipo !== 'compresenza')));
        $quanti = fn (Cattedra $m) => $this->perGruppo[$m->gruppo_id ?? 0] ?? (int) ceil($this->classi[$m->classe_id]->iscrizioni_count / max(1, $perClasse[$m->classe_id] ?? 1));
        $resta = $this->inAula($membri, $speciali, $quanti);
        foreach ($membri as $n => $m) {
            $classe = $this->classi[$m->classe_id];
            $alunni = $quanti($m);
            if ($m->tipo === 'compresenza') {
                $candidate = [];
            } elseif (isset($speciali[$m->id])) {
                $candidate = $this->localiPer($m)->keys()->all();
            } elseif ($ambienti = $this->ambienti->per($m->materia_id, $classe)) {
                // Prima le aule della materia; quella della classe solo se la scuola lo permette e nessun altro gruppo la usa.
                $casa = ($resta[$m->classe_id] ?? null) === $n && isset($this->aule[$classe->aula_id]) ? [$classe->aula_id] : [];
                $stanze[$n] = ['candidate' => [...$ambienti, ...$casa], 'alunni' => $alunni, 'ambienti' => $ambienti];

                continue;
            } elseif (($resta[$m->classe_id] ?? null) === $n) {
                $candidate = isset($this->aule[$classe->aula_id]) ? [$classe->aula_id] : [];
            } else {
                // Gruppi in parallelo della stessa classe: serve un'altra aula libera.
                // Prima quella scelta per il gruppo, poi quelle che non sono di nessuna classe, così non cambia aula ogni ora.
                $dedicate = $this->ambienti->aule();
                $scelta = $classe->gruppi->firstWhere('id', $m->gruppo_id)?->aula_id;
                $candidate = $this->aule->filter(fn ($a) => $a->tipo === 'aula' && $a->id !== $classe->aula_id && ! in_array($a->id, $dedicate, true) && $this->stessaSede($a->sede, $classe->sede))
                    ->sortBy(fn ($a) => $a->id === $scelta ? 0 : ($this->classi->contains('aula_id', $a->id) ? 2 : 1))->keys()->all();
            }
            $stanze[$n] = ['candidate' => $candidate, 'alunni' => $alunni];
        }

        return [
            'durata' => $durata,
            'docenti' => array_values(array_unique(array_map(fn ($m) => $m->docente_id, $membri))),
            'classi' => array_values(array_unique(array_map(fn ($m) => $m->classe_id, $membri))),
            'cattedre' => array_map(fn ($m) => $m->id, $membri),
            'stanze' => $stanze,
            'sede' => Plesso::luogo($this->classi[$membri[0]->classe_id]->sede),
            'orologio' => Plesso::orologio($this->classi[$membri[0]->classe_id]->sede),
        ];
    }

    /** Dati per il risolutore. $rotazione varia quali giorni sono più lunghi nelle diverse classi. */
    public function dati(int $rotazione = 0): array
    {
        $n = count($this->ore);
        $docenti = $docenteNo = $docenteEvita = [];
        foreach ($this->cattedre->pluck('docente', 'docente_id') as $id => $d) {
            $v = $d->vincoli_orario ?? [];
            $docenti[$id] = ['max' => $v['max_giorno'] ?? $this->regole['max_giorno'], 'consecutive' => $v['max_consecutive'] ?? $this->regole['max_consecutive'], 'buche' => $v['max_buche'] ?? $this->regole['max_buche']];
            $docenteNo[$id] = $this->no['docente'][$id] ?? [];
            $docenteEvita[$id] = $this->evita['docente'][$id] ?? [];
            $g = array_search((int) ($v['giorno_libero'] ?? 0), $this->giorni, true);
            if ($g !== false) {
                $giorno = array_fill_keys(range($g * $n, $g * $n + $n - 1), true);
                ! empty($v['libero_tassativo']) ? $docenteNo[$id] += $giorno : $docenteEvita[$id] += $giorno;
            }
        }
        $maxCattedra = [];
        foreach ($this->attivita as $a) {
            foreach ($a['cattedre'] as $k) {
                $maxCattedra[$k] = ($maxCattedra[$k] ?? 0) + 1;
            }
        }

        return [
            'attivita' => $this->attivita, 'giorni' => count($this->giorni), 'ore' => $n,
            'classeOk' => $this->spaziClassi($rotazione), 'docenteNo' => $docenteNo, 'docenteEvita' => $docenteEvita, 'aulaNo' => $this->no['aula'] ?? [],
            'aule' => $this->aule->map(fn ($a) => [$a->posti, $a->classi_insieme])->all(), 'docenti' => $docenti,
            'maxCattedra' => array_map(fn ($b) => (int) ceil($b / count($this->giorni)), $maxCattedra), 'cambioSede' => (bool) $this->regole['cambio_sede'], 'urti' => $this->urti(),
        ];
    }

    /**
     * Ore diverse che cadono nello stesso momento, se i plessi hanno scansioni orarie proprie. Vuoto se l'orario delle ore è uno solo.
     *
     * @return array<string, array<string, array<int, array<int, true>>>> orologio => altro orologio => posizione dell'ora => posizioni che si accavallano
     */
    public function urti(): array
    {
        $orologi = $this->classi->map(fn ($c) => Plesso::orologio($c->sede))->unique()->values();
        $urti = [];
        foreach ($orologi as $a) {
            foreach ($orologi as $b) {
                foreach ($a === $b ? [] : $this->ore as $i => $x) {
                    foreach ($this->ore as $j => $y) {
                        if ($i !== $j && Plesso::accavalla($a, $x, $b, $y)) {
                            $urti[$a][$b][$i][$j] = true;
                        }
                    }
                }
            }
        }

        return $urti;
    }

    /** Le classi entrano alla prima ora e non hanno buchi: si fissa quante ore fare ogni giorno e si riempiono tutte. */
    private function spaziClassi(int $rotazione): array
    {
        $n = count($this->ore);
        $ok = [];
        foreach ($this->classi->keys() as $indice => $c) {
            $liberi = [];
            foreach (array_keys($this->giorni) as $g) {
                $liberi[$g] = $this->liberiClasse($c, $g);
            }
            $lunghezza = array_map(fn () => 0, $liberi);
            $totale = 0;
            $contati = [];
            foreach ($this->attivita as $a) {
                if (! in_array($c, $a['classi'], true)) {
                    continue;
                }
                if (($a['fissa'] ?? null) !== null) {
                    if (isset($contati[$a['fissa']])) {
                        continue;
                    }
                    $contati[$a['fissa']] = true;
                    $g = intdiv($a['fissa'], $n);
                    $lunghezza[$g] = max($lunghezza[$g], (int) array_search($a['fissa'], $liberi[$g], true) + 1);
                }
                $totale += $a['durata'];
            }
            $giri = count($this->giorni);
            while (array_sum($lunghezza) < $totale) {
                $scelto = null;
                for ($i = 0; $i < $giri; $i++) {
                    $g = ($i + $indice + $rotazione) % $giri;
                    if ($lunghezza[$g] < count($liberi[$g]) && ($scelto === null || $lunghezza[$g] < $lunghezza[$scelto])) {
                        $scelto = $g;
                    }
                }
                if ($scelto === null) {
                    break;
                }
                $lunghezza[$scelto]++;
            }
            foreach ($liberi as $g => $l) {
                foreach (array_slice($l, 0, $lunghezza[$g]) as $s) {
                    $ok[$c][$s] = true;
                }
            }
        }

        return $ok;
    }

    /** Ore in cui la classe può fare lezione in un giorno, dalla prima fino alla durata scelta per quel giorno. */
    private function liberiClasse(int $c, int $g): array
    {
        $n = count($this->ore);
        $liberi = array_values(array_filter(range($g * $n, $g * $n + $n - 1), fn ($s) => empty($this->no['classe'][$c][$s])));
        $massimo = $this->classi[$c]->ore_giorni[$this->giorni[$g]] ?? null;

        return $massimo === null ? $liberi : array_slice($liberi, 0, (int) $massimo);
    }

    /** Impronta delle attività: una ricerca si può riprendere solo se nel frattempo non è cambiato nulla. */
    public function impronta(): string
    {
        return md5(json_encode([$this->attivita, $this->giorni, $this->ore, $this->no, $this->classi->map->ore_giorni->all()]));
    }

    /**
     * Problemi che renderebbero impossibile l'orario ("errore") o meritano un'occhiata ("avviso").
     *
     * @return list<array{0: string, 1: string}>
     */
    public function controlli(): array
    {
        $e = [];
        if (! $this->ore) {
            return [['errore', 'Manca la scansione oraria: definiscila in Orario, Gestione orario.']];
        }
        if (! $this->attivita) {
            return [['errore', 'Non ci sono cattedre da collocare.']];
        }
        $dati = $this->dati();
        $spazi = count($this->giorni) * count($this->ore);
        $perClasse = $perDocente = $perLocali = [];
        foreach ($this->attivita as $a) {
            foreach ($a['classi'] as $c) {
                $perClasse[$c] = ($perClasse[$c] ?? 0) + $a['durata'];
            }
            foreach ($a['docenti'] as $d) {
                $perDocente[$d] = ($perDocente[$d] ?? 0) + $a['durata'];
            }
            foreach ($a['stanze'] as $n => $s) {
                $m = $this->cattedre[$a['cattedre'][$n]];
                $adatte = array_filter($s['candidate'], fn ($id) => $this->aule[$id]->posti === null || $this->aule[$id]->posti >= $s['alunni']);
                if ($s['candidate'] && ! $adatte) {
                    $e["posti-$m->id"] = ['errore', "{$m->classe->nome}, {$m->materia->nome}: nessun locale adatto ha posto per {$s['alunni']} alunni."];
                }
                if (empty($s['ambienti']) && count($s['candidate']) && $this->aule[$s['candidate'][0]]->tipo !== 'aula') {
                    sort($s['candidate']);
                    $perLocali[implode(',', $s['candidate'])] = ($perLocali[implode(',', $s['candidate'])] ?? 0) + $a['durata'];
                }
            }
        }
        foreach ($this->classi as $c) {
            $liberi = array_sum(array_map(fn ($g) => count($this->liberiClasse($c->id, $g)), array_keys($this->giorni)));
            $ore = $perClasse[$c->id] ?? 0;
            if ($ore > $liberi) {
                $e[] = ['errore', "{$c->nome}: $ore ore da collocare ma solo $liberi disponibili."];
            } elseif ($ore !== $c->ore_settimanali) {
                $e[] = ['avviso', "{$c->nome}: le cattedre coprono $ore ore su {$c->ore_settimanali}."];
            }
            $diGruppo = $this->cattedre->filter(fn ($x) => $x->classe_id === $c->id && $x->gruppo_id && $x->tipo === 'titolare')->groupBy(fn ($x) => $x->gruppo->nome)->map->sum('ore_settimanali');
            if ($c->articolata() && $c->gruppi->map(fn ($g) => $diGruppo[$g->nome] ?? 0)->unique()->count() > 1) {
                $e[] = ['avviso', "{$c->nome}: i gruppi hanno un numero diverso di ore separate (".$c->gruppi->map(fn ($g) => $g->nome.' '.($diGruppo[$g->nome] ?? 0))->join(', ').'). Nelle ore in più gli altri studenti restano senza lezione: il calcolo le mette, se può, a fine giornata.'];
            }
            if ($this->aule->isNotEmpty() && ! $c->aula_id && $this->serveAulaFissa($c->id)) {
                $e[] = ['avviso', "{$c->nome}: aula non assegnata."];
            }
        }
        foreach ($perDocente as $id => $ore) {
            $possibili = 0;
            $n = count($this->ore);
            foreach (array_keys($this->giorni) as $g) {
                $possibili += min($dati['docenti'][$id]['max'], count(array_diff_key(array_fill_keys(range($g * $n, $g * $n + $n - 1), true), $dati['docenteNo'][$id])));
            }
            if ($ore > $possibili) {
                $e[] = ['errore', $this->cattedre->firstWhere('docente_id', $id)->docente->nominativo.": $ore ore da collocare ma con i suoi vincoli ne può fare $possibili."];
            }
        }
        foreach ($perLocali as $ids => $ore) {
            $locali = $this->aule->only(explode(',', $ids));
            $capienza = $locali->sum(fn ($a) => $a->classi_insieme * ($spazi - count($this->no['aula'][$a->id] ?? [])));
            if ($ore > $capienza) {
                $e[] = ['errore', $locali->pluck('nome')->join(', ').": servono $ore ore ma la capienza è $capienza."];
            }
        }
        array_push($e, ...$this->controlliAmbienti());
        foreach ($this->cattedre->whereNotNull('blocchi') as $c) {
            if (array_sum(array_map('intval', preg_split('/\D+/', $c->blocchi))) !== $c->ore_settimanali) {
                $e[] = ['avviso', "{$c->classe->nome}, {$c->materia->nome}: la suddivisione {$c->blocchi} non corrisponde a {$c->ore_settimanali} ore e viene ignorata."];
            }
        }

        return array_values($e);
    }

    /** Una classe che fa tutte le ore nelle aule delle materie non ha bisogno di un'aula fissa. */
    private function serveAulaFissa(int $classe): bool
    {
        if ($this->ambienti->vuoti()) {
            return true;
        }
        foreach ($this->attivita as $a) {
            foreach (in_array($classe, $a['classi'], true) ? $a['cattedre'] : [] as $n => $k) {
                if ($this->cattedre[$k]->classe_id === $classe && $this->cattedre[$k]->tipo !== 'compresenza' && ! $a['stanze'][$n]['candidate']) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Ore da fare nelle aule per materia e ore in cui quelle aule sono libere, per ogni insieme di aule.
     *
     * @return list<array{aule: list<int>, materie: list<string>, ore: int, capienza: int, utili: int, minimo: int}>
     */
    public function caricoAmbienti(): array
    {
        $gruppi = [];
        foreach ($this->attivita as $a) {
            foreach ($a['stanze'] as $n => $s) {
                if (! empty($s['ambienti'])) {
                    $adatte = array_values(array_filter($s['ambienti'], fn ($id) => $this->aule[$id]->posti === null || $this->aule[$id]->posti >= $s['alunni']));
                    sort($adatte);
                    $k = implode(',', $adatte);
                    $gruppi[$k]['aule'] = $adatte;
                    $gruppi[$k]['ore'] = ($gruppi[$k]['ore'] ?? 0) + $a['durata'];
                    $gruppi[$k]['materie'][$this->cattedre[$a['cattedre'][$n]]->materia->nome] = true;
                }
            }
        }
        // Aule condivise da gruppi diversi si guardano anche tutte insieme.
        $insiemi = array_column($gruppi, 'aule');
        foreach ($insiemi as $x) {
            do {
                $prima = count($x);
                foreach (array_column($gruppi, 'aule') as $y) {
                    $x = array_intersect($x, $y) ? array_values(array_unique([...$x, ...$y])) : $x;
                }
            } while (count($x) > $prima);
            sort($x);
            $insiemi[] = $x;
        }
        // Ore in cui almeno una classe è a scuola: le altre non servono, anche se l'aula è libera.
        $utili = $possibili = [];
        foreach ($this->spaziClassi(0) as $spazi) {
            $utili += $spazi;
        }
        foreach ($this->classi->keys() as $c) {
            foreach (array_keys($this->giorni) as $g) {
                $possibili += array_fill_keys($this->liberiClasse($c, $g), true);
            }
        }
        $libere = fn (array $aule, array $spazi) => array_sum(array_map(fn ($id) => $this->aule[$id]->classi_insieme * count(array_diff_key($spazi, $this->no['aula'][$id] ?? [])), $aule));
        $r = [];
        foreach (collect($insiemi)->unique(fn ($x) => implode(',', $x)) as $aule) {
            $dentro = array_filter($gruppi, fn ($g) => ! array_diff($g['aule'], $aule));
            $ore = array_sum(array_column($dentro, 'ore'));
            $r[] = ['aule' => $aule, 'materie' => array_keys(array_merge(...array_values(array_column($dentro, 'materie')))), 'ore' => $ore, 'capienza' => $libere($aule, $possibili), 'utili' => $libere($aule, $utili), 'minimo' => (int) ceil($ore / max(1, count($utili)))];
        }

        return $r;
    }

    private function controlliAmbienti(): array
    {
        if ($this->ambienti->vuoti()) {
            return [];
        }
        $e = [];
        foreach ($this->caricoAmbienti() as $g) {
            $nomi = $this->aule->only($g['aule'])->pluck('nome')->join(', ');
            $materie = implode(', ', $g['materie']);
            if (! $g['aule']) {
                $e[] = [Ambienti::ripiego() ? 'avviso' : 'errore', "$materie: le aule dedicate sono troppo piccole per alcune classi ({$g['ore']} ore)."];
            } elseif ($g['ore'] > $g['capienza']) {
                $e[] = [Ambienti::ripiego() ? 'avviso' : 'errore', "$materie: servono {$g['ore']} ore in $nomi, ma ce ne sono {$g['capienza']}. ".(Ambienti::ripiego() ? 'Le ore in più si fanno nell\'aula della classe.' : "Servono almeno {$g['minimo']} aule.")];
            } elseif ($g['ore'] > 0.85 * $g['utili']) {
                $e[] = ['avviso', "$materie: $nomi quasi sempre occupate ({$g['ore']} ore su {$g['utili']}). Con un'aula in più l'orario viene meglio."];
            }
        }
        $dedicate = $this->ambienti->aule();
        foreach ($this->classi->filter(fn ($c) => in_array($c->aula_id, $dedicate, true)) as $c) {
            $e[] = ['avviso', "{$c->nome}: la sua aula, {$this->aule[$c->aula_id]->nome}, è dedicata a una materia. Le aule dedicate non sono l'aula fissa di una classe."];
        }

        return $e;
    }
}
