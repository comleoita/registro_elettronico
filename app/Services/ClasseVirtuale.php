<?php

namespace App\Services;

use App\Models\Allegato;
use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\Cattedra;
use App\Models\Corsi\Annuncio;
use App\Models\Corsi\Consegna;
use App\Models\Corsi\Corso;
use App\Models\Corsi\Elemento;
use App\Models\Corsi\Tentativo;
use App\Models\EventoAgenda;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Corsi, cose da fare, pubblicazione e copia: la parte comune a tutte le pagine della classe virtuale. */
class ClasseVirtuale
{
    public function __construct(private Notifiche $notifiche) {}

    // --- Corsi

    /** Crea i corsi che mancano per le cattedre indicate. @return list<string> chiavi */
    private function allinea(Collection $cattedre): array
    {
        $cattedre = $cattedre->reject(fn ($c) => $c->sostegno())->unique(fn ($c) => Corso::chiaveDi($c));
        $chiavi = $cattedre->map(fn ($c) => Corso::chiaveDi($c))->values()->all();
        $ci = Corso::whereIn('chiave', $chiavi)->toBase()->pluck('chiave')->flip();
        $righe = $cattedre->reject(fn ($c) => $ci->has(Corso::chiaveDi($c)))->map(fn ($c) => ['chiave' => Corso::chiaveDi($c), 'tipo' => 'cattedra', 'anno_scolastico_id' => anno_corrente()->id,
            'classe_id' => $c->classe_id, 'materia_id' => $c->materia_id, 'gruppo_id' => $c->gruppo_id, 'commenti' => true, 'created_at' => now(), 'updated_at' => now()])->values()->all();
        if ($righe) {
            Corso::insertOrIgnore($righe); // due pagine aperte insieme non creano doppioni
        }

        return $chiavi;
    }

    public function perCattedra(Cattedra $c): Corso
    {
        $this->allinea(collect([$c]));

        return Corso::where('chiave', Corso::chiaveDi($c))->firstOrFail();
    }

    /** Corsi del docente nell'anno indicato; per la dirigenza anche quelli in cui ha pubblicato qualcosa. */
    public function delDocente(User $u, ?AnnoScolastico $anno = null): Collection
    {
        $anno ??= anno_corrente();
        if (! $anno) {
            return collect();
        }
        $chiavi = [];
        if ($u->insegnante()) {
            $corrente = $anno->id === anno_corrente()?->id;
            $g = $corrente ? today() : $anno->fine;
            $cattedre = $corrente ? $u->cattedreAttive() : Cattedra::with('materia')->whereRelation('classe', 'anno_scolastico_id', $anno->id)
                ->where(fn ($q) => $q->where(fn ($w) => $w->where('docente_id', $u->docente->id)->valideIl($g))->orWhereHas('sostituzioni', fn ($s) => $s->where('supplente_id', $u->docente->id)->valideIl($g)))->get();
            // Il docente di sostegno è contitolare: trova i corsi di tutte le materie della classe.
            $classi = $cattedre->filter(fn ($c) => $c->sostegno())->pluck('classe_id')->unique();
            if ($classi->isNotEmpty()) {
                $cattedre = $cattedre->concat(Cattedra::with('materia')->whereIn('classe_id', $classi)->valideIl($g)->get());
            }
            // Negli anni passati l'educazione civica va aggiunta qui; in quello corrente è già fra le cattedre.
            if (! $corrente && $cattedre->isNotEmpty()) {
                $cattedre = $cattedre->concat(Cattedra::with('materia')->whereIn('classe_id', $cattedre->pluck('classe_id')->unique())->whereRelation('materia', 'tipo', 'civica')->get());
            }
            $chiavi = $corrente ? $this->allinea($cattedre) : $cattedre->map(fn ($c) => Corso::chiaveDi($c))->unique()->all();
        }

        return $this->completi(Corso::where('anno_scolastico_id', $anno->id)->where(fn ($q) => $q->whereIn('chiave', $chiavi)
            ->orWhereIn('id', DB::table('corso_persone')->where('user_id', $u->id)->select('corso_id'))
            ->when($u->dirigenza(), fn ($w) => $w->orWhereHas('elementi', fn ($e) => $e->where('autore_id', $u->id))->orWhereHas('annunci', fn ($a) => $a->where('autore_id', $u->id)))));
    }

