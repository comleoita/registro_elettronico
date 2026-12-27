<?php

namespace App\Services;

use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\Attivita;
use App\Models\Classe;
use App\Models\FormazioneLavoro;
use App\Models\Fsl\Giornata;
use App\Models\Fsl\Obiettivo;
use App\Models\Fsl\Percorso;
use App\Models\Incarico;
use App\Models\Indirizzo;
use App\Models\Iscrizione;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DocumentoPdf;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * Formazione scuola-lavoro (FSL, ex PCTO): ore, monte ore dell'indirizzo, attività e percorsi.
 * Pagine, stampe, interfacce e lavori automatici usano questi metodi; i permessi stanno in HaPermessi.
 */
class ScuolaLavoro
{
    public const STATI = ['completo' => 'Completo', 'in_linea' => 'In linea', 'indietro' => 'Indietro', 'da_definire' => 'Monte ore da definire'];

    // --- Anni e classi

    /** Anno scolastico di una data: inizia il 1° settembre. */
    public static function primoAnno(CarbonInterface $d): int
    {
        return $d->month >= 9 ? $d->year : $d->year - 1;
    }

    public static function annoDi(CarbonInterface $d): string
    {
        $y = self::primoAnno($d);

        return $y.'/'.substr((string) ($y + 1), 2);
    }

    /** Le ore contano negli ultimi tre anni del secondo grado: dal terzo, o dal secondo nei percorsi di quattro anni. */
    private static function primoUtile(?Indirizzo $i): int
    {
        return max(1, ($i?->durata() ?? 5) - 2);
    }

    public function nelTriennio(Classe $c): bool
    {
        return $c->ordine === 'secondo_grado' && $c->anno >= self::primoUtile($c->indirizzoStudio);
    }

    /** Classi del triennio nell'anno in corso. @return Collection<int, Classe> */
    public function classi(?Closure $filtro = null): Collection
    {
        return Classe::correnti()->where('ordine', 'secondo_grado')->when($filtro, $filtro)->with(['indirizzoStudio', 'coordinatore', 'annoScolastico'])->get()->filter(fn ($c) => $this->nelTriennio($c))->values();
    }

    /**
     * Classe frequentata in una data e se in quel momento le ore contano. Una sola lettura per tutti gli studenti.
     * Se per quell'anno il registro non ha iscrizioni (altra scuola, anni precedenti) le ore contano.
     *
     * @return Closure(int, CarbonInterface): array{classe_id: ?int, nel_triennio: bool}
     */
    public function collocazioni(iterable $alunni): Closure
    {
        $iscrizioni = Iscrizione::with(['classe.annoScolastico', 'classe.indirizzoStudio'])->whereIn('alunno_id', collect($alunni))->orderByDesc('dal')->orderByDesc('id')->get()->groupBy('alunno_id');

        return function (int $alunno, CarbonInterface $data) use ($iscrizioni) {
            $y = self::primoAnno($data);
            $sue = ($iscrizioni[$alunno] ?? collect())->filter(fn ($i) => self::primoAnno($i->classe->annoScolastico->inizio) === $y);
            $c = ($sue->first(fn ($i) => $i->dal <= $data) ?? $sue->last())?->classe;

            return ['classe_id' => $c?->id, 'nel_triennio' => ! $c || $this->nelTriennio($c)];
        };
    }

    // --- Monte ore

    /** Ore minime di legge per il tipo di indirizzo, prima delle scelte della scuola. */
    public function minimoDiLegge(?Indirizzo $i): ?int
    {
        foreach (config('registro.ore_fsl') as $gruppo => $ore) {
            if ($i && str_starts_with((string) $i->gruppo, $gruppo)) {
                return $ore;
            }
        }

        return null;
    }

    public function minimo(?Indirizzo $i): ?int
    {
        return $i?->ore_fsl ?? $this->minimoDiLegge($i);
    }

    /** @return array{ore: ?int, minuti: int, percentuale: ?int, stato: string, mancano: int} */
    public function situazione(int $minuti, ?int $ore, Classe $classe): array
    {
        if (! $ore) {
            return ['ore' => null, 'minuti' => $minuti, 'percentuale' => null, 'stato' => 'da_definire', 'mancano' => 0];
        }
        $percentuale = (int) floor($minuti / ($ore * 60) * 100);
        // Un terzo per ogni anno già concluso: in quarta il 33%, in quinta il 66%.
        $atteso = (int) floor(max(0, $classe->anno - self::primoUtile($classe->indirizzoStudio)) / 3 * 100);

        return ['ore' => $ore, 'minuti' => $minuti, 'percentuale' => $percentuale, 'mancano' => max(0, (int) ceil($ore * 60 - $minuti)),
            'stato' => $percentuale >= 100 ? 'completo' : ($percentuale < $atteso ? 'indietro' : 'in_linea')];
    }

