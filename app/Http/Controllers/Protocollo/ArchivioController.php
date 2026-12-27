<?php

namespace App\Http\Controllers\Protocollo;

use App\Http\Controllers\Controller;
use App\Models\Alunno;
use App\Models\Protocollo\Fascicolo;
use App\Models\Protocollo\Registrazione;
use App\Models\Protocollo\Voce;
use App\Models\User;
use App\Services\Fascicoli;
use App\Services\PacchettiProtocollo;
use App\Services\Protocollo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Fascicoli dell'archivio documentale. */
class ArchivioController extends Controller
{
    public function __construct(private Fascicoli $fascicoli) {}

    /** Fascicolo scelto nella ricerca: f:id esistente, s:id studente, p:id persona della scuola. */
    public static function daScelta(string $x, User $u): ?Fascicolo
    {
        if (! preg_match('/^([fsp]):(\d+)$/', $x, $m)) {
            return null;
        }
        $f = match ($m[1]) {
            'f' => Fascicolo::find($m[2]), 's' => ($a = Alunno::find($m[2])) ? app(Fascicoli::class)->studente($a) : null, 'p' => ($p = User::find($m[2])) && $p->personale() ? app(Fascicoli::class)->personale($p) : null,
        };

        return $f && $f->vede($u) ? $f : null;
    }

    private static function parole(Builder $q, string $testo, array $campi): Builder
    {
        foreach (array_slice(array_filter(explode(' ', $testo)), 0, 5) as $p) {
            $q->where(fn ($w) => collect($campi)->each(fn ($c) => $w->orWhere($c, 'like', "%$p%")));
        }

        return $q;
    }

    public function index(Request $request)
    {
        $u = $request->user();
        $f = $request->validate(['q' => 'nullable|string|max:100', 'tipo' => ['nullable', Rule::in(array_keys(config('protocollo.fascicoli')))], 'stato' => 'nullable|in:aperti,chiusi']);
        $q = trim($f['q'] ?? '');

        return view('protocollo.fascicoli.index', [
            'fascicoli' => self::parole(Fascicolo::visibili($u), $q, ['oggetto', 'codice'])->with(['voce', 'soggetto'])->withCount('registrazioni')->whereNull('genitore_id')
                ->when($f['tipo'] ?? null, fn ($x, $t) => $x->where('tipo', $t))->when($f['stato'] ?? null, fn ($x, $s) => $s === 'aperti' ? $x->whereNull('chiuso_il') : $x->whereNotNull('chiuso_il'))
                ->orderBy('oggetto')->paginate(30)->withQueryString(),
            'q' => $q, 'conteggi' => Fascicolo::visibili($u)->whereNull('genitore_id')->selectRaw('tipo, count(*) as n')->groupBy('tipo')->pluck('n', 'tipo'), 'voci' => Voce::scelte(),
        ]);
    }

    public function cerca(Request $request)
    {
        $u = $request->user();
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $trovati = self::parole(Fascicolo::visibili($u), $q, ['oggetto', 'codice'])->with('soggetto')->whereNull('chiuso_il')->orderBy('oggetto')->limit(8)->get();
        // Studenti e personale senza fascicolo: si apre quando lo si sceglie.
        $soggetti = $trovati->groupBy('soggetto_type')->map->pluck('soggetto_id');
        $studenti = self::parole(Alunno::query(), $q, ['cognome', 'nome'])->whereNotIn('id', $soggetti[(new Alunno)->getMorphClass()] ?? [])->orderBy('cognome')->orderBy('nome')->limit(6)->get();
        $persone = self::parole(User::where('attivo', true)->whereNotIn('ruolo', ['studente', 'genitore']), $q, ['cognome', 'nome'])->whereNotIn('id', $soggetti[(new User)->getMorphClass()] ?? [])->orderBy('cognome')->limit(4)->get();

        return response()->json([
            ...$trovati->map(fn ($f) => ['valore' => "f:{$f->id}", 'nome' => $f->oggetto, 'nota' => implode(', ', array_filter([$f->precisazione, $f->codice]))]),
            ...$studenti->map(fn ($a) => ['valore' => "s:{$a->id}", 'nome' => $a->nominativo, 'nota' => Fascicolo::precisa($a) ?: 'Studente']),
            ...$persone->map(fn ($p) => ['valore' => "p:{$p->id}", 'nome' => $p->nominativo, 'nota' => implode(', ', array_filter([Fascicolo::precisa($p), $p->ruolo->etichetta()]))]),
        ]);
    }

    private function valida(Request $request): array
    {
        return $request->validate(['oggetto' => 'required|string|max:250', 'tipo' => ['nullable', Rule::in(['affare', 'serie'])], 'voce_id' => ['nullable', 'exists:protocollo_voci,id'], 'genitore_id' => 'nullable|exists:fascicoli,id', 'descrizione' => 'nullable|string|max:1000', 'collocazione' => 'nullable|string|max:200', 'riservato' => 'nullable|boolean']);
    }

    public function store(Request $request)
    {
        $d = $this->valida($request);
        if (! empty($d['genitore_id'])) {
            $p = Fascicolo::findOrFail($d['genitore_id']);
            $this->consenti($p->vede($request->user()));
            abort_if($p->chiuso_il, 422, 'Il fascicolo è chiuso.');
        } elseif (empty($d['voce_id'])) {
            throw ValidationException::withMessages(['voce_id' => 'Scegli la classificazione.']);
        }
        // Chi apre un fascicolo riservato ne resta responsabile, così può continuare a usarlo.
        $f = $this->fascicoli->apri(['tipo' => $d['tipo'] ?? 'affare', 'riservato' => $request->boolean('riservato'), 'responsabile_id' => $request->boolean('riservato') ? $request->user()->id : null] + $d);

        return $this->fatto('Fascicolo aperto.', 'protocollo.fascicoli.show', $f);
    }

