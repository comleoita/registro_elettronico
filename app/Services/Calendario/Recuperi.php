<?php

namespace App\Services\Calendario;

use App\Models\Aula;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Contratto;
use App\Models\Docente;
use App\Models\Materia;
use App\Models\Recuperi\Prova;
use App\Models\Recuperi\Sessione;
use App\Models\Recuperi\Studente;
use App\Models\Scrutinio;
use App\Models\ScrutinioVoto;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Calendario delle prove per il giudizio sospeso (O.M. 92/2007, art. 8): le conducono i docenti della materia
 * con l'assistenza di altri docenti dello stesso Consiglio di classe.
 */
class Recuperi
{
    private const PASSO = 15;

    private const PROVE_AL_GIORNO = 2;

    private Impegni $impegni;

    private Collection $docenti;

    private Collection $contratti;

    /** @var array<int, list<int>> classe => docenti del Consiglio */
    private array $consigli = [];

    /** @var list<string> */
    private array $giorni = [];

    /** @var array<int, int> prove già assegnate a ciascun docente, per dividere il lavoro */
    private array $carico = [];

    /** Scrutini finali delle classi in cui il giudizio si può sospendere. @return array{classi: Collection, scrutini: Collection, mancano: Collection} */
    public function stato(): array
    {
        $classi = Classe::correnti()->where('ordine', 'secondo_grado')->where('anno', '<', 5)->get();
        $finale = anno_corrente()?->periodi->firstWhere('finale', true);
        $scrutini = Scrutinio::where('periodo_id', $finale?->id)->whereIn('classe_id', $classi->pluck('id'))->get()->keyBy('classe_id');

        return ['classi' => $classi, 'scrutini' => $scrutini, 'mancano' => $classi->reject(fn ($c) => $scrutini->get($c->id)?->chiuso())->values()];
    }

    /** Insufficienze da recuperare negli scrutini finali chiusi. */
    public function insufficienze(): Collection
    {
        $scrutini = $this->stato()['scrutini']->filter(fn ($s) => $s->chiuso() && ! $s->integrativo_chiuso_il);

        return ScrutinioVoto::with(['materia', 'alunno', 'scrutinio.classe'])->whereIn('scrutinio_id', $scrutini->pluck('id'))->where('definitivo', '<', 6)
            ->whereExists(fn ($q) => $q->from('scrutinio_esiti')->whereColumn('scrutinio_esiti.scrutinio_id', 'scrutinio_voti.scrutinio_id')->whereColumn('scrutinio_esiti.alunno_id', 'scrutinio_voti.alunno_id')->where('esito', 'sospeso'))
            ->get()->filter->insufficiente()->values();
    }