    /**
     * Situazione di ogni studente delle classi indicate, con lo stesso numero di letture per una classe o per tutta la scuola.
     * Per una classe di un anno passato valgono le ore fino alla fine di quell'anno.
     *
     * @param  Collection<int, Classe>  $classi  dello stesso anno scolastico
     * @return Collection<int, Collection<int, array>> per classe: alunno, anni (anno => minuti) e i dati di situazione()
     */
    public function quadro(Collection $classi): Collection
    {
        if ($classi->isEmpty()) {
            return collect();
        }
        $classi = $classi->keyBy('id');
        $anno = $classi->first()->annoScolastico;
        $fine = $anno->fine->copy()->setDate(self::primoAnno($anno->inizio) + 1, 8, 31);
        $giorno = min(today(), $anno->fine)->format('Y-m-d');
        $iscrizioni = Iscrizione::with(['alunno', 'gruppo.indirizzoStudio'])->whereIn('classe_id', $classi->keys())->where('dal', '<=', $giorno)->where(fn ($q) => $q->whereNull('al')->orWhere('al', '>=', $giorno))
            ->get()->sortBy(fn ($i) => $i->alunno->nominativo, SORT_NATURAL | SORT_FLAG_CASE)->unique('alunno_id');
        $ids = $iscrizioni->pluck('alunno_id');
        $ore = $this->minutiPerAnno($ids, $fine);
        $obiettivi = Obiettivo::whereIn('alunno_id', $ids)->pluck('ore', 'alunno_id');

        return $iscrizioni->map(function ($i) use ($classi, $ore, $obiettivi) {
            $classe = $classi[$i->classe_id];
            $anni = $ore[$i->alunno_id] ?? collect();

            return ['classe_id' => $classe->id, 'alunno' => $i->alunno, 'gruppo' => $i->gruppo?->nome, 'anni' => $anni, 'personale' => isset($obiettivi[$i->alunno_id])]
                + $this->situazione((int) $anni->sum(), $obiettivi[$i->alunno_id] ?? $this->minimo($i->gruppo?->indirizzoStudio ?? $classe->indirizzoStudio), $classe);
        })->groupBy('classe_id')->map->values();
    }

    /** @return Collection<int, Collection<string, int>> alunno => anno scolastico => minuti validi */
    private function minutiPerAnno(Collection $alunni, ?CarbonInterface $fino = null): Collection
    {
        return FormazioneLavoro::whereIn('alunno_id', $alunni)->where('nel_triennio', true)->when($fino, fn ($q) => $q->where('dal', '<=', $fino->format('Y-m-d')))
            ->orderBy('dal')->get(['id', 'alunno_id', 'dal', 'minuti'])->groupBy('alunno_id')->map(fn ($r) => $r->groupBy('anno')->map(fn ($x) => (int) $x->sum('minuti')));
    }

    /** Riassunto per classe: studenti, completi, indietro, percentuale media e referenti. */
    public function sintesi(Collection $classi): Collection
    {
        $quadro = $this->quadro($classi);
        $referenti = Incarico::attivi()->with('user')->where('tipo', 'fsl_classe')->whereIn('classe_id', $classi->pluck('id'))->get()->groupBy('classe_id');

        return $classi->map(function (Classe $c) use ($quadro, $referenti) {
            $r = $quadro[$c->id] ?? collect();

            return ['classe' => $c, 'studenti' => $r->count(), 'ore' => $r->pluck('ore')->filter()->unique()->sort()->values(), 'completi' => $r->where('stato', 'completo')->count(), 'indietro' => $r->where('stato', 'indietro')->count(),
                'da_definire' => $r->where('stato', 'da_definire')->count(), 'media' => $r->whereNotNull('percentuale')->isEmpty() ? null : (int) round($r->whereNotNull('percentuale')->avg(fn ($x) => min(100, $x['percentuale']))),
                'referenti' => ($referenti[$c->id] ?? collect())->map(fn ($i) => $i->user->nominativo)];
        });
    }

