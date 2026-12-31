<?php

namespace App\Services;

use App\Models\AssenzaDocente;
use App\Models\Autorizzazione;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Disposizione;
use App\Models\Docente;
use App\Models\EventoAgenda;
use App\Models\Plesso;
use App\Models\Richiesta;
use App\Models\Scioperi\Sciopero;
use App\Models\Sostituzione;
use App\Models\SupplenzaOraria;
use App\Models\VariazioneOrario;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Quadro delle sostituzioni di un giorno: chi manca, quali ore restano senza docente e chi le può coprire. */
class Sostituzioni
{
    public const STATI = ['scoperta' => 'Scoperta', 'coperta' => 'Coperta', 'pagamento' => 'A pagamento', 'uscita' => 'Classe in uscita', 'compresenza' => 'Resta il collega', 'orario' => 'Orario ridotto'];

    public Carbon $data;

    public ?string $chiusura;

    /** @var Collection<int, AssenzaDocente> */
    public Collection $assenti;

    /** @var Collection<int, SupplenzaOraria> */
    private Collection $supplenze;

    private Collection $orario;

    private Collection $docenti;

    /** @var array<int, list<array{0: string, 1: callable}>> uscite per classe */
    private array $fuori = [];

    /** @var Collection<int, VariazioneOrario> entrate posticipate e uscite anticipate già confermate */
    public Collection $variazioni;

    /** @var array<int, array<int, true>> docenti di ogni classe */
    private array $insegna = [];

    /** @var array<int, array<string, true>>|null ordini e plessi in cui lavora ogni docente */
    private ?array $luoghi = null;

    /** @var array<int, list<int>> docenti a disposizione per ora */
    private array $disposizione = [];

    /** In un giorno di sciopero non si chiama chi ha il giorno libero e decide sempre una persona. */
    public ?Sciopero $sciopero;

    /** Una riga per ogni lezione rimasta senza docente. Due gruppi di una classe articolata hanno righe separate. */
    public Collection $righe;

    public function __construct(private AssenzeDocenti $assenze, private Notifiche $notifiche) {}

    public function del(Carbon $data): self
    {
        $q = clone $this;
        $q->carica($data);

        return $q;
    }

    private function carica(Carbon $data): void
    {
        $g = $data->format('Y-m-d');
        $this->data = $data;
        $this->chiusura = ModuliFamiglie::giornoSenzaLezioni($data);
        $this->sciopero = Scioperi::del($data);
        $this->assenti = AssenzaDocente::valideIl($g)->with(['docente', 'richiesta', 'autorizzazione'])->get()->sortBy('docente.nominativo')->values();
        $this->supplenze = SupplenzaOraria::with(['classe', 'supplente', 'docenteAssente', 'cattedra.materia'])->where('data', $g)->orderBy('ora')->get();
        $this->orario = $this->chiusura ? collect() : $this->assenze->lezioni($data)->toBase();
        $this->docenti = Docente::where('attivo', true)->orderBy('cognome')->orderBy('nome')->get()->filter(fn ($d) => $d->inServizio($g))->keyBy('id')->toBase();
        $this->disposizione = Disposizione::where('giorno', $data->dayOfWeekIso)->get()->groupBy('ora')->map(fn ($x) => $x->pluck('docente_id')->all())->all();
        foreach (Cattedra::whereIn('classe_id', Classe::correnti()->reorder()->select('id'))->valideIl($g)->get(['id', 'docente_id', 'classe_id']) as $c) {
            $this->insegna[$c->classe_id][$c->docente_id] = true;
        }
        foreach (Sostituzione::valideIl($g)->with('cattedra')->get() as $s) {
            $this->insegna[$s->cattedra->classe_id][$s->supplente_id] = true;
        }
        $this->variazioni = VariazioneOrario::with('classe')->where('data', $g)->get();
        $this->uscite($g);
        $this->righe = $this->componi();
    }

    private function uscite(string $g): void
    {
        foreach (Autorizzazione::whereNotNull('approvata_il')->whereNull('annullata_il')->where('dal', '<=', $g)->where('al', '>=', $g)->get() as $a) {
            foreach ($a->classi as $c) {
                $this->fuori[$c][] = [$a->titolo, $a->copreOra(...)];
            }
        }
        foreach (Richiesta::where('codice', 'gita')->where('esito', 'accolta')->whereIn('stato', ['accolta', 'archiviata'])->whereNotNull('classe_id')->where('dal', '<=', $g)->where('al', '>=', $g)->get() as $r) {
            $this->fuori[$r->classe_id][] = ['uscita accompagnata da '.$r->autore->nominativo, fn (int $ora) => ! $r->ora || ($ora >= $r->ora && $ora <= ($r->ora_fine ?? $r->ora))];
        }
    }