    /** @return array{prove: int, problemi: list<string>} */
    public function calcola(Sessione $s): array
    {
        $this->impegni = (new Impegni)->carica($s->dal, $s->al, prove: false);
        $this->giorni = Impegni::giorni($s->dal, $s->al);
        $this->docenti = Docente::where('attivo', true)->get()->keyBy('id');
        $this->contratti = Contratto::whereIn('docente_id', $this->docenti->where('tempo_determinato', true)->keys())->get()->groupBy('docente_id');
        $this->carico = [];
        $voti = $this->insufficienze();
        $cattedre = Cattedra::with(['sostituzioni', 'materia'])->whereIn('classe_id', $voti->pluck('scrutinio.classe_id')->unique())->get()->groupBy('classe_id');
        $fine = anno_corrente()->periodi->firstWhere('finale', true)->fine;
        // Il supplente in servizio alla fine delle lezioni è quello che ha dato il voto.
        $docente = fn ($c) => $c->sostituzioni->first(fn ($x) => $fine->betweenIncluded($x->dal, $x->al))?->supplente_id ?? $c->docente_id;
        $this->consigli = $cattedre->map(fn ($g) => $g->map($docente)->unique()->values()->all())->all();

        $aule = Aula::with('materie')->where('attiva', true)->whereNotNull('posti')->orderBy('posti')->get();
        $posti = fn (Aula $a) => max(1, intdiv($a->posti * $s->riempimento, 100));
        $massimo = max(1, (int) $aule->map($posti)->max());
        $gruppi = $this->gruppi($voti, $cattedre, $docente, $massimo);
        $problemi = [];
        $dopo = [];
        $risultato = [];
        foreach ($gruppi as $g) {
            $durata = $g['tipo'] === 'orale' ? $s->minuti_orale * $g['voti']->count() : $s->{'minuti_'.$g['tipo']};
            $durata = (int) ceil($durata / self::PASSO) * self::PASSO;
            [$titolari, $nomine] = $this->titolari($g);
            $locali = $aule->filter(fn ($a) => $posti($a) >= $g['voti']->count())->sortBy(fn ($a) => [$this->adatta($a, $g), $a->posti])->values();
            $posto = $locali->isEmpty() ? null : $this->colloca($s, $g, $durata, $titolari, $locali, $dopo);
            $nome = "{$g['materia']->nome}, ".mb_strtolower(etichetta('tipi_prova', $g['tipo'])).' ('.$g['voti']->pluck('scrutinio.classe.nome')->unique()->join(', ').')';
            if (! $posto) {
                $problemi[] = "$nome: nessuno spazio con aula, docenti e studenti liberi. Allunga il periodo o l'orario, oppure aggiungi la prova a mano.";

                continue;
            }
            foreach ($g['voti'] as $v) {
                $dopo[$v->id] = [$posto['giorno'], $posto['a']];
            }
            $risultato[] = $posto + ['gruppo' => $g, 'titolari' => $titolari, 'nomine' => $nomine];
        }
        foreach ($voti->whereNull('prova')->groupBy('scrutinio.classe.nome') as $classe => $x) {
            $problemi[] = "$classe: manca il tipo di prova per ".$x->pluck('materia.nome')->unique()->join(', ').'. È stata prevista una prova scritta.';
        }
        DB::transaction(function () use ($s, $risultato, $problemi) {
            $s->prove()->reorder()->get()->each->delete();
            foreach ($risultato as $r) {
                $this->salva($s, $r);
            }
            $s->update(['problemi' => $problemi, 'calcolata_il' => now(), 'pubblicata_il' => null]);
        });

        return ['prove' => count($risultato), 'problemi' => $problemi];
    }

    /**
     * Scritte e pratiche si fanno insieme per anno di corso, finché bastano i posti, senza dividere una classe;
     * gli orali classe per classe. Prima le prove più numerose; gli orali per ultimi, dopo gli scritti.
     */
    private function gruppi(Collection $voti, Collection $cattedre, callable $docente, int $massimo): Collection
    {
        $gruppi = collect();
        $parti = $voti->flatMap(fn ($v) => array_map(fn ($t) => [$t, $v], match ($v->prova) {
            'scritta_orale' => ['scritta', 'orale'], null => ['scritta'], default => [$v->prova]
        }));
        foreach ($parti->groupBy(fn ($x) => $x[0].'-'.$x[1]->materia_id.'-'.($x[0] === 'orale' ? 'c'.$x[1]->scrutinio->classe_id : $x[1]->scrutinio->classe->anno)) as $insieme) {
            $tipo = $insieme[0][0];
            $blocco = collect();
            $chiudi = function () use (&$blocco, &$gruppi, $tipo, $insieme, $cattedre, $docente) {
                if ($blocco->isNotEmpty()) {
                    $gruppi->push(['tipo' => $tipo, 'materia' => $insieme[0][1]->materia, 'voti' => $blocco, 'classi' => $blocco->pluck('scrutinio.classe_id')->unique()->values()->all(),
                        'docenti' => $blocco->map(fn ($v) => ($cattedre[$v->scrutinio->classe_id] ?? collect())->first(fn ($c) => $c->materia_id === $v->materia_id && $c->tipo !== 'sostegno' && $c->riguarda($v->alunno)))->filter()->map($docente)->unique()->values()->all()]);
                }
                $blocco = collect();
            };
            foreach ($insieme->map(fn ($x) => $x[1])->groupBy('scrutinio.classe_id') as $classe) {
                foreach ($classe->chunk($massimo) as $pezzo) {
                    if ($blocco->count() + $pezzo->count() > $massimo) {
                        $chiudi();
                    }
                    $blocco = $blocco->concat($pezzo);
                }
            }
            $chiudi();
        }

        return $gruppi->sortBy(fn ($g) => [$g['tipo'] === 'orale' ? 1 : 0, -$g['voti']->count()])->values();
    }