    /** Situazione di un solo studente nella classe attuale; null se non è negli ultimi tre anni e non ha ore. */
    public function alunno(Alunno $a): ?array
    {
        $i = $a->iscrizioneCorrente;
        $minuti = (int) $a->formazioneLavoro->where('nel_triennio', true)->sum('minuti');
        if (! $i || (! $this->nelTriennio($i->classe) && ! $a->formazioneLavoro->count())) {
            return null;
        }
        $o = Obiettivo::firstWhere('alunno_id', $a->id);

        return $this->situazione($minuti, $o?->ore ?? $this->minimo($i->gruppo?->indirizzoStudio ?? $i->classe->indirizzoStudio), $i->classe) + ['obiettivo' => $o, 'triennio' => $this->nelTriennio($i->classe)];
    }

    // --- Ore inserite a mano

    /**
     * Le stesse ore per più studenti. Chi ha già la stessa attività nello stesso periodo si salta.
     *
     * @param  array{tipo: string, titolo: string, ente?: ?string, dal: string, al: string, ore: float|string, note?: ?string}  $dati
     * @return array{create: int, saltate: int, fuori: int} fuori: registrate, ma prima del triennio
     */
    public function aggiungi(iterable $alunni, array $dati, ?User $autore): array
    {
        $ids = collect($alunni)->unique()->values();
        $dove = $this->collocazioni($ids);
        $dal = Carbon::parse($dati['dal']);
        $gia = FormazioneLavoro::whereIn('alunno_id', $ids)->where(['titolo' => $dati['titolo'], 'tipo' => $dati['tipo'], 'dal' => $dal->format('Y-m-d'), 'al' => Carbon::parse($dati['al'])->format('Y-m-d')])->pluck('alunno_id');
        $fuori = 0;
        DB::transaction(function () use ($ids, $gia, $dati, $dove, $dal, $autore, &$fuori) {
            foreach ($ids->diff($gia) as $id) {
                $f = FormazioneLavoro::create(['alunno_id' => $id, 'autore_id' => $autore?->id] + $dati + $dove($id, $dal));
                $fuori += $f->nel_triennio ? 0 : 1;
            }
        });

        return ['create' => $ids->diff($gia)->count(), 'saltate' => $gia->count(), 'fuori' => $fuori];
    }

    // --- Attività extrascolastiche

    /** Il docente referente conferma chi riceve le ore fisse. Una seconda conferma sostituisce la prima. */
    public function conferma(Attivita $a, iterable $alunni, User $u): int
    {
        return DB::transaction(function () use ($a, $alunni, $u) {
            $validi = $a->alunni()->wherePivotNull('ritirato_il')->whereIn('alunni.id', collect($alunni))->pluck('alunni.id');
            DB::table('attivita_alunno')->where('attivita_id', $a->id)->update(['fsl_confermato' => false]);
            DB::table('attivita_alunno')->where('attivita_id', $a->id)->whereIn('alunno_id', $validi)->update(['fsl_confermato' => true]);
            $a->update(['fsl_confermata_il' => now(), 'fsl_confermata_da' => $u->id]);

            return $a->fsl_righe;
        });
    }

    public function annullaConferma(Attivita $a): void
    {
        DB::transaction(function () use ($a) {
            DB::table('attivita_alunno')->where('attivita_id', $a->id)->update(['fsl_confermato' => false]);
            $a->update(['fsl_confermata_il' => null, 'fsl_confermata_da' => null]);
        });
    }

    /**
     * Allinea le ore degli studenti a presenze, iscrizioni e conferma dell'attività: si può ripetere senza creare doppioni.
     * Parte da sola quando si salvano l'attività o un incontro (vedi Attivita e Incontro).
     */
    public function sincronizza(Attivita $a): int
    {
        return DB::transaction(function () use ($a) {
            $dovute = match ($a->fsl_modo) {
                'forfait' => $a->fsl_confermata_il && $a->fsl_ore ? $this->forfait($a) : [],
                'presenza' => $this->perPresenza($a),
                default => [],
            };
            $righe = FormazioneLavoro::where('attivita_id', $a->id)->get()->keyBy('alunno_id');
            $righe->reject(fn ($f, $id) => isset($dovute[$id]))->each->delete();
            foreach ($dovute as $id => $d) {
                $f = $righe[$id] ?? new FormazioneLavoro(['attivita_id' => $a->id, 'alunno_id' => $id]);
                $f->fill($d + ['titolo' => $a->titolo, 'tipo' => 'interna', 'nel_triennio' => true]);
                if ($f->isDirty()) {
                    $f->save();
                }
            }

            return count($dovute);
        });
    }

