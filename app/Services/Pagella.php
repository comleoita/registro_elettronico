<?php

namespace App\Services;

use App\Models\Alunno;
use App\Models\Classe;
use App\Models\Iscrizione;
use App\Models\Materia;
use App\Models\Scrutinio;
use App\Models\ScrutinioEsito;
use App\Support\Valutazione;
use Illuminate\Support\Collection;

/** Prepara i dati della pagella secondo i modelli del Ministero per i tre ordini di scuola. */
class Pagella
{
    private const LETTERE = [1 => 'UNO', 2 => 'DUE', 3 => 'TRE', 4 => 'QUATTRO', 5 => 'CINQUE', 6 => 'SEI', 7 => 'SETTE', 8 => 'OTTO', 9 => 'NOVE', 10 => 'DIECI'];

    public function __construct(private Frequenza $frequenza, private GestoreScrutinio $gestore, private CreditiTriennio $triennio, private Obiettivi $obiettivi) {}

    /** @return array dati per la vista pdf.pagella */
    public function dati(Scrutinio $s, Collection $alunni): array
    {
        $s->loadMissing(['classe.annoScolastico', 'periodo']);
        $classe = $s->classe;
        // Lo scrutinio finale riporta anche i periodi precedenti già chiusi.
        $precedenti = $s->periodo->finale
            ? Scrutinio::with('periodo')->where('classe_id', $classe->id)->where('id', '!=', $s->id)->where('stato', 'chiuso')->get()->filter(fn ($x) => ! $x->periodo->finale)
            : collect();
        $scrutini = $precedenti->push($s)->each(fn ($x) => $x->loadMissing(['voti.materia', 'esiti']))->sortBy(fn ($x) => $x->periodo->inizio)->values();

        $this->altrove = $s->periodo->finale ? $this->altrove($classe, $alunni) : [];

        return [
            'scrutinio' => $s, 'classe' => $classe, 'finale' => $s->periodo->finale, 'scrutini' => $scrutini,
            'intermedi' => $scrutini->reject(fn ($x) => $x->periodo->finale)->values(),
            'discipline' => $classe->materie()->reject(fn ($m) => $m->tipo === 'civica' && $scrutini->every(fn ($x) => $x->chiuso() && ! $x->voti->contains('materia_id', $m->id)))->values(),
            'frequenza' => $this->frequenza->riepilogo($classe, $alunni),
            'obiettivi' => $this->obiettivi->dello($s),
            'alunni' => $alunni, 'pagella' => $this, 'triennio' => $s->periodo->finale ? $this->triennio->riepilogo($classe, $alunni, $s->esiti->keyBy('alunno_id')) : collect(),
            'comune' => trim(preg_replace('/^\s*\d{5}\s*/', '', (string) impostazione('istituto_comune'))),
            'dirigente' => nome_dirigente($s->integrativo_chiuso_il ?? $s->chiuso_il ?? $s->data),
            'data' => ($s->data_integrativo ?? $s->data ?? today())->format('d/m/Y'),
        ];
    }

    /** @var array<int, array<int, Scrutinio>> scrutini già chiusi in un'altra classe, per alunno e periodo */
    private array $altrove = [];

    /** Chi ha cambiato classe riporta i voti del periodo già scrutinato nella classe di prima. */
    private function altrove(Classe $classe, Collection $alunni): array
    {
        $prima = Iscrizione::whereIn('alunno_id', $alunni->pluck('id'))->where('classe_id', '!=', $classe->id)->whereIn('classe_id', $classe->dellAnno())->get();
        $scrutini = $prima->isEmpty() ? collect() : Scrutinio::with(['classe', 'periodo', 'voti.materia', 'esiti'])->whereIn('classe_id', $prima->pluck('classe_id'))->where('stato', 'chiuso')->get()->reject(fn ($x) => $x->periodo->finale);
        $trovati = [];
        foreach ($scrutini as $x) {
            foreach ($this->gestore->alunni($x)->whereIn('id', $alunni->pluck('id')) as $a) {
                $trovati[$a->id][$x->periodo_id] = $x;
            }
        }

        return $trovati;
    }

    /** Lo scrutinio che vale per l'alunno in quel periodo. */
    private function suo(Scrutinio $s, Alunno $a): Scrutinio
    {
        return $this->altrove[$a->id][$s->periodo_id] ?? $s;
    }