    /** I laboratori adatti alla materia per le prove pratiche, le aule normali per le altre. */
    private function adatta(Aula $a, array $g): int
    {
        $suo = $a->materie->contains('id', $g['materia']->id);

        return $g['tipo'] === 'pratica' ? ($suo ? 0 : 1) : ($a->tipo === 'aula' ? 0 : 1);
    }

    /** Vero se quel giorno il docente ha un contratto e non è assente. */
    private function disponibile(int $docente, string $giorno): bool
    {
        $d = $this->docenti->get($docente);
        // Un'assenza occupa tutto il giorno, dal primo minuto.
        if (! $d || ! $this->impegni->libera("d$docente", $giorno, 0, 1)) {
            return false;
        }

        return ! $d->tempo_determinato || ($this->contratti[$docente] ?? collect())->contains(fn ($c) => Carbon::parse($giorno)->betweenIncluded($c->dal, $c->al));
    }

    /** Docenti della materia; chi manca per tutto il periodo ha un sostituto proposto, che la dirigenza deve confermare. */
    private function titolari(array $g): array
    {
        $titolari = $nomine = [];
        foreach ($g['docenti'] as $id) {
            if (collect($this->giorni)->contains(fn ($x) => $this->disponibile($id, $x))) {
                $titolari[] = $id;

                continue;
            }
            $sostituto = $this->sostituto($g, [...$g['docenti'], ...$titolari]);
            $d = $this->docenti->get($id);
            $motivo = ! $d || ($d->tempo_determinato && ! ($this->contratti[$id] ?? collect())->contains(fn ($c) => $c->al >= Carbon::parse($this->giorni[0] ?? today()))) ? 'contratto scaduto' : 'assente nel periodo delle prove';
            if ($sostituto) {
                $titolari[] = $sostituto[0];
                $nomine[$sostituto[0]] = ['al_posto_di_id' => $id, 'motivo' => ucfirst("$motivo; proposto ").$sostituto[1]];
            }
        }
        if (! $titolari && $sostituto = $this->sostituto($g, [])) {
            $titolari[] = $sostituto[0];
            $nomine[$sostituto[0]] = ['al_posto_di_id' => null, 'motivo' => 'Nessun docente della materia; proposto '.$sostituto[1]];
        }

        return [$titolari, $nomine];
    }

    /** Prima chi ha la stessa classe di concorso, poi chiunque: a parità, chi è già nel Consiglio e chi ha meno prove. @return array{int, string}|null */
    public function sostituto(array $g, array $esclusi): ?array
    {
        $concorso = Cattedra::where('materia_id', $g['materia']->id)->whereIn('classe_id', $g['classi'])->whereNotNull('classe_concorso_id')->pluck('classe_concorso_id')
            ->concat($this->docenti->only($g['docenti'])->pluck('classe_concorso_id'))->filter()->unique();
        $consiglio = collect($g['classi'])->flatMap(fn ($c) => $this->consigli[$c] ?? []);
        $liberi = $this->docenti->reject(fn ($d) => in_array($d->id, $esclusi, true))->filter(fn ($d) => collect($this->giorni)->contains(fn ($x) => $this->disponibile($d->id, $x)))
            ->sortBy(fn ($d) => [$concorso->contains($d->classe_concorso_id) ? 0 : 1, $consiglio->contains($d->id) ? 0 : 1, $this->carico[$d->id] ?? 0, $d->cognome])->first();

        return $liberi ? [$liberi->id, $concorso->contains($liberi->classe_concorso_id) ? 'perché ha la stessa classe di concorso' : 'perché nessuno con la stessa classe di concorso è disponibile'] : null;
    }