    /** @return array<int, array> per studente del triennio confermato e non ritirato */
    private function forfait(Attivita $a): array
    {
        $ids = DB::table('attivita_alunno')->where('attivita_id', $a->id)->where('fsl_confermato', true)->whereNull('ritirato_il')->pluck('alunno_id');
        $dove = $this->collocazioni($ids);

        return $ids->mapWithKeys(fn ($id) => [$id => $dove($id, $a->dal)])->filter(fn ($d) => $d['nel_triennio'] && $d['classe_id'])
            ->map(fn ($d) => $d + ['dal' => $a->dal, 'al' => $a->al, 'minuti' => $a->fsl_ore * 60])->all();
    }

    /** Somma dei minuti di presenza registrati, solo per gli incontri in cui lo studente era nel triennio. */
    private function perPresenza(Attivita $a): array
    {
        $incontri = $a->incontri()->whereNotNull('registrato_il')->with('presenze')->get();
        $alunni = $a->alunni()->get()->keyBy('id');
        $dove = $this->collocazioni($alunni->keys());
        $dovute = [];
        foreach ($incontri as $i) {
            foreach ($i->presenze as $p) {
                if ($p->minuti < 1 || ! isset($alunni[$p->alunno_id]) || ! $i->riguarda($alunni[$p->alunno_id])) {
                    continue;
                }
                $d = $dove($p->alunno_id, $i->data);
                if (! $d['nel_triennio'] || ! $d['classe_id']) {
                    continue;
                }
                $prima = $dovute[$p->alunno_id] ?? null;
                $dovute[$p->alunno_id] = ['classe_id' => $d['classe_id'], 'dal' => $prima['dal'] ?? $i->data, 'al' => $i->data, 'minuti' => ($prima['minuti'] ?? 0) + $p->minuti];
            }
        }

        return $dovute;
    }

    // --- Percorsi presso le strutture

    /** Porta nel monte ore le presenze convalidate del percorso, o le toglie se non è riconosciuto. */
    public function aggiornaPercorso(Percorso $p): void
    {
        $giornate = $p->giornate()->whereNotNull('convalidata_il')->get();
        $f = FormazioneLavoro::firstWhere('percorso_id', $p->id);
        if ($giornate->isEmpty() || ! $p->riconosciuto) {
            $f?->delete();

            return;
        }
        $f ??= new FormazioneLavoro(['percorso_id' => $p->id, 'alunno_id' => $p->alunno_id, 'tipo' => 'struttura', 'autore_id' => $p->autore_id]);
        $f->fill(['titolo' => $p->titolo, 'ente' => $p->convenzione->struttura->nome, 'dal' => $giornate->min('data'), 'al' => $giornate->max('data'), 'minuti' => $giornate->sum('minuti')])->save();
    }

    public function convalida(Percorso $p, User $u, ?Giornata $solo = null): int
    {
        return DB::transaction(function () use ($p, $u, $solo) {
            $da = $p->giornate()->whereNull('convalidata_il')->when($solo, fn ($q) => $q->whereKey($solo->id))->get();
            $da->each->update(['convalidata_il' => now(), 'convalidata_da' => $u->id]);
            $this->aggiornaPercorso($p);

            return $da->count();
        });
    }

    /** Promemoria sul percorso: non bloccano, ma vanno risolti. @return list<string> */
    public function avvisi(Percorso $p): array
    {
        $c = $p->convenzione;
        $s = $c->struttura;
        $avvisi = [];
        if (! $p->chiuso_il && ! $p->firmata) {
            $avvisi[] = 'Manca il patto formativo firmato.';
        }
        if (! $p->chiuso_il && ! FormazioneLavoro::where('alunno_id', $p->alunno_id)->where('tipo', 'sicurezza')->exists()) {
            $avvisi[] = 'Non risulta la formazione sulla sicurezza: va completata prima dell\'inizio.';
        }
        if (! $c->documenti->contains(fn ($d) => $d->tipo === 'rischi' && ! $d->sostituito_il)) {
            $avvisi[] = 'Alla convenzione non è allegata la valutazione dei rischi della struttura.';
        }
        if ($p->al > $c->al) {
            $avvisi[] = 'La convenzione finisce il '.$c->al->format('d/m/Y').', prima del percorso.';
        }
        if (! $p->chiuso_il && $s->rischio) {
            $insieme = Percorso::whereNull('chiuso_il')->where('tutor_esterno', $p->tutor_esterno)->whereRelation('convenzione', 'struttura_id', $s->id)->where('dal', '<=', $p->al->format('Y-m-d'))->where('al', '>=', $p->dal->format('Y-m-d'))->count();
            [$nome, $massimo] = $s::RISCHI[$s->rischio];
            if ($insieme > $massimo) {
                $avvisi[] = "{$p->tutor_esterno} segue $insieme studenti nello stesso periodo: con rischio ".mb_strtolower($nome)." il massimo è $massimo.";
            }
        }
        if (($p->chiuso_il || $p->al < today()) && $p->frequenza() < Percorso::VALIDITA) {
            $avvisi[] = "Ha frequentato il {$p->frequenza()}% delle ore previste: per la validità ne servono almeno i tre quarti.";
        }

        return $avvisi;
    }