    public function studente(Request $request, Alunno $alunno)
    {
        return redirect()->route('protocollo.fascicoli.show', $this->fascicoli->studente($alunno));
    }

    public function personale(Request $request, User $user)
    {
        abort_unless($user->personale(), 404);

        return redirect()->route('protocollo.fascicoli.show', $this->fascicoli->personale($user));
    }

    public function show(Request $request, Fascicolo $fascicolo)
    {
        $u = $request->user();
        $this->consenti($fascicolo->vede($u));
        $righe = $fascicolo->registrazioni()->with(['soggetti', 'assegnazioni', 'origine', 'documenti'])->get();

        return view('protocollo.fascicoli.show', ['f' => $fascicolo->load(['voce', 'genitore', 'soggetto', 'responsabile', 'sottofascicoli' => fn ($q) => $q->withCount('registrazioni')]), 'gruppi' => $righe->groupBy(fn ($r) => $r->vede($u) ? ($r->tipo_documento ?: 'Altri documenti') : 'Documenti riservati'), 'quanti' => $righe->count(), 'voci' => Voce::scelte($fascicolo->voce_id)]);
    }

    public function update(Request $request, Fascicolo $fascicolo)
    {
        $u = $request->user();
        $this->consenti($fascicolo->vede($u));
        $d = $this->valida($request);
        if ($fascicolo->riservato && ! $request->boolean('riservato')) {
            $this->consenti($u->dirigenza());
        }
        $fascicolo->update(array_intersect_key($d, array_flip(['voce_id', 'descrizione', 'collocazione'])) + ['riservato' => $request->boolean('riservato')] + ($fascicolo->soggetto_id || $fascicolo->chiave ? [] : ['oggetto' => $d['oggetto']]) + ($request->boolean('riservato') && ! $fascicolo->responsabile_id ? ['responsabile_id' => $u->id] : []));

        return $this->fatto('Fascicolo aggiornato.');
    }

    public function stato(Request $request, Fascicolo $fascicolo)
    {
        $this->consenti($fascicolo->vede($request->user()));
        $fascicolo->chiuso_il ? $this->fascicoli->riapri($fascicolo) : $this->fascicoli->chiudi($fascicolo);

        return $this->fatto($fascicolo->chiuso_il ? 'Fascicolo chiuso.' : 'Fascicolo riaperto.');
    }

    /** Aggiunge un documento già protocollato, indicandone il numero oppure partendo dalla sua scheda. */
    public function inserisci(Request $request, Fascicolo $fascicolo)
    {
        $u = $request->user();
        $this->consenti($fascicolo->vede($u));
        $d = $request->validate(['numero' => ['required', 'regex:#^\s*\d{1,7}\s*/\s*\d{4}\s*$#']], ['numero.regex' => 'Scrivi numero e anno, per esempio 15/2026.']);
        [$n, $anno] = array_map('intval', explode('/', $d['numero']));
        $r = Registrazione::firstWhere(['anno' => $anno, 'numero' => $n]);
        if (! $r || ! $r->vede($u)) {
            throw ValidationException::withMessages(['numero' => 'Questo protocollo non si trova.']);
        }

        return $this->metti($fascicolo, $r);
    }

    private function metti(Fascicolo $f, Registrazione $r)
    {
        try {
            $this->fascicoli->inserisci($f, $r);
            app(Protocollo::class)->annota($r, 'fascicolo', null, $f->nome);
        } catch (LogicException $e) {
            return back()->withErrors($e->getMessage());
        }

        return $this->fatto("Inserito nel fascicolo {$f->nome}.");
    }

    /** Dalla scheda del protocollo: il fascicolo si sceglie con la ricerca. */
    public function fascicola(Request $request, Registrazione $registrazione)
    {
        $u = $request->user();
        $this->consenti($registrazione->vede($u));
        $scelti = $request->validate(['fascicoli' => 'required|array|max:20', 'fascicoli.*' => 'string|max:20'], ['fascicoli.required' => 'Scegli almeno un fascicolo.'])['fascicoli'];
        $risposta = $this->fatto('Documento inserito nel fascicolo.');
        foreach ($scelti as $x) {
            if ($f = self::daScelta($x, $u)) {
                $risposta = $this->metti($f, $registrazione);
            }
        }

        return $risposta;
    }

    public function togli(Request $request, Fascicolo $fascicolo, Registrazione $registrazione)
    {
        $u = $request->user();
        $this->consenti($fascicolo->vede($u) && $registrazione->vede($u));
        abort_if($fascicolo->chiuso_il, 422, 'Il fascicolo è chiuso.');
        $this->fascicoli->togli($fascicolo, $registrazione);

        return $this->fatto('Tolto dal fascicolo: il protocollo resta nel registro.');
    }

    public function zip(Request $request, Fascicolo $fascicolo, PacchettiProtocollo $pacchetti)
    {
        $this->consenti($fascicolo->vede($request->user()));

        return response()->download($pacchetti->fascicolo($fascicolo, $request->user()), 'fascicolo-'.Str::slug($fascicolo->codice.' '.$fascicolo->oggetto).'.zip', ['Cache-Control' => 'no-store, private'])->deleteFileAfterSend();
    }
}