    /** Discipline dell'alunno: quelle che segue ora e quelle già valutate in uno scrutinio, se ha cambiato gruppo. */
    public function materie(Classe $classe, Alunno $a, Collection $discipline, Collection $scrutini): Collection
    {
        return $discipline->reject->aGiudizio()->filter(fn ($m) => $classe->segue($a, $m) || $scrutini->contains(fn ($s) => $this->voto($s, $a, $m->id)))->values();
    }

    /** Religione o attività alternativa: va su una nota distinta e solo per chi la segue. */
    public function religione(Alunno $a, Collection $discipline): ?Materia
    {
        return $discipline->first(fn ($m) => $m->aGiudizio() && $a->segue($m->tipo));
    }

    /** Obiettivi delle discipline seguite dall'alunno, già divisi in pagine. */
    public function pagineObiettivi(Collection $materie, array $obiettivi): array
    {
        return $obiettivi ? $this->obiettivi->pagine($materie, $obiettivi) : [];
    }

    public function voto(Scrutinio $s, Alunno $a, int $materia): ?object
    {
        return $this->suo($s, $a)->voti->first(fn ($v) => $v->alunno_id === $a->id && $v->materia_id === $materia);
    }

    public function esito(Scrutinio $s, Alunno $a): ?ScrutinioEsito
    {
        return $this->suo($s, $a)->esiti->firstWhere('alunno_id', $a->id);
    }

    /** @return array{0:string,1:string} voto in cifre e in lettere; per i giudizi solo il secondo */
    public function testo(?object $v, string $ordine): array
    {
        if ($v?->non_classificato) {
            return ['N.C.', 'NON CLASSIFICATO'];
        }

        return $this->numero($v ? ($v->voto_recupero ?? $v->definitivo) : null, $ordine);
    }

    public function numero(?int $n, string $ordine): array
    {
        return match (true) {
            $n === null => ['', ''],
            $ordine === 'primaria' => ['', mb_strtoupper(Valutazione::formatta($n, 'primaria'))],
            default => [(string) $n, self::LETTERE[$n]],
        };
    }

    public function media(Scrutinio $s, Alunno $a): ?float
    {
        return $this->gestore->media($this->suo($s, $a)->voti->where('alunno_id', $a->id), $this->esito($s, $a));
    }

    /** Casella da barrare: 0 frequenza regolare, 1 insufficiente, 2 insufficiente con deroga. */
    public function validita(?ScrutinioEsito $e, array $frequenza): int
    {
        return $frequenza['percentuale'] <= config('registro.soglia_assenze') && ! $e?->deroga_frequenza ? 0 : ($e?->deroga_frequenza ? 2 : 1);
    }

    /** Formula dell'attestazione, concordata con il sesso indicato in anagrafica. */
    public function attestazione(Alunno $a, ?ScrutinioEsito $e, ?Classe $classe = null): string
    {
        $o = ['M' => 'o', 'F' => 'a'][$a->sesso] ?? 'o/a';
        $soggetto = ['M' => "l'alunno", 'F' => "l'alunna"][$a->sesso] ?? "l'alunno/a";
        $O = strtoupper($o);
        if (! $e?->esito) {
            return 'ESITO DA DELIBERARE';
        }
        // Fine della primaria e fine del primo ciclo: si passa a un altro grado di scuola o all'esame, non a un'altra classe.
        $dove = $classe?->finePrimaria() ? "AL SUCCESSIVO GRADO DELL'ISTRUZIONE OBBLIGATORIA" : 'ALLA CLASSE SUCCESSIVA';
        $esame = "ALL'ESAME DI STATO".($classe?->ordine === 'primo_grado' ? ' CONCLUSIVO DEL PRIMO CICLO DI ISTRUZIONE' : '');
        $formula = match ($e->esito_integrativo ?? $e->esito) {
            'ammesso' => "AMMESS$O $dove",
            'ammesso_esame' => "AMMESS$O $esame",
            'non_ammesso_esame' => "NON AMMESS$O $esame",
            'non_validato' => "NON AMMESS$O PER MANCATA VALIDITÀ DELL'ANNO SCOLASTICO",
            'sospeso' => null,
            'estero' => 'IN MOBILITÀ ALL\'ESTERO E SARÀ VALUTAT'.$O.' AL RIENTRO',
            default => "NON AMMESS$O $dove",
        };

        return $formula === null ? "per $soggetto la formulazione del giudizio finale è SOSPESA" : "$soggetto è stat$o $formula";
    }
}
