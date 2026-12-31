<?php

namespace App\Services;

use App\Models\Alunno;
use App\Models\Classe;
use App\Models\LetturaScrutinio;
use App\Models\Pagellina;
use App\Models\Scrutinio;
use App\Models\ScrutinioEsito;
use App\Models\ScrutinioVoto;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Pagelle, comunicazioni dei recuperi e pagelline per le famiglie, con la conferma di lettura di ogni persona. */
class LettureScrutinio
{
    public const TIPI = ['pagella' => 'Pagella', 'recuperi' => 'Comunicazione dei recuperi', 'pagellina' => 'Pagellina'];

    public function __construct(private GestoreScrutinio $gestore, private Notifiche $notifiche) {}

    /** Scrutini pubblicati dell'anno. Dopo un cambio di classe vale quello della classe frequentata alla fine del periodo. */
    public function scrutini(Alunno $alunno, Classe $classe): Collection
    {
        return Scrutinio::with(['periodo', 'classe'])->whereIn('classe_id', $alunno->iscrizioni()->whereIn('classe_id', $classe->dellAnno())->select('classe_id'))->whereNotNull('pubblicato_il')->get()
            ->filter(fn ($s) => $this->gestore->alunni($s)->contains('id', $alunno->id))->sortBy('periodo.inizio')->values();
    }

    /** Studenti con insufficienze da comunicare, oppure con l'elaborato di cittadinanza da presentare. @return Collection<int, int> */
    public function conCarenze(Scrutinio $s): Collection
    {
        $voti = $s->voti()->with('materia')->get()->filter->insufficiente()->pluck('alunno_id');
        $elaborato = $s->differibile() ? $s->esiti()->where('comportamento', 6)->pluck('alunno_id') : collect();

        return $voti->merge($elaborato)->unique()->values();
    }

    /** Dopo lo scrutinio differito la pagella di chi aveva il giudizio sospeso è nuova. */
    private function versione(Scrutinio $s, ?ScrutinioEsito $e): Carbon
    {
        return $e?->esito === 'sospeso' && $s->integrativo_chiuso_il?->gt($s->pubblicato_il) ? $s->integrativo_chiuso_il : $s->pubblicato_il;
    }

    /**
     * Documenti che la famiglia può leggere, dal più recente.
     *
     * @return Collection<int, array{tipo: string, id: int, titolo: string, periodo: string, versione: Carbon, url: string}>
     */
    public function documenti(Alunno $alunno, Classe $classe): Collection
    {
        $elenco = collect();
        foreach ($this->scrutini($alunno, $classe) as $s) {
            $esito = $s->esiti()->where('alunno_id', $alunno->id)->first();
            $elenco[] = $this->voce('pagella', $s->id, $s->periodo->nome, $this->versione($s, $esito), route('scrutini.pagella', [$s, $alunno]));
            if ($this->conCarenze($s)->contains($alunno->id)) {
                $elenco[] = $this->voce('recuperi', $s->id, $s->periodo->nome, $s->pubblicato_il, route('scrutini.recuperi', [$s, $alunno]));
            }
        }
        $pagelline = Pagellina::with('periodo')->whereNotNull('pubblicata_il')->whereIn('classe_id', $classe->dellAnno())
            ->whereHas('studenti', fn ($q) => $q->where('alunno_id', $alunno->id)->whereNotNull('dati'))->get();
        foreach ($pagelline as $p) {
            $elenco[] = $this->voce('pagellina', $p->id, $p->periodo->nome, $p->pubblicata_il, route('pagelline.studente', [$p, $alunno]), $p->titolo);
        }

        return $elenco->sortByDesc('versione')->values();
    }

    /** Insufficienze dei periodi non finali, a scrutinio pubblicato, con l'esito del recupero fatto in classe. */
    public function recuperi(Alunno $alunno, Classe $classe): Collection
    {
        $scrutini = $this->scrutini($alunno, $classe)->filter(fn ($s) => $s->chiuso() && ! $s->periodo->finale);

        return ScrutinioVoto::with(['materia', 'recuperoInCorso', 'scrutinio' => fn ($q) => $q->with(['classe', 'periodo'])])
            ->whereIn('scrutinio_id', $scrutini->pluck('id'))->where('alunno_id', $alunno->id)->get()
            ->filter->insufficiente()->sortBy(fn ($v) => $v->scrutinio->periodo->inizio->format('Y-m-d').$v->materia->nome)->values();
    }

    private function voce(string $tipo, int $id, string $periodo, Carbon $versione, string $url, ?string $titolo = null): array
    {
        return ['tipo' => $tipo, 'id' => $id, 'titolo' => $titolo ?? self::TIPI[$tipo], 'periodo' => $periodo, 'versione' => $versione, 'url' => $url];
    }

    /** Gli stessi documenti con la lettura di questa persona. */
    public function per(User $u, Alunno $alunno, Classe $classe): Collection
    {
        $letture = LetturaScrutinio::where(['user_id' => $u->id, 'alunno_id' => $alunno->id])->get()->keyBy(fn ($l) => $this->chiave($l->tipo, $l->documento_id, $l->versione));

        return $this->documenti($alunno, $classe)->map(fn ($d) => $d + ['lettura' => $letture[$this->chiave($d['tipo'], $d['id'], $d['versione'])] ?? null]);
    }