    public function assenza(?int $docente, int $ora): ?AssenzaDocente
    {
        return $this->assenti->first(fn ($a) => $a->docente_id === $docente && $a->copre($ora));
    }

    private function inUscita(int $classe, int $ora): ?string
    {
        foreach ($this->fuori[$classe] ?? [] as [$titolo, $copre]) {
            if ($copre($ora)) {
                return $titolo;
            }
        }

        return null;
    }

    private function componi(): Collection
    {
        $valide = $this->supplenze->reject(fn ($s) => $this->assenza($s->supplente_id, $s->ora));
        $usate = [];
        $righe = collect();
        $perOra = $this->orario->groupBy(fn ($o) => $o->ora.'|'.$o->cattedra->classe_id);
        foreach ($this->orario->groupBy(fn ($o) => implode('|', [$o->ora, $o->cattedra->classe_id, $o->cattedra->gruppo_id, $o->cattedra->materia->oraDiReligione() ? $o->cattedra->materia->tipo : ''])) as $lezioni) {
            $assenti = $lezioni->filter(fn ($o) => $this->assenza($o->in_cattedra, $o->ora));
            if ($assenti->isEmpty()) {
                continue;
            }
            // Il docente di sostegno segue i suoi alunni: non tiene la classe e, se manca lui, la classe ha il suo docente.
            $l = $assenti->first(fn ($o) => ! $o->cattedra->sostegno()) ?? $assenti->first();
            $resta = $perOra[$l->ora.'|'.$l->cattedra->classe_id]->first(fn ($o) => ! $o->cattedra->sostegno() && ! $this->assenza($o->in_cattedra, $o->ora) && ! $o->cattedra->separataDa($l->cattedra));
            $ids = $lezioni->pluck('cattedra_id');
            $s = $valide->first(fn ($s) => ! isset($usate[$s->id]) && $s->ora === $l->ora && $s->classe_id === $l->cattedra->classe_id
                && ($s->cattedra_id ? $ids->contains($s->cattedra_id) : ($s->docente_assente_id === null || $assenti->contains('in_cattedra', $s->docente_assente_id))));
            if ($s) {
                $usate[$s->id] = true;
            }
            $uscita = $this->inUscita($l->cattedra->classe_id, $l->ora);
            $ridotto = $this->variazioni->first(fn ($v) => $v->classe_id === $l->cattedra->classe_id && $v->copre($l->ora));
            $righe->push((object) [
                'ora' => $l->ora, 'classe' => $l->cattedra->classe, 'nome' => $l->cattedra->classe_gruppo, 'materia' => $l->cattedra->materia->nome, 'locale' => $l->locale, 'cattedra_id' => $l->cattedra_id,
                'assenze' => $assenti->map(fn ($o) => $this->assenza($o->in_cattedra, $o->ora))->unique('id')->values(), 'docente_assente_id' => $l->in_cattedra, 'supplenza' => $s,
                'stato' => match (true) {
                    $s !== null => $s->aPagamento() ? 'pagamento' : 'coperta',
                    $uscita !== null => 'uscita',
                    $ridotto !== null => 'orario',
                    $resta !== null || $l->cattedra->sostegno() => 'compresenza',
                    default => 'scoperta',
                },
                'nota' => $s ? null : ($uscita ?? $ridotto?->testo ?? ($resta ? ($this->docenti[$resta->in_cattedra] ?? $resta->cattedra->docente)->nominativo : null)),
            ]);
        }
        // Supplenze senza una lezione scoperta: inserite a mano, o rimaste dopo il ritorno del docente.
        foreach ($valide->reject(fn ($s) => isset($usate[$s->id])) as $s) {
            $l = $this->orario->first(fn ($o) => $o->ora === $s->ora && ($s->cattedra_id ? $o->cattedra_id === $s->cattedra_id : $o->cattedra->classe_id === $s->classe_id && ($s->docente_assente_id === null || $o->in_cattedra === $s->docente_assente_id)));
            $righe->push((object) [
                'ora' => $s->ora, 'classe' => $s->classe, 'nome' => $s->cattedra?->classe_gruppo ?? $s->classe->nome, 'materia' => $s->cattedra?->materia->nome ?? $l?->cattedra->materia->nome, 'locale' => $l?->locale, 'cattedra_id' => $s->cattedra_id,
                'assenze' => collect(), 'docente_assente_id' => $s->docente_assente_id, 'supplenza' => $s, 'stato' => $s->aPagamento() ? 'pagamento' : 'coperta',
                'nota' => $s->docente_assente_id ? $s->docenteAssente?->nominativo.' non risulta più assente' : 'Ora aggiunta a mano',
            ]);
        }

        return $righe->sortBy([['ora', 'asc'], [fn ($a, $b) => strnatcmp($a->nome, $b->nome)]])->values();
    }