    /** Corsi di uno studente: quelli rimasti senza docente e senza contenuti non si mostrano. */
    public function dellAlunno(Alunno $a, ?AnnoScolastico $anno = null): Collection
    {
        $anno ??= anno_corrente();
        if (! $anno) {
            return collect();
        }
        $chiavi = [];
        if ($anno->id === anno_corrente()?->id && $a->classe) {
            $chiavi = $this->allinea(Cattedra::with('materia')->where('classe_id', $a->classe->id)->valideIl()->get());
        }

        return $this->completi(Corso::dellAlunno($a, $anno)->where(fn ($q) => $q->whereIn('chiave', $chiavi)->orWhere('corsi.tipo', 'libero')->orWhereHas('elementi')->orWhereHas('annunci')));
    }

    /** Corsi di una classe, per la dirigenza. */
    public function dellaClasse(int $classe): Collection
    {
        $this->allinea(Cattedra::with('materia')->where('classe_id', $classe)->whereRelation('classe', 'anno_scolastico_id', anno_corrente()?->id)->valideIl()->get());

        return $this->completi(Corso::where(fn ($q) => $q->where('classe_id', $classe)->orWhereHas('classi', fn ($w) => $w->where('classi.id', $classe))));
    }

    public function liberi(): Collection
    {
        return $this->completi(Corso::where('tipo', 'libero')->where('anno_scolastico_id', anno_corrente()?->id));
    }

    private function completi(Builder $q): Collection
    {
        return $q->with(['classe.annoScolastico', 'materia', 'classi', 'persone', 'attivita', 'annoScolastico'])->get()
            ->sortBy(fn ($c) => ($c->archiviato_il ? 1 : 0).($c->libero() ? 'z' : $c->classe->ordine.$c->classe->anno.$c->classe->sezione).$c->nome)->values()->toBase();
    }

    /** Anni precedenti in cui l'utente ha avuto dei corsi. */
    public function anniPassati(User $u): Collection
    {
        return AnnoScolastico::where('fine', '<', anno_corrente()?->inizio->format('Y-m-d') ?? today()->format('Y-m-d'))->whereIn('id', Corso::select('anno_scolastico_id'))->orderByDesc('inizio')->get()
            ->filter(fn ($anno) => $this->corsiDi($u, $anno)->isNotEmpty())->values();
    }

    /** Tutti i corsi dell'utente; per i genitori quelli dei figli. */
    public function corsiDi(User $u, ?AnnoScolastico $anno = null): Collection
    {
        return $u->famiglia() ? $u->alunniSeguiti()->flatMap(fn ($a) => $this->dellAlunno($a, $anno))->unique('id')->values() : $this->delDocente($u, $anno);
    }

    // --- Da fare e da correggere

    /**
     * Compiti e quiz dell'alunno divisi per urgenza. I lavori restituiti restano in vista per un mese.
     *
     * @return array{ritardo: Collection, settimana: Collection, dopo: Collection, consegnati: Collection, restituiti: Collection}
     */
    public function daFare(Alunno $a): array
    {
        $corsi = $this->dellAlunno($a)->filter->scrivibile()->keyBy('id');
        $elementi = Elemento::with(['consegne' => fn ($q) => $q->where('alunno_id', $a->id)])->whereIn('corso_id', $corsi->keys())->whereIn('tipo', ['compito', 'quiz'])->assegnatiA($a)->orderBy('scadenza')->orderBy('id')->get()
            ->each(fn ($e) => $e->setRelation('corso', $corsi[$e->corso_id]));
        $gruppi = $elementi->groupBy(function ($e) {
            $c = $e->consegne->first();

            return match (Consegna::situazione($e, $c)) {
                'rifare' => 'settimana',
                'restituita' => $c->restituita_il > now()->subMonth() ? 'restituiti' : 'vecchi',
                'consegnata', 'ritardo' => 'consegnati',
                'manca' => $e->valutabile() ? 'ritardo' : 'vecchi',
                default => $e->scadenza && $e->scadenza <= now()->addWeek()->endOfDay() ? 'settimana' : 'dopo',
            };
        });

        return collect(['ritardo', 'settimana', 'dopo', 'consegnati', 'restituiti'])->mapWithKeys(fn ($g) => [$g => $gruppi[$g] ?? collect()])
            // Prima quelli con una scadenza.
            ->map(fn ($l, $g) => $g === 'restituiti' ? $l->sortByDesc(fn ($e) => $e->consegne->first()->restituita_il)->values() : $l->sortBy(fn ($e) => $e->scadenza?->timestamp ?? PHP_INT_MAX)->values())->all();
    }