    private function chiave(string $tipo, int $id, Carbon $versione): string
    {
        return "$tipo-$id-".$versione->format('YmdHis');
    }

    private function trova(Alunno $alunno, string $tipo, int $id): ?array
    {
        return $alunno->classe ? $this->documenti($alunno, $alunno->classe)->first(fn ($d) => $d['tipo'] === $tipo && $d['id'] === $id) : null;
    }

    /** Annota che un genitore o lo studente ha aperto il documento; il personale non lascia traccia fra le letture. */
    public function aperto(User $u, Alunno $alunno, string $tipo, int $id): void
    {
        if ($u->famiglia() && $d = $this->trova($alunno, $tipo, $id)) {
            LetturaScrutinio::firstOrCreate(['user_id' => $u->id, 'alunno_id' => $alunno->id, 'tipo' => $tipo, 'documento_id' => $id, 'versione' => $d['versione']], ['aperta_il' => now()]);
        }
    }

    /** @return ?string motivo per cui non si può confermare */
    public function conferma(User $u, Alunno $alunno, string $tipo, int $id): ?string
    {
        $d = $this->trova($alunno, $tipo, $id);
        abort_unless($d, 404);
        $l = LetturaScrutinio::where(['user_id' => $u->id, 'alunno_id' => $alunno->id, 'tipo' => $tipo, 'documento_id' => $id, 'versione' => $d['versione']])->first();
        if (! $l) {
            return 'Apri prima il documento, poi conferma di averlo letto.';
        }
        if (! $l->confermata_il) {
            $l->update(['confermata_il' => now()]);
        }

        return null;
    }

    /** Documenti che questa persona deve ancora confermare, per tutti i suoi figli. */
    public function daConfermare(User $u): Collection
    {
        return $u->alunniSeguiti()->filter(fn ($a) => $a->classe)->mapWithKeys(fn ($a) => [$a->id => ['alunno' => $a, 'quanti' => $this->per($u, $a, $a->classe)->filter(fn ($d) => ! $d['lettura']?->confermata_il)->count()]])->filter(fn ($r) => $r['quanti']);
    }

    /* ---------- Lato scuola ---------- */

    /** Chi ha letto e confermato i documenti di uno scrutinio. @return array<string, Collection> tipo => righe */
    public function delloScrutinio(Scrutinio $s): array
    {
        $alunni = $this->gestore->alunni($s);
        $esiti = $s->esiti()->get()->keyBy('alunno_id');
        $carenze = $this->conCarenze($s);

        return array_filter([
            'pagella' => $this->righe('pagella', $s->id, $alunni, fn ($a) => $this->versione($s, $esiti[$a->id] ?? null)),
            'recuperi' => $this->righe('recuperi', $s->id, $alunni->whereIn('id', $carenze), fn () => $s->pubblicato_il),
        ], fn ($r) => $r->isNotEmpty());
    }

    public function dellaPagellina(Pagellina $p): Collection
    {
        return $this->righe('pagellina', $p->id, Alunno::whereIn('id', $p->studenti()->whereNotNull('dati')->select('alunno_id'))->orderBy('cognome')->orderBy('nome')->get(), fn () => $p->pubblicata_il);
    }

    private function righe(string $tipo, int $id, Collection $alunni, callable $versione): Collection
    {
        $alunni->each->loadMissing(['genitori.user', 'user']);
        $letture = LetturaScrutinio::where(['tipo' => $tipo, 'documento_id' => $id])->get()->groupBy('alunno_id');

        return $alunni->flatMap(function ($a) use ($letture, $versione) {
            $v = $versione($a);

            return $a->genitori->map(fn ($g) => ['chi' => 'Genitore', 'nome' => $g->nominativo, 'utente' => $g->user])->push(['chi' => 'Studente', 'nome' => $a->nominativo, 'utente' => $a->user])
                ->map(fn ($p) => $p + ['alunno' => $a, 'accesso' => (bool) $p['utente']?->attivo,
                    'lettura' => $p['utente'] ? ($letture[$a->id] ?? collect())->first(fn ($l) => $l->user_id === $p['utente']->id && $l->versione->equalTo($v)) : null]);
        })->values();
    }

    /** Avvisa ogni genitore e ogni studente. @param iterable<Alunno> $alunni */
    public function avvisa(iterable $alunni, string $titolo): void
    {
        foreach ($alunni as $a) {
            $a->loadMissing('genitori');
            $this->notifiche->invia($a->genitori->pluck('user_id')->push($a->user_id)->filter()->unique()->values(), 'scrutinio', "$titolo di {$a->nome}", 'Apri il documento e conferma di averlo letto.', route('famiglia.show', [$a, 'scrutini']));
        }
    }

    /** Ricorda la conferma a chi manca. @return int persone avvisate */
    public function sollecita(Collection $righe, string $titolo): int
    {
        $mancano = $righe->filter(fn ($r) => $r['accesso'] && ! $r['lettura']?->confermata_il);
        foreach ($mancano->groupBy(fn ($r) => $r['alunno']->id) as $r) {
            $a = $r[0]['alunno'];
            $this->notifiche->invia($r->pluck('utente.id'), 'scrutinio', "Da confermare: $titolo di {$a->nome}", 'Apri il documento e conferma di averlo letto.', route('famiglia.show', [$a, 'scrutini']));
        }

        return $mancano->pluck('utente.id')->unique()->count();
    }
}
