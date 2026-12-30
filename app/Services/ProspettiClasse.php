<?php

namespace App\Services;

use App\Models\Alunno;
use App\Models\Chiusura;
use App\Models\Classe;
use App\Models\EventoPresenza;
use App\Models\PeriodoEstero;
use App\Models\PresenzaOra;
use App\Models\User;
use App\Models\Voto;
use App\Support\Valutazione;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Prospetti di classe: assenze giorno per giorno, assenze in un intervallo e pagellina dei voti. */
class ProspettiClasse
{
    /** Sigle dei tipi di presenza più comuni; per gli altri si usano le iniziali del nome scritto in configurazione. */
    private const SIGLE = ['assenza' => 'A', 'ritardo' => 'R', 'uscita' => 'U', 'gita' => 'G'];

    public function __construct(private Frequenza $frequenza) {}

    /** @return array<string, string> tipo di presenza => sigla */
    public function sigle(): array
    {
        return collect(config('registro.tipi_presenza'))->map(fn ($nome, $tipo) => config('registro.sigle_presenza')[$tipo] ?? self::SIGLE[$tipo]
            ?? collect(preg_split('/\s+/u', trim($nome)))->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->take(3)->implode(''))->all();
    }

    /** @return array<string, string> sigla => significato */
    public function legenda(): array
    {
        $tipi = [];
        foreach ($this->sigle() as $tipo => $sigla) {
            $tipi[$sigla] = config('registro.tipi_presenza')[$tipo];
        }

        return $tipi + ['A2h' => 'Assente in singole ore (il numero dice quante)', 'F' => config('registro.stati_ora')['fuori'], 'E' => 'Studio all\'estero', '=' => 'Giorno senza lezione', '-' => 'Non iscritto in questa classe'];
    }

    /** Conteggi del riepilogo da mostrare: i ritardi brevi solo dove il registro li prevede. @return array<string, string> chiave => intestazione */
    public static function conteggi(): array
    {
        $brevi = isset(config('registro.tipi_presenza')['breve']) ? ['brevi' => config('registro.tipi_presenza')['breve']] : [];

        return ['assenze' => 'Assenze', 'ritardi' => 'Ritardi'] + $brevi + ['uscite' => 'Uscite'];
    }

    /** Primo e ultimo giorno dell'anno scolastico della classe. @return array{Carbon, Carbon} */
    public function anno(Classe $classe): array
    {
        return [$classe->annoScolastico->inizio->copy()->startOfDay(), $classe->annoScolastico->fine->copy()->startOfDay()];
    }

    /** Riporta un giorno dentro l'anno scolastico della classe. */
    public function nellAnno(Classe $classe, Carbon $giorno): Carbon
    {
        [$inizio, $fine] = $this->anno($classe);

        return $giorno->copy()->startOfDay()->max($inizio)->min($fine);
    }

    /** Studenti che l'utente vede fra quelli stati in classe nell'intervallo, anche solo per una parte. */
    public function alunniNel(User $u, Classe $classe, Carbon $dal, Carbon $al): Collection
    {
        return $classe->iscrizioni()->where('dal', '<=', $al->format('Y-m-d'))->where(fn ($q) => $q->whereNull('al')->orWhere('al', '>=', $dal->format('Y-m-d')))->get()
            ->map(fn ($i) => $i->dal->gt($dal) ? $i->dal->format('Y-m-d') : $dal->format('Y-m-d'))->unique()
            ->flatMap(fn ($g) => $u->alunniVisibili($classe, $g)->all())->unique('id')->sortBy(fn ($a) => mb_strtolower($a->nominativo))->values();
    }