    // --- Documento del 15 maggio

    /** Attività della classe nel triennio, senza nomi né numeri di studenti: il documento viene pubblicato. */
    public function perDocumento(Classe $classe): HtmlString
    {
        $ids = $classe->alunniIl(min(today(), $classe->annoScolastico->fine))->pluck('id');
        $righe = FormazioneLavoro::whereIn('alunno_id', $ids)->where('nel_triennio', true)->where('tipo', '!=', 'riconosciuta')->orderBy('dal')->get()
            ->groupBy(fn ($f) => $f->anno.'|'.mb_strtolower($f->titolo).'|'.$f->tipo)->map(fn ($g) => [$g[0]->anno, $g[0]->titolo, FormazioneLavoro::TIPI[$g[0]->tipo], self::ore($g->max('minuti'))]);
        if ($righe->isEmpty()) {
            return new HtmlString('<p>Nessuna attività di formazione scuola-lavoro registrata.</p>');
        }
        $minimi = $classe->loadMissing(['gruppi.indirizzoStudio', 'indirizzoStudio'])->articolata() ? $classe->gruppi->map(fn ($g) => $this->minimo($g->indirizzoStudio)) : collect([$this->minimo($classe->indirizzoStudio)]);
        $ore = $minimi->filter()->unique()->sort()->join(' o ');

        return new HtmlString(($ore ? "<p>Monte ore minimo nel triennio: $ore ore (art. 1, comma 784, L. 145/2018).</p>" : '').'<table><tbody><tr><th>Anno</th><th>Attività</th><th>Tipo</th><th>Ore, fino a</th></tr>'
            .$righe->map(fn ($r) => '<tr>'.collect($r)->map(fn ($x) => '<td>'.e($x).'</td>')->join('').'</tr>')->join('').'</tbody></table>');
    }

    /** Riepilogo della classe per la stampa e per l'archivio dei registri. */
    public function pdfClasse(Classe $classe): DocumentoPdf
    {
        $classe->loadMissing(['indirizzoStudio', 'annoScolastico', 'coordinatore']);
        $righe = $this->quadro(collect([$classe]))->first() ?? collect();
        $fine = $classe->annoScolastico->fine->copy()->setDate(self::primoAnno($classe->annoScolastico->inizio) + 1, 8, 31);

        return Pdf::loadView('pdf.fsl.classe', ['classe' => $classe, 'righe' => $righe, 'anni' => $righe->flatMap(fn ($r) => $r['anni']->keys())->unique()->sort()->values(),
            'attivita' => FormazioneLavoro::whereIn('alunno_id', $righe->pluck('alunno.id'))->where('dal', '<=', $fine->format('Y-m-d'))->orderBy('dal')->get()->groupBy('alunno_id')])->setPaper('a4');
    }

    // --- Utilità

    /** Minuti come ore: 90 diventa "1,5". */
    public static function ore(int|float $minuti): string
    {
        return rtrim(rtrim(number_format($minuti / 60, 2, ',', '.'), '0'), ',');
    }

    /** Righe per l'esportazione completa: una per attività e studente. */
    public function righe(Collection $classi, ?AnnoScolastico $anno = null): Collection
    {
        $iscritti = Iscrizione::whereIn('classe_id', $classi->pluck('id'))->where(fn ($q) => $q->whereNull('al')->orWhere('al', '>=', today()->format('Y-m-d')))->pluck('classe_id', 'alunno_id');

        return FormazioneLavoro::with(['alunno', 'percorso.convenzione.struttura', 'percorso.tutor'])->whereIn('alunno_id', $iscritti->keys())
            ->when($anno, fn ($q) => $q->whereBetween('dal', [self::primoAnno($anno->inizio).'-09-01', (self::primoAnno($anno->inizio) + 1).'-08-31']))->get()
            ->sortBy(fn ($f) => $f->alunno->nominativo.$f->dal->format('Ymd'))->values()->each(fn ($f) => $f->setRelation('classe', $classi->firstWhere('id', $iscritti[$f->alunno_id])));
    }
}