    /** Primo giorno e ora in cui sono liberi aula, studenti e docenti, con gli assistenti che servono. */
    private function colloca(Sessione $s, array $g, int $durata, array $titolari, Collection $locali, array $dopo): ?array
    {
        $studenti = $g['voti']->map(fn ($v) => "s{$v->alunno_id}")->unique()->values();
        $inizio = Impegni::minuti($s->ora_inizio);
        $chiude = Impegni::minuti($s->ora_fine);
        foreach ($this->giorni as $giorno) {
            if ($studenti->contains(fn ($x) => $this->impegni->quanti($x, $giorno) >= self::PROVE_AL_GIORNO) || collect($titolari)->contains(fn ($d) => ! $this->disponibile($d, $giorno))) {
                continue;
            }
            // Una prova orale viene dopo la scritta degli stessi studenti.
            $da = $inizio;
            foreach ($g['tipo'] === 'orale' ? $g['voti'] : [] as $v) {
                if (isset($dopo[$v->id])) {
                    $da = $dopo[$v->id][0] > $giorno ? $chiude : ($dopo[$v->id][0] === $giorno ? max($da, $dopo[$v->id][1]) : $da);
                }
            }
            for ($t = $da; $t + $durata <= $chiude; $t += self::PASSO) {
                if (! $this->impegni->libere([...$studenti, ...array_map(fn ($d) => "d$d", $titolari)], $giorno, $t, $t + $durata)) {
                    continue;
                }
                $aula = $locali->first(fn ($a) => $this->impegni->libera("a{$a->id}", $giorno, $t, $t + $durata));
                $assistenti = $aula ? $this->assistenti($g['classi'], $titolari, $giorno, $t, $t + $durata, $s->docenti_minimi) : null;
                if ($assistenti !== null) {
                    $tutti = [...$titolari, ...$assistenti];
                    $this->impegni->occupa([...$studenti, "a{$aula->id}", ...array_map(fn ($d) => "d$d", $tutti)], $giorno, $t, $t + $durata);
                    foreach ($tutti as $d) {
                        $this->carico[$d] = ($this->carico[$d] ?? 0) + 1;
                    }

                    return ['giorno' => $giorno, 'da' => $t, 'a' => $t + $durata, 'aula' => $aula->id, 'assistenti' => $assistenti];
                }
            }
        }

        return null;
    }

    /** Per ogni classe servono almeno due docenti: chi conduce la prova e altri del suo Consiglio. @return list<int>|null */
    private function assistenti(array $classi, array $titolari, string $giorno, int $da, int $a, int $minimo): ?array
    {
        $scelti = [];
        foreach ($classi as $c) {
            $consiglio = $this->consigli[$c] ?? [];
            // Il sostituto conta come docente della prova anche se viene da un altro Consiglio.
            $presenti = count(array_intersect([...$titolari, ...$scelti], $consiglio));
            $presenti = max($presenti, min(1, count($titolari)));
            $liberi = collect($consiglio)->diff([...$titolari, ...$scelti])->filter(fn ($d) => $this->disponibile($d, $giorno) && $this->impegni->libera("d$d", $giorno, $da, $a))->sortBy(fn ($d) => $this->carico[$d] ?? 0);
            foreach ($liberi as $d) {
                if ($presenti >= $minimo) {
                    break;
                }
                $scelti[] = $d;
                $presenti++;
            }
            if ($presenti < $minimo) {
                return null;
            }
        }

        return $scelti;
    }

    private function salva(Sessione $s, array $r): void
    {
        $p = $s->prove()->create(['materia_id' => $r['gruppo']['materia']->id, 'tipo' => $r['gruppo']['tipo'], 'data' => $r['giorno'], 'inizio' => Impegni::ora($r['da']), 'fine' => Impegni::ora($r['a']), 'aula_id' => $r['aula']]);
        foreach ($r['gruppo']['voti'] as $v) {
            $p->studenti()->create(['scrutinio_voto_id' => $v->id, 'alunno_id' => $v->alunno_id, 'classe_id' => $v->scrutinio->classe_id]);
        }
        foreach ($r['titolari'] as $d) {
            $p->docenti()->create(['docente_id' => $d, 'ruolo' => isset($r['nomine'][$d]) ? 'sostituto' : 'titolare', 'confermato' => ! isset($r['nomine'][$d])] + ($r['nomine'][$d] ?? []));
        }
        foreach ($r['assistenti'] as $d) {
            $p->docenti()->create(['docente_id' => $d, 'ruolo' => 'assistente']);
        }
    }