    /** Compiti e quiz con consegne in attesa del docente. */
    public function daCorreggere(User $u): Collection
    {
        $corsi = $this->delDocente($u)->filter(fn ($c) => $c->gestisce($u))->keyBy('id');

        return Elemento::whereIn('corso_id', $corsi->keys())->withCount(['consegne as attesa' => fn ($q) => $q->where('stato', 'consegnata')])
            ->withMin(['consegne as prima' => fn ($q) => $q->where('stato', 'consegnata')], 'consegnata_il')->get()
            ->filter(fn ($e) => $e->attesa > 0)->each(fn ($e) => $e->setRelation('corso', $corsi[$e->corso_id]))
            // Nei corsi degli altri la dirigenza corregge ciò che ha assegnato lei.
            ->filter(fn ($e) => $e->autore_id === $u->id || $e->corso->suoDocente($u))->sortBy('prima')->values();
    }

    /** @return array<int, int> consegne da correggere per corso */
    public function attesePerCorso(Collection $corsi): array
    {
        return Consegna::where('stato', 'consegnata')->join('corso_elementi', 'corso_elementi.id', 'elemento_id')->whereIn('corso_id', $corsi->pluck('id'))
            ->groupBy('corso_id')->selectRaw('corso_id, count(*) as n')->toBase()->pluck('n', 'corso_id')->all();
    }

    // --- Pubblicazione, agenda e avvisi

    /** Pubblica ciò che era programmato e chiude i quiz a tempo scaduto. Lo chiama il lavoro automatico, ogni minuto. */
    public function aggiorna(): int
    {
        $n = 0;
        $pronti = Elemento::with('corso')->pubblicati()->whereNull('annunciato_il')
            ->whereHas('corso', fn ($q) => $q->where('anno_scolastico_id', anno_corrente()?->id)->whereNull('archiviato_il'))->limit(200)->get();
        foreach ($pronti as $e) {
            rescue(fn () => $this->pubblica($e));
            $n++;
        }
        $limite = now()->subSeconds(Tentativo::TOLLERANZA);
        foreach (Tentativo::with('elemento.domande')->whereNull('consegnato_il')->where('scade_il', '<', $limite)->limit(500)->get() as $t) {
            rescue(fn () => app(CorrezioneQuiz::class)->chiudi($t));
            $n++;
        }

        return $n;
    }

    /** Riporta l'elemento in agenda e, la prima volta, avvisa gli interessati. */
    public function pubblica(Elemento $e): void
    {
        $eventi = $this->agenda($e);
        // Prenota l'avviso: se due processi pubblicano insieme parte una volta sola.
        if (! $e->pubblicato() || ! $e->corso->scrivibile() || ! Elemento::whereKey($e->id)->whereNull('annunciato_il')->update(['annunciato_il' => now()])) {
            return;
        }
        // Gli impegni in agenda hanno già il loro avviso a studenti e genitori.
        if (! $eventi) {
            $alunni = $e->alunni();
            $utenti = $alunni->pluck('user_id');
            if ($e->tipo !== 'materiale') {
                $utenti = $utenti->concat(DB::table('alunno_genitore')->join('genitori', 'genitori.id', 'genitore_id')->whereIn('alunno_id', $alunni->pluck('id'))->pluck('genitori.user_id'));
            }
            $this->avvisa($utenti, ['materiale' => 'Nuovo materiale', 'compito' => 'Nuovo compito', 'quiz' => 'Nuovo quiz'][$e->tipo].' - '.$e->corso->nome,
                $e->titolo.($e->scadenza ? ', entro il '.$e->scadenza->format('d/m/Y H:i') : ''), route('corsi.elementi.show', $e));
        }
    }

    public function avvisa(iterable $utenti, string $titolo, string $testo, string $url): void
    {
        $this->notifiche->invia(collect($utenti)->reject(fn ($id) => $id === auth()->id()), 'corso', $titolo, $testo, $url);
    }

