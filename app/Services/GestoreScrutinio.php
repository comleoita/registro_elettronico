<?php

namespace App\Services;

use App\Models\Alunno;
use App\Models\AssenzaDocente;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\Periodo;
use App\Models\PeriodoEstero;
use App\Models\Scrutinio;
use App\Models\ScrutinioEsito;
use App\Models\ScrutinioVoto;
use App\Models\Voto;
use App\Support\Valutazione;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class GestoreScrutinio
{
    public function __construct(private Frequenza $frequenza, private CreditiTriennio $triennio) {}

    public function aperto(Classe $classe, Periodo $periodo): ?Scrutinio
    {
        return Scrutinio::firstWhere(['classe_id' => $classe->id, 'periodo_id' => $periodo->id])?->setRelation('classe', $classe)->setRelation('periodo', $periodo);
    }

    /** Lo aprono la convocazione del Consiglio o la dirigenza: prima non si propongono voti. */
    public function apri(Classe $classe, Periodo $periodo): Scrutinio
    {
        abort_unless($classe->anno_scolastico_id === $periodo->anno_scolastico_id, 404);
        $s = Scrutinio::firstOrCreate(['classe_id' => $classe->id, 'periodo_id' => $periodo->id], ['stato' => 'aperto', 'segretario_id' => $classe->segretario_id]);

        return $s->setRelation('classe', $classe)->setRelation('periodo', $periodo);
    }

    /** Alunni da scrutinare: chi frequentava alla fine del periodo (o oggi, se il periodo è in corso). */
    public function alunni(Scrutinio $s): Collection
    {
        return $s->classe->alunniIl($this->riferimento($s));
    }

    private function riferimento(Scrutinio $s): Carbon
    {
        return $s->periodo->fine->isFuture() ? today()->max($s->periodo->inizio) : $s->periodo->fine;
    }

    /** Chi alla fine del periodo studia all'estero: il Consiglio non gli assegna voti e lo valuta al rientro. @return Collection<int, PeriodoEstero> per alunno */
    public function estero(Scrutinio $s): Collection
    {
        return $s->classe->ordine === 'secondo_grado' ? PeriodoEstero::nelGiorno($this->alunni($s)->modelKeys(), $this->riferimento($s))->reject(fn ($p) => $p->breve()) : collect();
    }

    /** Componenti del Consiglio: i titolari, o chi li supplisce alla data della seduta. */
    public function consiglio(Scrutinio $s): Collection
    {
        $data = $s->data ?? today();

        return $s->classe->cattedre()->valideIl($data)->with(['docente', 'materia', 'sostituzioni' => fn ($q) => $q->valideIl($data)->with('supplente')])->get()
            ->map(fn ($c) => ['docente' => $c->sostituzioni->first()?->supplente ?? $c->docente, 'materia' => $c->materia_gruppo])
            ->groupBy(fn ($r) => $r['docente']->id)
            ->map(fn ($g) => ['docente' => $g[0]['docente'], 'materie' => $g->pluck('materia')->join(', '), 'presenza' => $s->presenze->firstWhere('docente_id', $g[0]['docente']->id)])
            ->sortBy(fn ($r) => $r['docente']->nominativo)->values();
    }

    /** Medie dei voti del periodo: [alunno_id => media]. Nel periodo finale la proposta usa solo i voti di quel periodo. */
    public function medie(Scrutinio $s, int $materiaId): Collection
    {
        return Voto::whereIn('classe_id', $s->classe->dellAnno())->whereIn('alunno_id', $this->alunni($s)->modelKeys())->where('materia_id', $materiaId)
            ->whereBetween('data', [$s->periodo->inizio->format('Y-m-d'), $s->periodo->fine->format('Y-m-d')])
            ->get()->groupBy('alunno_id')->map(fn ($v) => Valutazione::media($v));
    }

    public function oreAssenza(Scrutinio $s, int $materiaId): array
    {
        return $this->frequenza->orePerMateria($s->classe, $materiaId, $s->periodo->inizio, $s->periodo->fine);
    }

    /** Se cambiano il gruppo o la scelta su religione, negli scrutini aperti non restano voti di materie non più seguite. */
    public static function allinea(Alunno $a): void
    {
        $a->unsetRelation('iscrizioneCorrente');
        if ($classe = $a->classe) {
            ScrutinioVoto::with('materia')->where('alunno_id', $a->id)->whereHas('scrutinio', fn ($q) => $q->where('classe_id', $classe->id)->where('stato', '!=', 'chiuso'))->get()
                ->reject(fn ($v) => $classe->segue($a, $v->materia))->each->delete();
        }
    }

    /** Copia i voti proposti nei definitivi. */
    public function importaProposte(Scrutinio $s, bool $sovrascrivi): int
    {
        $n = 0;
        foreach ($s->voti()->whereNotNull('proposto')->get() as $v) {
            if ($sovrascrivi || $v->definitivo === null) {
                $v->update(['definitivo' => $v->proposto, 'non_classificato' => false]);
                $n++;
            }
        }

        return $n;
    }

    /** Media dello scrutinio: materie che fanno media più comportamento, usando i voti dopo il recupero se presenti. */
    public function media(Collection $votiAlunno, ?ScrutinioEsito $esito): ?float
    {
        $valori = $votiAlunno->filter(fn ($v) => $v->materia->fa_media)->map(fn ($v) => $v->voto_recupero ?? $v->definitivo)->filter(fn ($v) => $v !== null);
        if ($esito?->comportamento !== null) {
            $valori->push($esito->comportamento);
        }

        return $valori->isEmpty() ? null : round($valori->avg(), 2);
    }

    /**
     * Suggerisce l'esito finale in base alla norma; la decisione resta al Consiglio di classe.
     *
     * @return array{0:?string,1:string} esito e motivazione
     */
    public function suggerisci(Scrutinio $s, Alunno $alunno, Collection $voti, ?ScrutinioEsito $esito, array $frequenza): array
    {
        $classe = $s->classe;
        $esame = $classe->terminale();
        $si = $esame ? 'ammesso_esame' : 'ammesso';
        $no = $esame ? 'non_ammesso_esame' : 'non_ammesso';
        $insufficienze = $voti->filter->insufficiente()->count();
        $comp = $esito?->comportamento;

        if (! $esame && $this->estero($s)->has($alunno->id)) {
            return ['estero', 'Studia all\'estero: il Consiglio lo valuta al rientro, con eventuali prove integrative, prima del nuovo anno (nota MIUR 843/2013).'];
        }
        if ($classe->ordine === 'primaria') {
            return ['ammesso', 'Nella primaria la non ammissione è eccezionale e richiede l\'unanimità (art. 3 D.Lgs. 62/2017).'];
        }
        if ($frequenza['percentuale'] > config('registro.soglia_assenze') && ! $esito?->deroga_frequenza) {
            return ['non_validato', 'Assenze oltre un quarto del monte ore annuale: serve una deroga motivata per scrutinare.'];
        }
        if ($comp !== null && $comp < 6) {
            return [$no, 'Comportamento inferiore a sei decimi: non ammissione (L. 150/2024).'];
        }
        if ($classe->ordine === 'secondo_grado' && ! $esame) {
            if ($comp === 6) {
                return ['sospeso', 'Comportamento pari a sei decimi: giudizio sospeso ed elaborato di cittadinanza attiva e solidale (L. 150/2024).'];
            }

            return $insufficienze > 0 ? ['sospeso', "$insufficienze insufficienze: il Consiglio valuta la sospensione del giudizio o la non ammissione."] : [$si, 'Tutte le discipline sufficienti.'];
        }
        if ($insufficienze > 0) {
            return $classe->ordine === 'secondo_grado' && $insufficienze > 1
                ? [$no, 'Più di una disciplina insufficiente (art. 13 D.Lgs. 62/2017).']
                : [$si, 'Presenza di insufficienze: l\'ammissione richiede una delibera motivata.'];
        }

        return [$si, 'Requisiti di ammissione soddisfatti.'];
    }

    /** Il credito si decide solo nello scrutinio finale del triennio. */
    public function conCredito(Scrutinio $s): bool
    {
        return $s->periodo->finale && $s->classe->haCredito();
    }

    /** Voti di educazione civica dei singoli docenti nel periodo: sono gli elementi da cui parte la proposta del coordinatore. */
    public function elementi(Scrutinio $s, int $materiaId): Collection
    {
        return Voto::with(['docente', 'classe'])->whereIn('classe_id', $s->classe->dellAnno())->whereIn('alunno_id', $this->alunni($s)->modelKeys())->where('materia_id', $materiaId)
            ->whereBetween('data', [$s->periodo->inizio->format('Y-m-d'), $s->periodo->fine->format('Y-m-d')])->orderBy('data')->get()
            ->groupBy('alunno_id')->map(fn ($v) => $v->groupBy('docente_id')->map(fn ($d) => $d[0]->docente->cognome.' '.$d->pluck('testo')->join(', '))->values());
    }

    /** Frase per il verbale sul voto di educazione civica (L. 92/2019, art. 2, comma 6). */
    public function dichiarazioneCivica(Scrutinio $s): ?string
    {
        if (! $s->civica_discussa) {
            return null;
        }
        $chi = $s->classe->coordinatore?->nominativo;

        return 'Il voto di educazione civica è proposto dal coordinatore di classe'.($chi ? ", $chi," : '').' sulla base degli elementi raccolti dai docenti; il Consiglio lo discute e lo delibera collegialmente.';
    }

    /** Crediti attribuiti, con i criteri, per il verbale. @return Collection<int, string> */
    public function crediti(Scrutinio $s): Collection
    {
        return ! $this->conCredito($s) ? collect() : $s->esiti()->with('alunno')->whereNotNull('credito')->get()->sortBy('alunno.nominativo')->pipe(fn ($esiti) => $this->conPrecedenti($s, $esiti))->map(function ($e) {
            $perche = collect($e->criteri_credito)->push($e->motivazione_credito)->filter()->join('; ');

            $prima = $e->triennio ? ' ['.CreditiTriennio::testo($e->triennio).']' : '';

            return "{$e->alunno->nominativo}: {$e->credito}".($perche !== '' ? " ($perche)" : '').$prima;
        })->values();
    }

    /** Aggiunge a ogni esito, dal quarto anno, i crediti degli anni prima. */
    private function conPrecedenti(Scrutinio $s, Collection $esiti): Collection
    {
        $triennio = $this->triennio->riepilogo($s->classe, $esiti->pluck('alunno'), $esiti->keyBy('alunno_id'));

        return $esiti->each(fn ($e) => $e->setAttribute('triennio', $triennio->get($e->alunno_id)));
    }

    /** Docenti in servizio che possono sostituire un assente: non fanno già parte del Consiglio e quel giorno non mancano. @return Collection<int, Docente> */
    public function sostituti(Scrutinio $s, Collection $consiglio): Collection
    {
        $assenti = AssenzaDocente::valideIl($s->data)->whereNull('ora_da')->pluck('docente_id');

        return Docente::where('attivo', true)->whereNotIn('id', $consiglio->pluck('docente.id'))->whereNotIn('id', $assenti)
            // Il titolare in congedo, al cui posto c'è già un supplente, non rientra come sostituto.
            ->whereNotIn('id', $s->classe->cattedre()->valideIl($s->data)->select('docente_id'))->orderBy('cognome')->orderBy('nome')->get();
    }

    /** Assenti e sostituti, per il verbale. @return Collection<int, string> */
    public function sostituzioni(Scrutinio $s): Collection
    {
        return $this->consiglio($s->load('presenze.sostitutoDa'))->filter(fn ($r) => $r['presenza'] && ! $r['presenza']->presente)
            ->map(fn ($r) => "{$r['docente']->nominativo} ({$r['materie']})".($r['presenza']->sostitutoDa ? ", sostituito da {$r['presenza']->sostitutoDa->nominativo}" : ', senza sostituto'))->values();
    }

    /** Controlli che impediscono la chiusura dello scrutinio. */
    public function problemi(Scrutinio $s): array
    {
        $errori = [];
        foreach ($s->presenze()->with('docente')->where('presente', false)->whereNull('sostituito_da_id')->get() as $p) {
            $errori[] = "{$p->docente->nominativo} è assente: va nominato il sostituto";
        }
        $materie = $s->materie();
        $voti = $s->voti()->with('materia')->get()->groupBy('alunno_id');
        $esiti = $s->esiti()->get()->keyBy('alunno_id');
        $estero = $this->estero($s);
        foreach ($this->alunni($s) as $a) {
            $e = $esiti[$a->id] ?? null;
            $manca = [];
            if ($e?->esito === 'estero' && ! $estero->has($a->id)) {
                $manca[] = 'periodo all\'estero da indicare nella scheda dello studente';
            }
            if (! in_array($e?->esito, ['non_validato', 'estero'], true) && ! ($estero->has($a->id) && ! $s->periodo->finale)) {
                foreach ($s->classe->materiePer($a, $materie) as $m) {
                    $v = ($voti[$a->id] ?? collect())->firstWhere('materia_id', $m->id);
                    if ($v === null || ($v->definitivo === null && ! $v->non_classificato)) {
                        $manca[] = $m->sigla;
                    } elseif ($v->insufficiente() && ! $v->recupero && ! in_array($e?->esito, ['non_ammesso', 'non_ammesso_esame'], true)) {
                        $manca[] = "recupero {$m->sigla}";
                    }
                    if ($v?->insufficiente() && $e?->esito === 'sospeso' && ! $v->prova) {
                        $manca[] = "prova di recupero {$m->sigla}";
                    }
                }
                if ($e?->comportamento === null) {
                    $manca[] = 'comportamento';
                }
            }
            if ($s->periodo->finale && ! $e?->esito) {
                $manca[] = 'esito';
            }
            if ($this->conCredito($s) && $e && $e->credito === null && in_array($e->esito, ['ammesso', 'ammesso_esame'], true)) {
                $manca[] = 'credito';
            }
            if ($manca) {
                $errori[] = $a->nominativo.': '.implode(', ', $manca);
            }
        }
        if (! $s->civica_discussa && $materie->contains('tipo', 'civica')) {
            $errori[] = 'Educazione civica: conferma che il Consiglio ha discusso il voto proposto dal coordinatore';
        }
        if (in_array($s->riunione()?->stato, ['calendarizzata', 'convocata'], true)) {
            $errori[] = 'Riunione del Consiglio: va aperta, con le presenze registrate';
        }
        if (! $s->data || ! $s->presidente || ! $s->segretario_id) {
            $errori[] = 'Dati della seduta: indicare data, presidente e segretario';
        }

        return $errori;
    }
}