    /** Docenti in servizio che a quell'ora non hanno classe, non sostituiscono nessuno e non sono assenti. */
    private function senzaImpegni(int $ora, ?Classe $per = null): Collection
    {
        // Fra plessi con orari diversi contano le ore che cadono nello stesso momento, non solo quelle con lo stesso numero.
        $insieme = fn (int $altra, ?Classe $c) => $altra === $ora || ($per && $c && Plesso::accavalla($per->sede, $ora, $c->sede, $altra));
        $occupati = $this->orario->filter(fn ($o) => $insieme($o->ora, $o->cattedra->classe) && $this->inUscita($o->cattedra->classe_id, $o->ora) === null)->pluck('in_cattedra')->merge($this->supplenze->filter(fn ($s) => $insieme($s->ora, $s->classe))->pluck('supplente_id'))->flip();

        $aScuola = $this->sciopero ? $this->orario->pluck('in_cattedra')->merge(collect($this->disposizione)->flatten())->flip() : null;

        return $this->docenti->reject(fn ($d) => isset($occupati[$d->id]) || $this->assenza($d->id, $ora) || ($aScuola && ! isset($aScuola[$d->id])));
    }

    /** @return Collection<int, Docente> a disposizione e ancora liberi */
    public function aDisposizione(int $ora, ?Classe $per = null): Collection
    {
        $d = $this->senzaImpegni($ora, $per)->only($this->disposizione[$ora] ?? []);

        return $per ? $d->filter(fn ($x) => $this->vicino($x->id, $per)) : $d;
    }

    /** Vero se il docente lavora nello stesso ordine di scuola e nello stesso plesso della classe, o non ha classi. */
    private function vicino(int $docente, Classe $classe): bool
    {
        if ($this->luoghi === null) {
            $this->luoghi = [];
            $classi = Classe::correnti()->reorder()->get(['id', 'ordine', 'sede'])->keyBy('id');
            foreach ($this->insegna as $id => $docenti) {
                foreach (array_keys($docenti) as $d) {
                    if ($c = $classi[$id] ?? null) {
                        $this->luoghi[$d]["{$c->ordine}|".Plesso::luogo($c->sede)] = true;
                    }
                }
            }
        }

        return ! isset($this->luoghi[$docente]) || isset($this->luoghi[$docente]["{$classe->ordine}|".Plesso::luogo($classe->sede)]);
    }

    /**
     * Docenti fra cui scegliere a mano, divisi per gruppi.
     *
     * @return array<string, Collection<int, Docente>>
     */
    public function scelte(object $riga): array
    {
        $tutti = $this->senzaImpegni($riga->ora, $riga->classe);
        $d = $tutti->only($this->disposizione[$riga->ora] ?? []);
        $lontani = $tutti->reject(fn ($x) => $this->vicino($x->id, $riga->classe));
        $tutti = $tutti->diffKeys($lontani);
        $d = $d->diffKeys($lontani);
        $conClasseFuori = $this->orario->where('ora', $riga->ora)->pluck('in_cattedra');
        $fuori = $tutti->diffKeys($d)->only($conClasseFuori->all());
        $resto = $tutti->diffKeys($d)->diffKeys($fuori);
        $dellaClasse = $resto->intersectByKeys($this->insegna[$riga->classe->id] ?? []);
        $oggi = $resto->diffKeys($dellaClasse)->only($this->orario->pluck('in_cattedra')->unique()->all());

        return array_filter([
            'A disposizione' => $d, 'Hanno la classe in uscita' => $fuori, 'Della classe, a pagamento' => $dellaClasse, 'Già a scuola, a pagamento' => $oggi,
            'Altri, a pagamento' => $resto->diffKeys($dellaClasse)->diffKeys($oggi),
            'Di altri plessi o ordini di scuola' => $lontani,
        ], fn ($x) => $x->isNotEmpty());
    }