    /**
     * Impegni in agenda dell'elemento: uno per classe, aggiornati o tolti insieme a lui. Ciò che riguarda solo
     * alcuni studenti non va in agenda: la leggono tutte le famiglie della classe.
     *
     * @return int quanti sono
     */
    private function agenda(Elemento $e): int
    {
        $dove = collect();
        if ($e->agenda && $e->scadenza && $e->per_tutti && $e->pubblicato() && $e->corso->scrivibile()) {
            $dove = $e->corso->libero() ? $e->corso->classi->map(fn ($c) => ['classe_id' => $c->id, 'gruppo_id' => null, 'materia_id' => null])
                : collect([['classe_id' => $e->corso->classe_id, 'gruppo_id' => $e->corso->gruppo_id, 'materia_id' => $e->corso->materia_id]]);
        }
        $ci = EventoAgenda::where('elemento_id', $e->id)->get()->keyBy('classe_id');
        $ci->except($dove->pluck('classe_id')->all())->each->delete();
        foreach ($dove as $d) {
            $evento = $ci[$d['classe_id']] ?? new EventoAgenda(['elemento_id' => $e->id, 'autore_id' => $e->autore_id ?? auth()->id()]);
            $evento->fill($d + ['tipo' => $e->agenda, 'data' => $e->scadenza, 'titolo' => $e->titolo,
                'descrizione' => $e->testo.'<p>'.($e->valutabile() ? 'Da consegnare nella classe virtuale entro le '.$e->scadenza->format('H:i') : 'I materiali sono nella classe virtuale').'.</p>'])->save();
        }

        return $dove->count();
    }

    // --- Eliminazione e copia

    private function eliminaAllegati(Model $m): void
    {
        $m->allegati->each(function (Allegato $a) {
            Storage::delete($a->percorso);
            $a->delete();
        });
    }

    public function elimina(Elemento $e): void
    {
        DB::transaction(function () use ($e) {
            EventoAgenda::where('elemento_id', $e->id)->get()->each->delete();
            foreach ($e->consegne()->with(['allegati', 'messaggi'])->get() as $c) {
                $this->eliminaAllegati($c);
                $c->messaggi()->delete();
                $c->delete();
            }
            $e->domande()->get()->each->delete();
            $this->eliminaAllegati($e);
            $e->delete();
        });
    }

    public function eliminaAnnuncio(Annuncio $a): void
    {
        $this->eliminaAllegati($a);
        $a->messaggi()->delete();
        $a->delete();
    }

    public function eliminaCorso(Corso $c): void
    {
        DB::transaction(function () use ($c) {
            $c->elementi()->get()->each(fn ($e) => $this->elimina($e));
            $c->annunci()->get()->each(fn ($a) => $this->eliminaAnnuncio($a));
            $c->delete();
        });
    }

    /**
     * Copia materiali, compiti e quiz in un altro corso: arrivano in bozza, senza scadenza, destinatari e consegne.
     *
     * @param  Collection<int, Elemento>  $elementi
     */
    public function copia(Collection $elementi, Corso $verso, User $u): int
    {
        return DB::transaction(function () use ($elementi, $verso, $u) {
            $ordine = (int) $verso->elementi()->max('ordine');
            $argomenti = $verso->argomenti()->pluck('id', 'titolo');
            foreach ($elementi as $e) {
                $titolo = $e->argomento?->titolo;
                if ($titolo !== null && ! isset($argomenti[$titolo])) {
                    $argomenti[$titolo] = $verso->argomenti()->create(['titolo' => $titolo, 'ordine' => 1 + (int) $verso->argomenti()->max('ordine')])->id;
                }
                $nuovo = $verso->elementi()->create($e->only(['tipo', 'titolo', 'testo', 'link', 'materiale_id', 'ritardi', 'da_consegnare', 'agenda', 'griglia', 'quiz'])
                    + ['argomento_id' => $titolo === null ? null : $argomenti[$titolo], 'autore_id' => $u->id, 'ordine' => ++$ordine]);
                foreach ($e->allegati as $a) {
                    $percorso = 'allegati/'.now()->format('Y').'/'.Str::random(40).'.'.pathinfo($a->percorso, PATHINFO_EXTENSION);
                    if (Storage::exists($a->percorso) && Storage::copy($a->percorso, $percorso)) {
                        $nuovo->allegati()->create($a->only(['nome', 'mime', 'dimensione']) + ['percorso' => $percorso]);
                    }
                }
                foreach ($e->domande as $d) {
                    $nuovo->domande()->create($d->only(['ordine', 'tipo', 'testo', 'dati', 'punti', 'spiegazione', 'materia_id']) + ['user_id' => $u->id]);
                }
            }

            return $elementi->count();
        });
    }
}