    /** Sovrapposizioni e mancanze di una prova spostata a mano. @return list<string> */
    public function controlla(Prova $p): array
    {
        $p->load(['docenti.docente', 'studenti.alunno', 'studenti.classe', 'aula', 'materia']);
        $g = $p->data->format('Y-m-d');
        [$da, $a] = [Impegni::minuti($p->inizio), Impegni::minuti($p->fine)];
        $impegni = (new Impegni)->carica($p->data, $p->data, prove: false);
        foreach (Prova::with(['docenti', 'studenti'])->where('data', $g)->whereKeyNot($p->id)->get() as $x) {
            $impegni->occupa([...$x->docenti->map(fn ($d) => "d{$d->docente_id}"), ...$x->studenti->map(fn ($s) => "s{$s->alunno_id}"), "a{$x->aula_id}"], $g, Impegni::minuti($x->inizio), Impegni::minuti($x->fine));
        }
        $errori = [];
        foreach ($p->docenti as $d) {
            if (! $d->docente->inServizio($g)) {
                $errori[] = "{$d->docente->nominativo} quel giorno non è in servizio.";
            } elseif (! $impegni->libera("d{$d->docente_id}", $g, $da, $a)) {
                $errori[] = "{$d->docente->nominativo} ha già un impegno o un'assenza.";
            }
        }
        $occupati = $p->studenti->reject(fn ($s) => $impegni->libera("s{$s->alunno_id}", $g, $da, $a));
        if ($occupati->isNotEmpty()) {
            $errori[] = 'Studenti con un\'altra prova alla stessa ora: '.$occupati->map(fn ($s) => $s->alunno->nominativo)->join(', ').'.';
        }
        if ($p->aula_id && ! $impegni->libera("a{$p->aula_id}", $g, $da, $a)) {
            $errori[] = "{$p->aula->nome} è già occupata.";
        }
        if ($p->aula?->posti && $p->aula->posti < $p->studenti->count()) {
            $errori[] = "{$p->aula->nome} ha {$p->aula->posti} posti per {$p->studenti->count()} studenti.";
        }
        foreach ($p->studenti->pluck('classe')->unique('id') as $c) {
            $consiglio = Cattedra::where('classe_id', $c->id)->with('sostituzioni')->get()->flatMap(fn ($x) => [$x->docente_id, ...$x->sostituzioni->pluck('supplente_id')]);
            $presenti = $p->docenti->filter(fn ($d) => $d->ruolo !== 'assistente' || $consiglio->contains($d->docente_id))->count();
            if ($presenti < 2) {
                $errori[] = "Per la {$c->nome} servono almeno due docenti, di cui uno del Consiglio di classe come assistente.";
            }
        }

        return $errori;
    }

    /** Voto che il Consiglio trova proposto nello scrutinio differito: la media delle prove sostenute. @return array<int, array{voto: ?int, testo: string}> */
    public function proposte(Collection $voti): array
    {
        return Studente::with('prova')->whereIn('scrutinio_voto_id', $voti->pluck('id'))->get()->groupBy('scrutinio_voto_id')->map(function ($g) {
            $con = $g->whereNotNull('voto');

            return ['voto' => $con->isEmpty() || $con->count() < $g->count() ? null : max(1, (int) floor($con->avg('voto') + 0.5)),
                'testo' => $g->map(fn ($x) => etichetta('tipi_prova', $x->prova->tipo).': '.($x->voto ?? ($x->presente === false ? 'assente' : 'da valutare')))->join(', ')];
        })->all();
    }
}