    /**
     * Classi che possono entrare dopo o uscire prima: le prime o le ultime ore sono scoperte per tutti gli studenti
     * e non resta nessun docente a disposizione. Se mancano tutte le ore non si propone nulla.
     *
     * @return Collection<int, VariazioneOrario>
     */
    public function proposte(): Collection
    {
        if ($this->chiusura || $this->data->lt(today())) {
            return collect();
        }
        $libere = [];
        $scoperte = $this->righe->where('stato', 'scoperta')->groupBy(fn ($r) => $r->classe->id);
        $proposte = collect();
        foreach ($scoperte as $classe => $righe) {
            $lezioni = $this->orario->filter(fn ($o) => $o->cattedra->classe_id === $classe && ! $o->cattedra->sostegno())->groupBy('ora')->sortKeys();
            $ridotte = $this->variazioni->where('classe_id', $classe);
            $ore = $lezioni->keys()->reject(fn ($n) => $ridotte->contains(fn ($v) => $v->copre($n)))->values();
            $senza = $righe->pluck('ora')->unique();
            $luogo = "{$righe[0]->classe->ordine}|{$righe[0]->classe->sede}";
            $vuota = function (int $n) use ($lezioni, $senza, $righe, $luogo, &$libere) {
                $libere[$luogo][$n] ??= $this->aDisposizione($n, $righe[0]->classe)->isEmpty();

                return $libere[$luogo][$n] && $senza->contains($n) && $lezioni[$n]->every(fn ($o) => $this->assenza($o->in_cattedra, $n) !== null)
                    && ! $this->righe->contains(fn ($r) => $r->ora === $n && $r->classe->id === $lezioni[$n][0]->cattedra->classe_id && $r->stato !== 'scoperta');
            };
            $prime = $ore->takeWhile($vuota);
            $ultime = $ore->reverse()->takeWhile($vuota);
            if ($prime->count() === $ore->count()) {
                continue;
            }
            foreach (['entrata' => $prime, 'uscita' => $ultime] as $tipo => $n) {
                if ($n->isNotEmpty() && ! $ridotte->contains('tipo', $tipo)) {
                    $proposte->push((new VariazioneOrario(['data' => $this->data, 'classe_id' => $classe, 'tipo' => $tipo, 'ora_da' => $n->min(), 'ora_a' => $n->max()]))->setRelation('classe', $righe[0]->classe));
                }
            }
        }

        return $proposte->sortBy(fn ($v) => $v->classe->nome, SORT_NATURAL)->values();
    }

    /** Conferma una proposta e la scrive in agenda: studenti e genitori ricevono la comunicazione. */
    public function riduci(int $classe, string $tipo, int $autore): ?VariazioneOrario
    {
        $v = $this->proposte()->first(fn ($x) => $x->classe_id === $classe && $x->tipo === $tipo);
        if (! $v) {
            return null;
        }

        return DB::transaction(function () use ($v, $autore) {
            $evento = EventoAgenda::create(['classe_id' => $v->classe_id, 'autore_id' => $autore, 'tipo' => 'comunicazione', 'data' => $v->data, 'ora' => $v->tipo === 'uscita' ? $v->ora_da - 1 : $v->ora_a + 1, 'titolo' => $v->testo,
                'descrizione' => '<p>'.$v->data->format('d/m/Y').': '.e($v->testo).', per assenza dei docenti.</p>']);
            $v->fill(['evento_id' => $evento->id, 'autore_id' => $autore])->save();

            return $v;
        });
    }

    /** Il tipo dipende da chi copre: chi era a disposizione o ha la classe in uscita non va pagato. */
    private function tipo(int $docente, int $ora, ?string $scelto): string
    {
        return match (true) {
            in_array($docente, $this->disposizione[$ora] ?? [], true) => 'disposizione',
            $this->orario->contains(fn ($o) => $o->ora === $ora && $o->in_cattedra === $docente) => 'liberato',
            default => in_array($scelto, ['recupero', 'potenziamento'], true) ? $scelto : 'eccedente',
        };
    }