    /**
     * Tabella studenti per giorni. Le domeniche non compaiono; il sabato solo se la classe ha lezione o c'è qualcosa di segnato.
     *
     * @return array{giorni: Collection, righe: Collection, sigle: array<string, string>}
     */
    public function griglia(User $u, Classe $classe, Carbon $dal, Carbon $al): array
    {
        $alunni = $this->alunniNel($u, $classe, $dal, $al);
        $ids = $alunni->pluck('id');
        $intervallo = [$dal->format('Y-m-d'), $al->format('Y-m-d')];
        $eventi = EventoPresenza::where('classe_id', $classe->id)->whereIn('alunno_id', $ids)->whereBetween('data', $intervallo)->orderBy('id')->get()->groupBy([fn ($e) => $e->alunno_id, fn ($e) => $e->data->format('Y-m-d')]);
        $singole = PresenzaOra::where('classe_id', $classe->id)->whereIn('alunno_id', $ids)->whereBetween('data', $intervallo)->get()->groupBy([fn ($e) => $e->alunno_id, fn ($e) => $e->data->format('Y-m-d')]);
        $iscrizioni = $classe->iscrizioni()->whereIn('alunno_id', $ids)->get()->groupBy('alunno_id');
        $estero = PeriodoEstero::di($ids);
        $chiusure = Chiusura::where('dal', '<=', $intervallo[1])->where('al', '>=', $intervallo[0])->get();
        $settimana = $this->frequenza->giorniDiScuola($classe);
        $segnati = $eventi->flatten(2)->concat($singole->flatten(2))->map(fn ($e) => $e->data->format('Y-m-d'))->flip();

        $giorni = collect();
        for ($g = $dal->copy(); $g->lte($al); $g->addDay()) {
            $d = $g->format('Y-m-d');
            if ($g->isSunday() || ($g->isSaturday() && ! in_array(6, $settimana, true) && ! isset($segnati[$d]))) {
                continue;
            }
            $giorni[$d] = ['data' => $g->copy(), 'chiusura' => $chiusure->first(fn ($x) => $x->dal->format('Y-m-d') <= $d && $x->al->format('Y-m-d') >= $d)?->descrizione];
        }

        $sigle = $this->sigle();
        $righe = $alunni->map(function (Alunno $a) use ($giorni, $eventi, $singole, $iscrizioni, $estero, $sigle) {
            $totali = array_fill_keys(array_keys($sigle), 0);
            $celle = $giorni->map(function ($giorno, $d) use ($a, $eventi, $singole, $iscrizioni, $estero, $sigle, &$totali) {
                if (! ($iscrizioni[$a->id] ?? collect())->contains(fn ($i) => $i->dal->format('Y-m-d') <= $d && (! $i->al || $i->al->format('Y-m-d') >= $d))) {
                    return '-';
                }
                if (($estero[$a->id] ?? collect())->contains(fn ($p) => $p->comprende($d))) {
                    return 'E';
                }
                $suoi = $eventi[$a->id][$d] ?? collect();
                $ore = $singole[$a->id][$d] ?? collect();
                $voci = [];
                foreach ($suoi as $e) {
                    $voci[] = $sigle[$e->tipo] ?? '?';
                    if (isset($totali[$e->tipo])) {
                        $totali[$e->tipo]++;
                    }
                }
                // Le ore segnate una per una contano solo se la giornata non le dà già per perse.
                $assenti = $ore->filter(fn ($o) => $o->stato === 'assente' && ! $suoi->contains(fn ($e) => Frequenza::perde($e, (int) $o->ora)))->count();
                if ($assenti) {
                    $voci[] = "A{$assenti}h";
                }
                if ($ore->contains('stato', 'fuori')) {
                    $voci[] = 'F';
                }

                return $voci ? implode(' ', array_unique($voci)) : ($giorno['chiusura'] !== null ? '=' : '');
            });

            return ['alunno' => $a, 'celle' => $celle, 'totali' => $totali];
        });

        return ['giorni' => $giorni, 'righe' => $righe, 'sigle' => $sigle];
    }

    /**
     * Assenze in un intervallo: totali di giornata calcolati sull'orario e, per materia, sulle lezioni firmate.
     * Il coordinatore, la dirigenza e la segreteria vedono tutte le materie, gli altri docenti solo le proprie.
     */
    public function assenze(User $u, Classe $classe, Carbon $dal, Carbon $al): array
    {
        $alunni = $u->alunniVisibili($classe, $al);
        $materie = $classe->materie();
        if (! $u->gestione() && ! $u->coordina($classe)) {
            $materie = $materie->filter(fn ($m) => $u->insegnaMateria($classe, $m->id))->values();
        }

        return [
            'alunni' => $alunni,
            'materie' => $materie,
            'totali' => $this->frequenza->riepilogo($classe, $alunni, $dal, $al),
            'dovute' => $this->frequenza->oreDovute($classe, $alunni, $dal, $al),
            'perMateria' => $materie->mapWithKeys(fn ($m) => [$m->id => $this->frequenza->lezioniPerMateria($classe, $m->id, $dal, $al)]),
        ];
    }

    /** Percentuale, o null se non ci sono ore di lezione. */
    public static function percentuale(int $assenze, int $ore): ?float
    {
        return $ore > 0 ? round($assenze * 100 / $ore, 1) : null;
    }

    /**
     * Voti e presenze di ogni studente fra due date. I voti sono quelli che la famiglia vede nella sua area;
     * le note interne del docente e i commenti non entrano.
     */
    public function pagelline(Classe $classe, Collection $alunni, Carbon $dal, Carbon $al): Collection
    {
        $voti = Voto::with(['materia', 'classe'])->whereIn('alunno_id', $alunni->pluck('id'))->whereIn('classe_id', $classe->dellAnno())
            ->whereBetween('data', [$dal->format('Y-m-d'), $al->format('Y-m-d')])->orderBy('data')->orderBy('id')->get()->groupBy('alunno_id');
        $frequenza = $this->frequenza->riepilogo($classe, $alunni, $dal, $al);
        $materie = $classe->materie();

        return $alunni->map(function (Alunno $a) use ($classe, $materie, $voti, $frequenza) {
            $suoi = ($voti[$a->id] ?? collect())->groupBy('materia_id');
            $elenco = $classe->materiePer($a, $materie)->concat($suoi->map(fn ($v) => $v[0]->materia))->unique('id')->sortBy([['ordine', 'asc'], ['nome', 'asc']]);

            return [
                'alunno' => $a,
                'materie' => $elenco->map(function ($m) use ($suoi, $classe) {
                    $v = $suoi[$m->id] ?? collect();
                    $media = Valutazione::media($v);

                    return ['materia' => $m, 'voti' => $v, 'media' => Valutazione::mediaTesto($media, $classe->ordine, $m->tipo),
                        'insufficiente' => Valutazione::insufficiente($media, $classe->ordine, $m->tipo)];
                })->values(),
                'frequenza' => $frequenza[$a->id],
            ];
        });
    }
}
