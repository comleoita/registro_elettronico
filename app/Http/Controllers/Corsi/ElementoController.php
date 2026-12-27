<?php

namespace App\Http\Controllers\Corsi;

use App\Http\Controllers\Controller;
use App\Models\Allegato;
use App\Models\AnnoScolastico;
use App\Models\Corsi\Annuncio;
use App\Models\Corsi\Argomento;
use App\Models\Corsi\Consegna;
use App\Models\Corsi\Corso;
use App\Models\Corsi\Elemento;
use App\Models\Corsi\Griglia;
use App\Models\Materiale;
use App\Models\User;
use App\Services\ClasseVirtuale;
use App\Services\CorrezioneQuiz;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Materiali, compiti e quiz del corso, divisi per argomento. */
class ElementoController extends Controller
{
    /** File che si possono guardare senza scaricarli. */
    private const APRIBILI = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];

    public function __construct(private ClasseVirtuale $servizio) {}

    /** Elementi che l'utente può vedere, senza una richiesta per riga. */
    private function visibili(Corso $corso, User $u, array $con = []): Collection
    {
        $q = $corso->elementi()->with($con + ['destinatari', 'argomento']);
        if ($u->famiglia()) {
            $alunni = $corso->alunniDi($u);
            $q->with(['consegne' => fn ($c) => $c->whereIn('alunno_id', $alunni->pluck('id'))])
                ->whereIn('id', $alunni->flatMap(fn ($a) => Elemento::where('corso_id', $corso->id)->assegnatiA($a)->pluck('id'))->unique());
        } else {
            $q->withCount(['consegne as consegnati' => fn ($c) => $c->whereIn('stato', ['consegnata', 'restituita'])->whereNotNull('consegnata_il'), 'consegne as attesa' => fn ($c) => $c->where('stato', 'consegnata')])
                ->when(! $corso->insegna($u), fn ($w) => $w->pubblicati());
        }

        return $q->get()->each(fn ($e) => $e->setRelation('corso', $corso));
    }

    public function lezioni(Request $request, Corso $corso)
    {
        $u = $request->user();
        $this->consenti($corso->vede($u));

        return view('corsi.lezioni', ['corso' => $corso, 'gestisce' => $corso->gestisce($u), 'argomenti' => $corso->argomenti, 'elementi' => $this->visibili($corso, $u, ['materiale.allegati', 'allegati'])->groupBy(fn ($e) => $e->argomento_id ?? 0)]);
    }

    public function compiti(Request $request, Corso $corso)
    {
        $u = $request->user();
        $this->consenti($corso->vede($u));
        $elementi = $this->visibili($corso, $u)->whereIn('tipo', ['compito', 'quiz'])->sortBy(fn ($e) => $e->scadenza?->timestamp ?? PHP_INT_MAX);
        // Prima ciò che è ancora aperto, dal più vicino; poi i passati, dal più recente.
        [$passati, $attivi] = $elementi->partition(fn ($e) => $e->pubblicato() && $e->scaduto());

        return view('corsi.compiti', ['corso' => $corso, 'gestisce' => $corso->gestisce($u), 'attivi' => $attivi->values(), 'passati' => $passati->reverse()->values(), 'totale' => $u->famiglia() ? 0 : $corso->alunni()->count()]);
    }

    public function show(Request $request, Elemento $elemento, CorrezioneQuiz $quiz)
    {
        $u = $request->user();
        $corso = $elemento->corso;
        $this->consenti($elemento->vede($u));
        $dati = ['elemento' => $elemento->load(['allegati', 'materiale.allegati', 'argomento', 'autore', 'domande']), 'corso' => $corso, 'gestisce' => $corso->gestisce($u), 'quiz' => $quiz];
        if ($u->famiglia()) {
            $suoi = $u->alunniSeguiti()->filter(fn ($a) => $elemento->assegnatoA($a))->values();
            $a = $suoi->firstWhere('id', $request->integer('alunno')) ?? $suoi->first();
            $c = $elemento->consegne()->with(['allegati', 'votoRegistro'])->where('alunno_id', $a->id)->first();
            $c?->setRelation('elemento', $elemento);

            return view('corsi.elemento-studente', $dati + ['alunno' => $a, 'figli' => $suoi, 'consegna' => $c, 'studente' => $u->alunno?->is($a) ?? false,
                'messaggi' => $u->alunno && $c ? $c->messaggi()->with('autore')->get() : collect(),
                'tentativi' => $elemento->tipo === 'quiz' ? $elemento->tentativi()->where('alunno_id', $a->id)->get()->each(fn ($t) => $t->setRelation('elemento', $elemento)) : collect()]);
        }
        $alunni = $elemento->alunni();
        $consegne = $elemento->consegne()->with('votoRegistro')->get()->each(fn ($c) => $c->setRelation('elemento', $elemento))->keyBy('alunno_id');

        return view('corsi.elemento', $dati + [
            'alunni' => $alunni, 'consegne' => $consegne, 'cattedra' => $corso->gestisce($u) ? $corso->cattedraVoti($u) : null, 'griglie' => Griglia::where('user_id', $u->id)->orderBy('nome')->get(),
            'tentativi' => $elemento->tipo === 'quiz' ? $elemento->tentativi()->get()->groupBy('alunno_id') : collect(),
        ]);
    }

    // --- Creazione e modifica

    private function modulo(Corso $corso, Elemento $elemento, User $u)
    {
        return view('corsi.modulo', [
            'corso' => $corso, 'elemento' => $elemento, 'argomenti' => $corso->argomenti, 'gruppi' => $corso->gruppi, 'alunni' => $corso->alunni(),
            'griglie' => Griglia::where('user_id', $u->id)->orderBy('nome')->get(), 'materiali' => $this->materiali($u)->when($elemento->materiale_id, fn ($c) => $c->push($elemento->materiale)->unique('id')),
        ]);
    }

    /** Materiali già condivisi dal docente nel registro. Quelli del sostegno no: qui li vedrebbe tutta la classe. */
    private function materiali(User $u): Collection
    {
        return $u->docente ? Materiale::with(['classe', 'materia'])->where('docente_id', $u->docente->id)->whereRelation('materia', 'tipo', '!=', 'sostegno')->orderByDesc('id')->limit(100)->get() : new Collection;
    }

    public function crea(Request $request, Corso $corso, string $tipo)
    {
        $this->consenti($corso->gestisce($request->user()));

        return $this->modulo($corso, new Elemento(['tipo' => $tipo, 'corso_id' => $corso->id, 'per_tutti' => true, 'ritardi' => true, 'da_consegnare' => true, 'agenda' => ['compito' => 'compito', 'quiz' => 'verifica'][$tipo] ?? null, 'quiz' => $tipo === 'quiz' ? Elemento::QUIZ : null,
            'argomento_id' => $request->integer('argomento') ?: null]), $request->user());
    }

    public function modifica(Request $request, Elemento $elemento)
    {
        $this->consenti($elemento->corso->gestisce($request->user()));

        return $this->modulo($elemento->corso, $elemento, $request->user());
    }

    public function salva(Request $request, Corso $corso)
    {
        $this->consenti($corso->gestisce($request->user()));
        $request->validate(['tipo' => ['required', Rule::in(array_keys(Elemento::TIPI))]]);
        $e = new Elemento(['corso_id' => $corso->id, 'tipo' => $request->input('tipo'), 'autore_id' => $request->user()->id, 'ordine' => 1 + (int) $corso->elementi()->max('ordine')]);
        $this->scrivi($request, $e->setRelation('corso', $corso));
        if ($e->tipo === 'quiz') {
            return $this->fatto('Quiz creato in bozza: ora aggiungi le domande.', 'corsi.domande', $e);
        }

        return $this->fatto(match (true) {
            $e->pubblicato() => Elemento::TIPI[$e->tipo].' pubblicato.', $e->programmato() => 'Pubblicazione programmata per il '.$e->pubblicato_il->format('d/m/Y H:i').'.', default => 'Bozza salvata.'
        }, 'corsi.elementi.show', $e);
    }

    public function aggiorna(Request $request, Elemento $elemento)
    {
        $this->consenti($elemento->corso->gestisce($request->user()));
        $this->scrivi($request, $elemento);

        return $this->fatto('Modifiche salvate.', 'corsi.elementi.show', $elemento);
    }

    private function scrivi(Request $request, Elemento $e): void
    {
        $u = $request->user();
        $corso = $e->corso;
        $consegna = $e->tipo !== 'materiale';
        $dati = $request->validate([
            'titolo' => 'required|string|max:160', 'testo' => 'nullable|string|max:100000', 'link' => 'nullable|url:http,https|max:500',
            'argomento_id' => ['nullable', Rule::exists('corso_argomenti', 'id')->where('corso_id', $corso->id)], 'nuovo_argomento' => 'nullable|string|max:120',
            'materiale_id' => ['nullable', Rule::in($this->materiali($u)->pluck('id')->push($e->materiale_id)->filter())],
            'allegati' => 'nullable|array|max:10', 'allegati.*' => self::REGOLE_FILE, 'togli' => 'nullable|array', 'togli.*' => 'integer',
            'scadenza' => 'nullable|date|after_or_equal:'.$corso->annoScolastico->inizio->format('Y-m-d').'|before_or_equal:'.$corso->annoScolastico->fine->format('Y-m-d').' 23:59',
            'agenda' => 'nullable|in:compito,verifica', 'griglia_id' => 'nullable|string|max:20',
            'pubblica' => 'nullable|in:ora,data,bozza', 'pubblica_il' => 'required_if:pubblica,data|nullable|date',
            'destinatari' => 'nullable|in:tutti,scelti', 'gruppi' => 'nullable|array', 'gruppi.*' => Rule::exists('corso_gruppi', 'id')->where('corso_id', $corso->id), 'alunni' => 'nullable|array', 'alunni.*' => 'integer',
            'quiz.durata' => 'nullable|integer|between:1,600', 'quiz.tentativi' => 'nullable|integer|between:1,20', 'quiz.risultati' => ['nullable', Rule::in(array_keys(Elemento::RISULTATI))],
        ], ['pubblica_il.required_if' => 'Scegli quando pubblicare.'], ['pubblica_il' => 'data di pubblicazione', 'quiz.durata' => 'tempo massimo', 'quiz.tentativi' => 'numero di tentativi']);
        $tutti = $request->input('destinatari', 'tutti') === 'tutti';
        $alunni = array_map(intval(...), $dati['alunni'] ?? []);
        abort_if(array_diff($alunni, $corso->alunni()->pluck('id')->all()), 422, 'Uno studente scelto non è nel corso.');
        $errore = match (true) {
            ! $tutti && ! $alunni && empty($dati['gruppi']) => ['alunni' => 'Scegli a chi assegnare, oppure "Tutto il corso".'],
            $e->tipo === 'quiz' && ($dati['quiz']['risultati'] ?? '') === 'scadenza' && empty($dati['scadenza']) => ['scadenza' => 'Per mostrare i risultati dopo la scadenza serve una scadenza.'],
            default => null,
        };
        if ($errore) {
            throw ValidationException::withMessages($errore);
        }
        $e->fill(['titolo' => $dati['titolo'], 'testo' => $dati['testo'] ?? null, 'link' => $dati['link'] ?? null, 'materiale_id' => $dati['materiale_id'] ?? null, 'per_tutti' => $tutti]);
        if ($consegna) {
            $e->fill(['scadenza' => $dati['scadenza'] ?? null, 'ritardi' => $request->boolean('ritardi'), 'agenda' => $dati['agenda'] ?? null]);
            // Un orario non indicato vale tutta la giornata.
            if ($e->scadenza && strlen($dati['scadenza']) <= 10) {
                $e->scadenza = $e->scadenza->setTime(23, 59);
            }
        }
        if ($e->tipo === 'compito') {
            $e->da_consegnare = $request->boolean('da_consegnare');
            $this->scegliGriglia($e, $dati['griglia_id'] ?? '', $u);
        }
        if ($e->tipo === 'quiz') {
            $e->quiz = ['durata' => isset($dati['quiz']['durata']) ? (int) $dati['quiz']['durata'] : null, 'tentativi' => isset($dati['quiz']['tentativi']) ? (int) $dati['quiz']['tentativi'] : null,
                'casuale' => $request->boolean('quiz.casuale'), 'risultati' => $dati['quiz']['risultati'] ?? 'mano', 'corrette' => $request->boolean('quiz.corrette')];
        }
        // Un quiz nasce sempre in bozza: si pubblica dopo aver scritto le domande.
        if (! $e->pubblicato() && $e->tipo !== 'quiz' && isset($dati['pubblica'])) {
            $e->pubblicato_il = match ($dati['pubblica']) {
                'ora' => now(), 'data' => Carbon::parse($dati['pubblica_il']), default => null
            };
        }
        DB::transaction(function () use ($e, $dati, $tutti, $alunni, $corso) {
            $e->argomento_id = filled($dati['nuovo_argomento'] ?? null)
                ? $corso->argomenti()->firstOrCreate(['titolo' => trim($dati['nuovo_argomento'])], ['ordine' => 1 + (int) $corso->argomenti()->max('ordine')])->id : ($dati['argomento_id'] ?? null);
            $e->save();
            $e->destinatari()->delete();
            if (! $tutti) {
                $e->destinatari()->createMany([...array_map(fn ($g) => ['gruppo_id' => $g], $dati['gruppi'] ?? []), ...array_map(fn ($a) => ['alunno_id' => $a], array_unique($alunni))]);
            }
            $e->unsetRelation('destinatari');
        });
        foreach ($e->allegati()->whereIn('id', $dati['togli'] ?? [])->get() as $a) {
            Storage::delete($a->percorso);
            $a->delete();
        }
        $this->allega($request, $e);
        $this->servizio->pubblica($e);
    }

    /** Il compito tiene una copia della griglia. Con correzioni già fatte resta quella che c'è. */
    private function scegliGriglia(Elemento $e, string $scelta, User $u): void
    {
        if ($scelta === 'attuale' || ($e->exists && $e->consegne()->whereNotNull('livelli')->exists())) {
            return;
        }
        $g = $scelta === '' ? null : Griglia::where('user_id', $u->id)->findOrFail($scelta);
        $e->griglia = $g ? $g->dati + ['nome' => $g->nome] : null;
    }

    public function pubblica(Request $request, Elemento $elemento)
    {
        $this->consenti($elemento->corso->gestisce($request->user()));
        $dati = $request->validate(['quando' => 'required|in:ora,data,bozza', 'pubblica_il' => 'required_if:quando,data|nullable|date'], ['pubblica_il.required_if' => 'Scegli quando pubblicare.']);
        if ($dati['quando'] === 'bozza') {
            if ($elemento->consegne()->where('stato', '!=', 'bozza')->exists() || $elemento->tentativi()->exists()) {
                return back()->withErrors('Ci sono già lavori degli studenti: non può tornare in bozza.');
            }
            $elemento->update(['pubblicato_il' => null]);
            $this->servizio->pubblica($elemento);

            return $this->fatto('Riportato in bozza: gli studenti non lo vedono più.');
        }
        if ($elemento->tipo === 'quiz' && ! $elemento->domande()->exists()) {
            return back()->withErrors('Aggiungi almeno una domanda prima di pubblicare il quiz.');
        }
        $elemento->update(['pubblicato_il' => $dati['quando'] === 'ora' ? now() : Carbon::parse($dati['pubblica_il'])]);
        $this->servizio->pubblica($elemento);

        return $this->fatto($elemento->pubblicato() ? 'Pubblicato.' : 'Pubblicazione programmata per il '.$elemento->pubblicato_il->format('d/m/Y H:i').'.', 'corsi.elementi.show', $elemento);
    }

    public function elimina(Request $request, Elemento $elemento)
    {
        $this->consenti($elemento->corso->gestisce($request->user()));
        // Valutazioni e lavori consegnati non si cancellano con un clic.
        if ($elemento->consegne()->whereNotNull('voto_id')->exists()) {
            return back()->withErrors('Ci sono voti riportati nel registro: prima vanno tolti da lì.');
        }
        $this->servizio->elimina($elemento);

        return $this->fatto('Eliminato.', $elemento->tipo === 'materiale' ? 'corsi.lezioni' : 'corsi.compiti', $elemento->corso);
    }

    /** Scambia la voce con quella vicina e rinumera l'elenco. */
    private function scambia(\Illuminate\Support\Collection $voci, int $id, string $verso): void
    {
        $i = $voci->search(fn ($v) => $v->id === $id);
        $j = $i + ($verso === 'su' ? -1 : 1);
        $voci = $voci->values()->all();
        if (isset($voci[$j])) {
            [$voci[$i], $voci[$j]] = [$voci[$j], $voci[$i]];
        }
        foreach ($voci as $n => $v) {
            $v->newQuery()->whereKey($v->id)->update(['ordine' => $n + 1]);
        }
    }

    public function sposta(Request $request, Elemento $elemento)
    {
        $this->consenti($elemento->corso->gestisce($request->user()));
        $request->validate(['verso' => 'required|in:su,giu']);
        $this->scambia($elemento->corso->elementi()->where('argomento_id', $elemento->argomento_id)->get()->toBase(), $elemento->id, $request->input('verso'));

        return redirect(route('corsi.lezioni', $elemento->corso)."#elemento-$elemento->id");
    }

    // --- Argomenti

    public function creaArgomento(Request $request, Corso $corso)
    {
        $this->consenti($corso->gestisce($request->user()));
        $corso->argomenti()->firstOrCreate($request->validate(['titolo' => 'required|string|max:120']), ['ordine' => 1 + (int) $corso->argomenti()->max('ordine')]);

        return $this->fatto('Argomento aggiunto.', 'corsi.lezioni', $corso);
    }

    public function aggiornaArgomento(Request $request, Argomento $argomento)
    {
        $this->consenti($argomento->corso->gestisce($request->user()));
        $argomento->update($request->validate(['titolo' => 'required|string|max:120']));

        return $this->fatto('Argomento rinominato.');
    }

    public function spostaArgomento(Request $request, Argomento $argomento)
    {
        $this->consenti($argomento->corso->gestisce($request->user()));
        $request->validate(['verso' => 'required|in:su,giu']);
        $this->scambia($argomento->corso->argomenti()->get()->toBase(), $argomento->id, $request->input('verso'));

        return redirect(route('corsi.lezioni', $argomento->corso)."#argomento-$argomento->id");
    }

    public function eliminaArgomento(Request $request, Argomento $argomento)
    {
        $this->consenti($argomento->corso->gestisce($request->user()));
        $argomento->delete();

        return $this->fatto('Argomento eliminato: i suoi contenuti sono in "Senza argomento".');
    }

    // --- Riuso

    /** Corsi da cui il docente può copiare, di tutti gli anni. */
    private function fonti(User $u): \Illuminate\Support\Collection
    {
        return AnnoScolastico::whereIn('id', Corso::select('anno_scolastico_id'))->orderByDesc('inizio')->get()->flatMap(fn ($a) => $this->servizio->delDocente($u, $a))->filter(fn ($c) => $c->insegna($u));
    }

    public function riusa(Request $request, Corso $corso)
    {
        $u = $request->user();
        $this->consenti($corso->gestisce($u));
        $fonti = $this->fonti($u);
        $da = $fonti->firstWhere('id', $request->integer('da'));
        $piene = Elemento::whereIn('corso_id', $fonti->pluck('id'))->distinct()->pluck('corso_id');

        return view('corsi.riusa', ['corso' => $corso, 'fonti' => $fonti->whereIn('id', $piene), 'da' => $da, 'elementi' => $da?->elementi()->with('argomento')->get() ?? collect()]);
    }

    public function copia(Request $request, Corso $corso)
    {
        $u = $request->user();
        $this->consenti($corso->gestisce($u));
        $dati = $request->validate(['elementi' => 'required|array|max:200', 'elementi.*' => 'integer'], ['elementi.required' => 'Scegli almeno un contenuto da copiare.']);
        $elementi = Elemento::with(['corso.persone', 'argomento', 'allegati', 'domande'])->whereIn('id', $dati['elementi'])->orderBy('ordine')->orderBy('id')->get();
        $this->consenti($elementi->every(fn ($e) => $e->corso->insegna($u)));
        $n = $this->servizio->copia($elementi, $corso, $u);

        return $this->fatto(($n === 1 ? 'Contenuto copiato' : "$n contenuti copiati").' in bozza: controlla le date e pubblica quando vuoi.', 'corsi.lezioni', $corso);
    }

    // --- File

    /** File di un materiale didattico del registro collegato all'elemento: lo apre chi vede l'elemento. */
    public function materiale(Request $request, Elemento $elemento, Allegato $allegato)
    {
        $this->consenti($elemento->vede($request->user()) && $elemento->materiale && $allegato->allegabile_type === $elemento->materiale->getMorphClass() && $allegato->allegabile_id === $elemento->materiale_id);

        return Storage::download($allegato->percorso, $allegato->nome);
    }

    /** Apre nel browser PDF e immagini, con lo stesso permesso dello scaricamento. */
    public function apri(Request $request, Allegato $allegato)
    {
        $o = $allegato->allegabile;
        $this->consenti(($o instanceof Annuncio || $o instanceof Elemento || $o instanceof Consegna) && $o->vede($request->user()));
        $tipo = self::APRIBILI[strtolower(pathinfo($allegato->percorso, PATHINFO_EXTENSION))] ?? null;

        return $tipo ? Storage::response($allegato->percorso, $allegato->nome, ['Content-Type' => $tipo, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']) : Storage::download($allegato->percorso, $allegato->nome);
    }
}