    /** Motivo per cui l'assegnazione non è possibile, oppure null se è fatta. */
    public function assegna(array $dati): ?string
    {
        $ora = (int) $dati['ora'];
        $d = Docente::find($dati['supplente_id']);
        if (! isset($this->docenti[$d->id])) {
            return "{$d->nominativo} non è in servizio in quella data.";
        }
        if ($this->assenza($d->id, $ora)) {
            return "{$d->nominativo} risulta assente a quell'ora.";
        }
        if ($this->supplenze->contains(fn ($s) => $s->ora === $ora && $s->supplente_id === $d->id)) {
            return "{$d->nominativo} ha già una sostituzione a quell'ora.";
        }
        if (! $this->senzaImpegni($ora, Classe::find($dati['classe_id'] ?? Cattedra::find($dati['cattedra_id'] ?? null)?->classe_id))->has($d->id)) {
            return $this->sciopero && ! $this->orario->contains('in_cattedra', $d->id) ? "{$d->nominativo} ha il giorno libero: durante uno sciopero non si può chiamare." : "{$d->nominativo} ha lezione a quell'ora.";
        }
        $riga = isset($dati['cattedra_id']) ? $this->righe->first(fn ($r) => $r->ora === $ora && $r->cattedra_id === (int) $dati['cattedra_id']) : null;
        if (isset($dati['cattedra_id']) && ! $riga) {
            return 'Quest\'ora non è più da coprire: ricarica la pagina.';
        }
        if ($riga?->stato === 'orario') {
            return 'La classe ha l\'orario ridotto: annulla prima la variazione.';
        }
        if ($riga?->supplenza) {
            return 'Quest\'ora è già coperta: annulla prima la sostituzione.';
        }
        DB::transaction(fn () => $this->crea($riga, $d->id, ['classe_id' => $riga->classe->id ?? $dati['classe_id'], 'ora' => $ora, 'tipo' => $this->tipo($d->id, $ora, $dati['tipo'] ?? null), 'note' => $dati['note'] ?? null]));

        return null;
    }

    private function crea(?object $riga, int $docente, array $dati): SupplenzaOraria
    {
        // Le coperture di chi nel frattempo si è assentato non valgono più.
        foreach ($riga ? $this->supplenze->filter(fn ($s) => $s->ora === $riga->ora && $s->richiesta_id === null && $s->classe_id === $riga->classe->id && in_array($s->cattedra_id, [null, $riga->cattedra_id], true) && $this->assenza($s->supplente_id, $s->ora)) : [] as $vecchia) {
            $vecchia->delete();
        }

        return SupplenzaOraria::create($dati + ['data' => $this->data, 'cattedra_id' => $riga?->cattedra_id, 'docente_assente_id' => $riga?->docente_assente_id, 'supplente_id' => $docente]);
    }

    /**
     * Copre le ore scoperte con i docenti a disposizione: prima chi insegna nella classe, poi gli altri,
     * a parità chi quest'anno ne ha fatte meno. Un'ora per docente, scegliendo gli abbinamenti che accontentano più classi.
     *
     * @return array{assegnate: int, scoperte: int}
     */
    public function genera(): array
    {
        $anno = anno_corrente();
        $fatte = SupplenzaOraria::when($anno, fn ($q) => $q->whereBetween('data', [$anno->inizio->format('Y-m-d'), $anno->fine->format('Y-m-d')]))->selectRaw('supplente_id, count(*) as n')->groupBy('supplente_id')->pluck('n', 'supplente_id')->all();
        $scoperte = $this->righe->where('stato', 'scoperta');
        $assegnate = 0;
        DB::transaction(function () use ($scoperte, &$fatte, &$assegnate) {
            foreach ($scoperte->groupBy('ora') as $ora => $righe) {
                $righe = $righe->values();
                $liberi = $this->aDisposizione($ora)->keys()->sortBy(fn ($id) => $fatte[$id] ?? 0)->values()->all();
                $scelto = $this->abbina($righe, $liberi);
                $resto = array_values(array_diff($liberi, array_keys($scelto)));
                $perRiga = array_flip($scelto);
                foreach ($righe as $i => $r) {
                    $id = $perRiga[$i] ?? null;
                    if ($id === null && ($k = array_find_key($resto, fn ($d) => $this->vicino($d, $r->classe))) !== null) {
                        $id = $resto[$k];
                        unset($resto[$k]);
                    }
                    if ($id) {
                        $this->crea($r, $id, ['classe_id' => $r->classe->id, 'ora' => $r->ora, 'tipo' => 'disposizione', 'automatica' => true]);
                        $fatte[$id] = ($fatte[$id] ?? 0) + 1;
                        $assegnate++;
                    }
                }
            }
        });

        return ['assegnate' => $assegnate, 'scoperte' => $scoperte->count() - $assegnate];
    }

    /**
     * Abbinamento massimo fra ore scoperte e docenti della stessa classe (cammini aumentanti).
     *
     * @return array<int, int> docente => indice della riga
     */
    private function abbina(Collection $righe, array $liberi): array
    {
        $di = [];
        $prova = function (int $i, array &$visti) use (&$prova, &$di, $righe, $liberi): bool {
            foreach ($liberi as $d) {
                if (isset($visti[$d]) || ! isset($this->insegna[$righe[$i]->classe->id][$d])) {
                    continue;
                }
                $visti[$d] = true;
                if (! isset($di[$d]) || $prova($di[$d], $visti)) {
                    $di[$d] = $i;

                    return true;
                }
            }

            return false;
        };
        foreach ($righe->keys() as $i) {
            $visti = [];
            $prova($i, $visti);
        }

        return $di;
    }

    /**
     * Copia da mostrare a docenti e studenti. Senza il sostegno, che direbbe in quale classe c'è un alunno seguito,
     * e vuota nei giorni di sciopero, quando farebbe capire chi ha aderito.
     */
    public function pubblico(): self
    {
        $q = clone $this;
        $q->righe = $this->sciopero || $this->chiusura ? collect() : $this->righe->filter(fn ($r) => $r->supplenza && ! $r->supplenza->cattedra?->sostegno())->values();

        return $q;
    }

    /**
     * Sostituzioni divise per foglio (A3 verticale) e per ora. Un'ora resta intera su un foglio, se ci sta:
     * la cella dell'ora è unica e nel PDF non può continuare sulla pagina dopo.
     *
     * @return list<list<Collection<int, object>>>
     */
    public function fogli(int $primo = 850, int $altri = 1000): array
    {
        // Altezza in punti: il testo lungo va a capo.
        $alta = fn (object $r) => 18 + 18 * max(1, (int) ceil(mb_strlen((string) $r->locale) / 19), (int) ceil(mb_strlen($r->supplenza->supplente->nominativo) / 21), (int) ceil(mb_strlen($r->nome) / 11));
        $fogli = [[]];
        $resta = $primo;
        foreach ($this->righe->filter(fn ($r) => $r->supplenza)->groupBy('ora') as $righe) {
            $serve = max(75, $righe->sum($alta));
            if ($serve > $resta && $resta < $primo && ($serve <= $altri || $resta < 200)) {
                $fogli[] = [];
                $resta = $altri;
            }
            $parte = collect();
            foreach ($righe as $r) {
                if ($alta($r) > $resta) {
                    $fogli[array_key_last($fogli)][] = $parte;
                    $fogli[] = [];
                    $parte = collect();
                    $resta = $altri;
                }
                $parte->push($r);
                $resta -= $alta($r);
            }
            $fogli[array_key_last($fogli)][] = $parte;
            $resta -= max(0, 75 - $parte->sum($alta));
        }

        return array_values(array_filter($fogli));
    }

    /** Avvisa nel registro chi non lo è ancora stato. */
    public function avvisa(): int
    {
        $da = $this->righe->pluck('supplenza')->filter()->whereNull('avvisato_il');
        foreach ($da->groupBy('supplente_id') as $sue) {
            if ($u = $sue[0]->supplente->user) {
                $this->notifiche->invia([$u], 'sostituzione', 'Sostituzioni del '.$this->data->format('d/m/Y'), $sue->map(fn ($s) => "{$s->ora}ª ora in {$s->classe->nome}")->join(', ').'.', route('home'));
            }
        }
        SupplenzaOraria::whereIn('id', $da->pluck('id'))->update(['avvisato_il' => now()]);

        return $da->pluck('supplente_id')->unique()->count();
    }
}
