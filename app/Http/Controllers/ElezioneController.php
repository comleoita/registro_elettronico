<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Models\Elezioni\Candidato;
use App\Models\Elezioni\Collegio;
use App\Models\Elezioni\Elettore;
use App\Models\Elezioni\Elezione;
use App\Models\Elezioni\Lista;
use App\Models\Elezioni\Nomina;
use App\Models\LogAttivita;
use App\Models\Modello;
use App\Models\User;
use App\Services\CopieProtocollate;
use App\Services\Elezioni;
use App\Services\Notifiche;
use App\Services\RicercaElettori;
use App\Services\StampeElezioni;
use App\Support\CodiceFiscale;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Elezioni degli organi collegiali: la dirigenza le indice e proclama, la commissione elettorale convalida le candidature e fa lo scrutinio. */
class ElezioneController extends Controller
{
    public function __construct(private Elezioni $elezioni) {}

    /** Le regole non rispettate arrivano come messaggio, non come errore. */
    private function prova(Closure $azione, string $messaggio, ?string $rotta = null, mixed $parametri = [])
    {
        try {
            $azione();
        } catch (LogicException $e) {
            return back()->withErrors($e->getMessage());
        }

        return $this->fatto($messaggio, $rotta, $parametri);
    }

    public function index(Request $request)
    {
        $u = $request->user();

        return view('elezioni.index', [
            'daVotare' => $this->elezioni->daVotare($u),
            'nomine' => Nomina::with(['collegio.elezione', 'collegio.classe'])->where('user_id', $u->id)->latest('id')->get(),
            'elezioni' => Elezione::with('annoScolastico')->visibiliA($u)->latest('apre')->paginate(20),
        ]);
    }

    public function attiva(Request $request, string $tipo)
    {
        $this->consenti($request->user()->dirigente() && isset(config('elezioni.da_attivare')[$tipo]));
        Elezioni::attivaTipo($tipo, $request->boolean('attiva'));

        return $this->fatto($request->boolean('attiva') ? 'Attivato: ora puoi indire le elezioni.' : 'Disattivato.');
    }

    // --- Preparazione

    public function create(Request $request)
    {
        abort_unless(anno_corrente(), 422, 'Definire prima l\'anno scolastico corrente.');
        $tipo = $request->query('tipo');
        if (! isset(config('elezioni.tipi')[$tipo])) {
            return view('elezioni.tipi');
        }
        $this->consenti(Elezioni::attiva($tipo));
        $apre = $tipo === 'istituto' ? today()->addDays(45)->next(Carbon::SUNDAY)->setTime(8, 0) : today()->addDays($tipo === 'classe' ? 14 : 30)->setTime(8, 0);
        $chiude = $tipo === 'istituto' ? $apre->copy()->addDay()->setTime(13, 30) : $apre->copy()->setTime(18, 0);

        return $this->modulo(new Elezione(['tipo' => $tipo, 'titolo' => config("elezioni.tipi.$tipo.nome"), 'apre' => $apre, 'chiude' => $chiude]), Elezioni::postiPrevisti($tipo) ?: ['studenti' => 1, 'genitori' => 1], null);
    }

    private function modulo(Elezione $e, array $posti, ?array $classi)
    {
        return view('elezioni.form', ['e' => $e, 'posti' => $posti, 'classi' => $e->tipo === 'classe' ? Classe::correnti()->get() : collect(), 'scelte' => $classi, 'previsti' => Elezioni::postiPrevisti($e->tipo)]);
    }

    public function edit(Elezione $elezione)
    {
        $this->consenti($elezione->stato === 'bozza');
        $posti = $elezione->collegi->pluck('seggi', 'componente')->all();

        return $this->modulo($elezione, $posti, $elezione->tipo === 'classe' ? $elezione->collegi->pluck('classe_id')->unique()->all() : null);
    }

    /** @return array{0: array, 1: array<string, int>, 2: ?list<int>} */
    private function valida(Request $request, string $tipo): array
    {
        $classe = $tipo === 'classe';
        $dati = $request->validate([
            'titolo' => 'required|string|max:150', 'apre' => 'required|date', 'chiude' => 'required|date|after:apre', 'liste_dal' => 'nullable|date', 'liste_fino' => 'nullable|date|after:liste_dal|before:apre', 'regolamento' => 'nullable|string|max:300', 'modo_voto' => ['nullable', Rule::in(array_keys(config('elezioni.modi')))],
            'posti' => 'required|array', 'posti.*' => ['nullable', 'integer', $classe ? 'between:0,1' : 'between:0,30'], 'classi' => [$classe ? 'required' : 'nullable', 'array'], 'classi.*' => 'integer',
        ], ['classi.required' => 'Scegli almeno una classe.', 'chiude.after' => 'Il voto deve finire dopo l\'inizio.', 'liste_fino.before' => 'Le candidature devono chiudersi prima del voto.', 'posti.required' => 'Scegli chi vota.']);
        $posti = array_filter(array_map('intval', array_intersect_key($dati['posti'], array_flip(config("elezioni.tipi.$tipo.componenti")))));
        if (Elezioni::grado() === 'primo') {
            unset($posti['studenti']);
        }
        [$apre, $chiude] = [Carbon::parse($dati['apre']), Carbon::parse($dati['chiude'])];
        $errori = array_filter([
            'posti' => $posti ? null : 'Scegli almeno una componente.',
            'apre' => $apre <= now() ? 'L\'inizio del voto deve essere nel futuro.' : null,
            'chiude' => $apre->diffInMinutes($chiude) < 120 ? 'Si vota per almeno due ore.' : null,
        ]);
        if ($errori) {
            throw ValidationException::withMessages($errori);
        }
        $campi = ['tipo' => $tipo, 'titolo' => $dati['titolo'], 'apre' => $apre, 'chiude' => $chiude, 'regolamento' => $dati['regolamento'] ?? null, 'suppletiva' => $request->boolean('suppletiva'), 'modo_voto' => $dati['modo_voto'] ?? 'entrambi'];
        if ($request->has('modelli')) {
            $campi['modelli'] = $request->validate(collect(Elezione::MODELLI)->mapWithKeys(fn ($m) => ["modelli.$m" => Modello::regola($m)])->all())['modelli'] ?? null;
        }
        $campi['chiede_documento'] = $campi['modo_voto'] !== 'online' && $request->boolean('chiede_documento');
        // Dalle 9 del ventesimo alle 12 del quindicesimo giorno prima del voto (art. 32 O.M. 215/1991).
        $campi += $classe ? ['liste_dal' => null, 'liste_fino' => null] : ['liste_dal' => $dati['liste_dal'] ?? $apre->copy()->subDays(20)->setTime(9, 0), 'liste_fino' => $dati['liste_fino'] ?? $apre->copy()->subDays(15)->setTime(12, 0)];

        return [$campi, $posti, $classe ? array_map('intval', $dati['classi']) : null];
    }

    public function store(Request $request)
    {
        abort_unless(anno_corrente(), 422, 'Definire prima l\'anno scolastico corrente.');
        $tipo = $request->validate(['tipo' => ['required', Rule::in(array_keys(config('elezioni.tipi')))]])['tipo'];
        $this->consenti(Elezioni::attiva($tipo));

        return $this->fatto('Elezione preparata: controlla e poi indicila.', 'elezioni.show', $this->elezioni->crea(...[...$this->valida($request, $tipo), $request->user()]));
    }

    public function update(Request $request, Elezione $elezione)
    {
        $this->consenti($elezione->stato === 'bozza');
        [$campi, $posti, $classi] = $this->valida($request, $elezione->tipo);
        DB::transaction(function () use ($elezione, $campi, $posti, $classi) {
            $elezione->update($campi);
            $this->elezioni->collegi($elezione, $posti, $classi);
        });

        return $this->fatto('Elezione aggiornata.', 'elezioni.show', $elezione);
    }

    /** Posti e preferenze di una sola componente o classe: per esempio tre studenti nei corsi serali. */
    public function posti(Request $request, Collegio $collegio)
    {
        $this->consenti($collegio->elezione->stato === 'bozza');
        $collegio->update($request->validate(['seggi' => 'required|integer|between:1,30', 'preferenze' => 'required|integer|between:1,30|lte:seggi'], ['preferenze.lte' => 'Le preferenze non possono superare i posti.']));

        return $this->fatto('Posti aggiornati.');
    }

    public function destroy(Elezione $elezione)
    {
        $this->consenti($elezione->stato === 'bozza');
        $elezione->delete();

        return $this->fatto('Bozza eliminata.', 'elezioni.index');
    }

    public function show(Request $request, Elezione $elezione)
    {
        $u = $request->user();
        $this->consenti($elezione->vede($u));
        $this->elezioni->apri($elezione);
        $conduce = $elezione->conduce($u);
        $elezione->load(['annoScolastico', 'commissione', 'collegi' => fn ($q) => $q->withCount(['elettori as iscritti' => fn ($x) => $x->ammessi(), 'elettori as hanno_votato' => fn ($x) => $x->where('ha_votato', true), 'candidati as candidati_ammessi' => fn ($x) => $x->where('stato', 'ammessa')]), 'collegi.classe', 'collegi.liste.candidati', 'collegi.liste.firme', 'collegi.nomine', 'collegi.candidati' => fn ($q) => $elezione->tipo === 'classe' ? $q->where(fn ($w) => $w->where('eletto', true)->orWhere('voti', '>', 0)) : $q]);
        $io = Elettore::di($u)->whereIn('collegio_id', $elezione->collegi->pluck('id'))->get()->keyBy('collegio_id');

        return view('elezioni.show', [
            'e' => $elezione, 'fase' => $elezione->fase(), 'conduce' => $conduce, 'dirige' => $u->dirigenza(), 'io' => $io,
            // Chi vota vede le candidature della propria componente, chi conduce tutte.
            'collegi' => $conduce || $elezione->stato === 'proclamata' ? $elezione->collegi : $elezione->collegi->whereIn('id', $io->keys())->values(),
            'firme' => $elezione->tipo === 'istituto' || $elezione->tipo === 'consulta' ? $elezione->collegi->mapWithKeys(fn ($c) => [$c->id => $c->firmeNecessarie()]) : collect(),
            'senzaCredenziali' => $conduce && ! $elezione->conSeggio() && in_array($elezione->fase(), ['bozza', 'candidature', 'voto'], true) ? $this->elezioni->senzaCredenziali($elezione) : 0,
            'schede' => $conduce ? DB::table('elezioni_schede')->whereIn('collegio_id', $elezione->collegi->pluck('id'))->count() : null,
        ]);
    }

    public function indici(Request $request, Elezione $elezione)
    {
        $this->consenti($elezione->stato === 'bozza');

        return $this->prova(fn () => $this->elezioni->indici($elezione, $request->user()), $elezione->conListe() ? 'Elezione indetta: gli elettori sono stati avvisati.' : 'Elezione indetta. Gli elettori riceveranno un avviso all\'apertura del voto.');
    }

    /** Il voto si può solo prolungare: chiudere prima farebbe scegliere il momento a chi vede l'affluenza. */
    public function proroga(Request $request, Elezione $elezione)
    {
        $this->consenti(in_array($elezione->fase(), ['candidature', 'voto'], true));
        $dati = $request->validate(['chiude' => 'required|date|after:'.$elezione->chiude->format('Y-m-d H:i')], ['chiude.after' => 'La nuova chiusura deve essere successiva a quella attuale.']);
        $elezione->update(['chiude' => $dati['chiude']]);
        if ($elezione->manifesto_il) {
            // Il manifesto con la nuova data prende un altro numero.
            $elezione->update(['manifesto_il' => null]);
            $this->elezioni->manifesto($elezione);
        }

        return $this->fatto('Chiusura del voto spostata.');
    }

    public function annulla(Request $request, Elezione $elezione)
    {
        $motivo = $request->validate(['motivo' => 'required|string|max:300'])['motivo'];

        return $this->prova(fn () => $this->elezioni->annulla($elezione, $motivo), 'Elezione annullata.', 'elezioni.index');
    }

    public function commissione(Request $request, Elezione $elezione)
    {
        $this->consenti(! in_array($elezione->stato, ['proclamata', 'annullata'], true));
        $ruoli = $request->validate(['persone' => 'nullable|array|max:9', 'persone.*' => ['required', Rule::in(array_keys(config('elezioni.commissione')))]])['persone'] ?? [];
        $conta = array_count_values($ruoli);
        if (($conta['presidente'] ?? 0) > 1 || ($conta['segretario'] ?? 0) > 1) {
            return back()->withErrors('Ci possono essere un solo presidente e un solo segretario.');
        }
        $persone = User::where('attivo', true)->whereIn('id', array_keys($ruoli))->pluck('id');
        if (Candidato::whereIn('collegio_id', $elezione->collegi()->reorder()->where('modo', '!=', 'tutti')->select('id'))->whereNotIn('stato', ['rifiutata', 'esclusa'])->whereHas('elettore', fn ($q) => $q->whereIn('user_id', $persone))->exists()) {
            return back()->withErrors('Chi è candidato non può far parte della commissione elettorale.');
        }
        $elezione->commissione()->sync($persone->mapWithKeys(fn ($id) => [$id => ['ruolo' => $ruoli[$id]]])->all());

        return $this->fatto('Commissione elettorale aggiornata.');
    }

    /** Persone della scuola per nome, per comporre la commissione. */
    public function persone(Request $request)
    {
        return $this->cerca(User::where('attivo', true), 'cognome', $request)->orderBy('cognome')->orderBy('nome')->limit(12)->get()->map(fn ($u) => ['valore' => $u->id, 'nome' => $u->nominativo, 'nota' => $u->ruolo->etichetta()]);
    }

    private function cerca($query, string $campo, Request $request)
    {
        $parole = array_filter(explode(' ', trim((string) $request->query('q'))));
        foreach ($parole as $p) {
            $query->where(fn ($w) => $w->where($campo, 'like', "%$p%")->when($campo === 'cognome', fn ($x) => $x->orWhere('nome', 'like', "%$p%")));
        }

        return $parole ? $query : $query->whereRaw('1 = 0');
    }

    // --- Candidature

    private function elettore(Request $request, Collegio $c): ?Elettore
    {
        return Elettore::di($request->user())->firstWhere('collegio_id', $c->id);
    }

    /** Chi conduce può registrare le candidature arrivate su carta fino al voto, gli elettori solo nei giorni stabiliti. */
    private function candida(Request $request, Collegio $c): void
    {
        $e = $c->elezione;
        $this->consenti($c->modo !== 'tutti' && $e->fase() === 'candidature' && ($e->conduce($request->user()) || ($e->raccoglieCandidature() && $this->elettore($request, $c) !== null)));
    }

    /** Elettori della componente, per scegliere i candidati. */
    public function elettoriPerNome(Request $request, Collegio $collegio)
    {
        $this->candida($request, $collegio);

        return $this->cerca($collegio->elettori()->ammessi(), 'nome', $request)->limit(12)->get()->map(fn ($x) => ['valore' => $x->id, 'nome' => $x->nome, 'nota' => $collegio->componente === 'studenti' ? $x->nota : '']);
    }

    public function nuovaLista(Request $request, Collegio $collegio)
    {
        $this->candida($request, $collegio);
        $this->consenti($collegio->modo === 'liste');

        return view('elezioni.lista', ['c' => $collegio, 'e' => $collegio->elezione, 'conduce' => $collegio->elezione->conduce($request->user()), 'firme' => $collegio->firmeNecessarie()]);
    }

    public function salvaLista(Request $request, Collegio $collegio)
    {
        $this->candida($request, $collegio);
        $this->consenti($collegio->modo === 'liste');
        $u = $request->user();
        $carta = $request->boolean('carta') && $collegio->elezione->conduce($u);
        $dati = $request->validate(['motto' => 'required|string|max:120', 'candidati' => 'required|array|max:'.$collegio->candidatiMassimi(), 'candidati.*' => 'integer|distinct', 'firme_carta' => [$carta ? 'required' : 'exclude', 'integer', 'between:0,2000']], ['candidati.required' => 'Aggiungi almeno un candidato.', 'candidati.max' => "I candidati possono essere al massimo {$collegio->candidatiMassimi()}."]);
        $scelti = $collegio->elettori()->ammessi()->whereIn('id', $dati['candidati'])->get()->keyBy('id');
        $gia = $collegio->candidati()->whereIn('elettore_id', $dati['candidati'])->first();
        if ($scelti->count() !== count($dati['candidati']) || $gia) {
            return back()->withInput()->withErrors($gia ? "{$gia->nome} è già in un'altra lista." : 'Si può candidare solo chi è nell\'elenco degli elettori.');
        }
        if ($nome = $this->inCommissione($collegio->elezione, $scelti)) {
            return back()->withInput()->withErrors("$nome fa parte della commissione elettorale e non può candidarsi.");
        }
        $lista = DB::transaction(function () use ($collegio, $dati, $scelti, $carta, $u) {
            $l = $collegio->liste()->create(['motto' => $dati['motto'], 'firme_carta' => $carta ? $dati['firme_carta'] : 0, 'autore_id' => $u->id]);
            foreach (array_values($dati['candidati']) as $i => $id) {
                $l->candidati()->create(['collegio_id' => $collegio->id, 'elettore_id' => $id, 'ordine' => $i + 1, 'stato' => $carta || $scelti[$id]->user_id === $u->id ? 'accettata' : 'invitato']);
            }
            $io = $carta ? null : $collegio->elettori()->di($u)->first();
            if ($io && ! DB::table('elezioni_firme')->where(['collegio_id' => $collegio->id, 'elettore_id' => $io->id])->exists()) {
                $l->firme()->attach($io->id, ['collegio_id' => $collegio->id]);
            }

            return $l;
        });
        $invitati = $lista->candidati()->where('stato', 'invitato')->get()->map(fn ($x) => $x->elettore->user_id)->filter();
        app(Notifiche::class)->invia($invitati, 'elezione', 'Ti hanno proposto come candidato', "Lista \"{$lista->motto}\". Accetta o rifiuta dalla pagina dell'elezione.", route('elezioni.show', $collegio->elezione_id));

        return $this->fatto('Lista creata. Quando è completa premi "Presenta".', 'elezioni.show', $collegio->elezione_id);
    }

    /** Nome del primo elettore che siede in commissione, se c'è. */
    private function inCommissione(Elezione $e, iterable $elettori): ?string
    {
        $membri = $e->commissione->pluck('id');

        return collect($elettori)->first(fn ($x) => $x->user_id && $membri->contains($x->user_id))?->nome;
    }

    /** Ogni elettore può firmare una sola lista; la firma si può togliere finché la lista non è presentata. */
    public function firma(Request $request, Lista $lista)
    {
        $c = $lista->collegio;
        $io = $this->elettore($request, $c);
        $this->consenti($io !== null && $lista->stato === 'raccolta' && $c->elezione->raccoglieCandidature());
        if ($lista->firme()->whereKey($io->id)->exists()) {
            $lista->firme()->detach($io->id);

            return $this->fatto('Firma tolta.');
        }
        $riuscita = DB::table('elezioni_firme')->insertOrIgnore(['lista_id' => $lista->id, 'collegio_id' => $c->id, 'elettore_id' => $io->id]);

        return $riuscita ? $this->fatto('Hai firmato la lista.') : back()->withErrors('Hai già firmato un\'altra lista: se ne può firmare una sola.');
    }

    public function rispondi(Request $request, Candidato $candidato)
    {
        $c = $candidato->collegio;
        $this->consenti($candidato->elettore->user_id === $request->user()->id && $candidato->stato === 'invitato' && $c->elezione->fase() === 'candidature');
        $candidato->update(['stato' => $request->boolean('accetta') ? 'accettata' : 'rifiutata']);
        if ($candidato->stato === 'rifiutata') {
            $candidato->delete(); // può così accettare un'altra lista
        }

        return $this->fatto($request->boolean('accetta') ? 'Candidatura accettata.' : 'Candidatura rifiutata.');
    }

    private function curaLista(Request $request, Lista $l): bool
    {
        return $l->autore_id === $request->user()->id || $l->collegio->elezione->conduce($request->user());
    }

    public function presenta(Request $request, Lista $lista)
    {
        $c = $lista->collegio;
        $this->consenti($lista->stato === 'raccolta' && $this->curaLista($request, $lista));
        $this->candida($request, $c);
        if ($manca = $lista->load(['candidati', 'firme'])->mancanze()) {
            return back()->withErrors($manca);
        }
        DB::transaction(fn () => $lista->update(['stato' => 'presentata', 'presentata_il' => now(), 'numero' => (int) $c->liste()->lockForUpdate()->max('numero') + 1]));

        return $this->fatto("Lista presentata con il numero {$lista->romano}: ora la esamina la commissione elettorale.");
    }

    public function eliminaLista(Request $request, Lista $lista)
    {
        $this->consenti(in_array($lista->stato, ['raccolta', 'presentata'], true) && $lista->collegio->elezione->fase() === 'candidature' && $this->curaLista($request, $lista));
        $lista->delete();

        return $this->fatto('Lista ritirata.');
    }

    public function convalidaLista(Request $request, Lista $lista)
    {
        $e = $lista->collegio->elezione;
        $this->consenti($e->conduce($request->user()) && in_array($lista->stato, ['presentata', 'ammessa', 'esclusa'], true) && $e->fase() === 'candidature' && ! $e->manifesto_il);
        $dati = $request->validate(['ammessa' => 'required|boolean', 'motivo' => 'required_if:ammessa,0|nullable|string|max:300'], ['motivo.required_if' => 'Scrivi il motivo.']);
        if ($dati['ammessa'] && ($nome = $this->inCommissione($e, $lista->candidati->map->elettore))) {
            return back()->withErrors("$nome fa parte della commissione elettorale: va prima sostituito.");
        }
        DB::transaction(function () use ($lista, $dati) {
            $lista->update(['stato' => $dati['ammessa'] ? 'ammessa' : 'esclusa', 'motivo' => $dati['ammessa'] ? null : $dati['motivo']]);
            $lista->candidati()->update(['stato' => $dati['ammessa'] ? 'ammessa' : 'esclusa']);
        });

        return $this->fatto($dati['ammessa'] ? 'Lista ammessa.' : 'Lista non ammessa.');
    }

    /** Candidatura di una persona sola, dove non ci sono liste. */
    public function candidatura(Request $request, Collegio $collegio)
    {
        $this->candida($request, $collegio);
        $this->consenti($collegio->modo === 'singole');
        $conduce = $collegio->elezione->conduce($request->user());
        $x = $request->filled('elettori') && $conduce ? $collegio->elettori()->ammessi()->find($request->input('elettori.0')) : $this->elettore($request, $collegio);
        if (! $x) {
            return back()->withErrors('Scegli una persona dall\'elenco degli elettori.');
        }
        if ($nome = $this->inCommissione($collegio->elezione, [$x])) {
            return back()->withErrors("$nome fa parte della commissione elettorale e non può candidarsi.");
        }
        $collegio->candidati()->firstOrCreate(['elettore_id' => $x->id], ['stato' => 'presentata']);

        return $this->fatto('Candidatura presentata: ora la esamina la commissione elettorale.');
    }

    public function ritira(Request $request, Candidato $candidato)
    {
        $e = $candidato->collegio->elezione;
        $this->consenti($candidato->lista_id === null && $candidato->collegio->modo === 'singole' && $e->fase() === 'candidature' && ! $e->manifesto_il && ($candidato->elettore->user_id === $request->user()->id || $e->conduce($request->user())));
        $candidato->delete();

        return $this->fatto('Candidatura ritirata.');
    }

    public function convalidaCandidato(Request $request, Candidato $candidato)
    {
        $e = $candidato->collegio->elezione;
        $this->consenti($e->conduce($request->user()) && $candidato->collegio->modo === 'singole' && $e->fase() === 'candidature' && ! $e->manifesto_il);
        $candidato->update(['stato' => $request->boolean('ammessa') ? 'ammessa' : 'esclusa']);

        return $this->fatto($request->boolean('ammessa') ? 'Candidatura ammessa.' : 'Candidatura non ammessa.');
    }

    /** Convalidate le candidature si pubblica il manifesto: da qui in poi non cambiano più. */
    public function manifesto(Request $request, Elezione $elezione)
    {
        $this->consenti($elezione->conduce($request->user()) && $elezione->conListe() && $elezione->fase() === 'candidature' && ! $elezione->manifesto_il);
        if (Lista::whereIn('collegio_id', $elezione->collegi->pluck('id'))->where('stato', 'presentata')->exists() || Candidato::whereIn('collegio_id', $elezione->collegi->pluck('id'))->where('stato', 'presentata')->exists()) {
            return back()->withErrors('Ci sono candidature da convalidare.');
        }
        if (now() < $elezione->liste_fino) {
            return back()->withErrors('Si possono presentare candidature fino al '.$elezione->liste_fino->format('d/m/Y H:i').': il manifesto si pubblica dopo.');
        }
        $this->elezioni->manifesto($elezione);

        return $this->fatto('Manifesto pubblicato.');
    }

    // --- Elettori

    public function elettori(Request $request, Elezione $elezione)
    {
        $this->consenti($elezione->conduce($request->user()) && $elezione->stato !== 'bozza');
        $elezione->load('collegi.classe');
        $c = $elezione->collegi->firstWhere('id', $request->integer('elenco')) ?? $elezione->collegi->first();
        // La ricerca resta anche dopo aver preparato un codice; il codice fiscale non passa mai dall'indirizzo della pagina.
        $sessione = "elezioni.ricerca.{$elezione->id}";
        if ($request->hasAny(['tutti', 'elenco', 'page'])) {
            $request->session()->forget($sessione);
        }
        $ricerca = $request->session()->get($sessione);

        return view('elezioni.elettori', [
            'e' => $elezione, 'c' => $c, 'ricerca' => $ricerca, 'massimo' => RicercaElettori::MASSIMO,
            'persone' => $ricerca ? app(RicercaElettori::class)->cerca($elezione, $ricerca['cognome'], $ricerca['nome'], $ricerca['fiscale']) : null, 'fase' => $elezione->fase(),
            'elettori' => $c->elettori()->paginate(50)->withQueryString(),
            // Chi ha votato lo vede solo la commissione, come nel registro di un seggio; che cosa e quando non è scritto da nessuna parte.
            'mostraVoto' => $elezione->chiude <= now(), 'seggio' => $elezione->opzioniSeggio(),
        ]);
    }

    /** Cerca in tutti gli elenchi, per nome o con la tessera sanitaria: il codice fiscale basta da solo. */
    public function trova(Request $request, Elezione $elezione)
    {
        $this->consenti($elezione->conduce($request->user()) && $elezione->stato !== 'bozza');
        $dati = array_map(fn ($x) => trim((string) $x), $request->validate(['cognome' => 'nullable|string|max:80', 'nome' => 'nullable|string|max:80', 'fiscale' => 'nullable|string|max:40']) + ['cognome' => '', 'nome' => '', 'fiscale' => '']);
        // Il lettore scrive dove si trova il cursore, anche nella casella sbagliata.
        $fiscale = RicercaElettori::fiscale($dati['fiscale']) ?? RicercaElettori::fiscale($dati['cognome']) ?? RicercaElettori::fiscale($dati['nome']);
        $pagina = fn (array $altro = []) => redirect()->route('elezioni.elettori', [$elezione] + $altro);
        if (! $fiscale && $dati['fiscale'] !== '') {
            return $pagina()->withErrors('Il codice fiscale non è completo: leggi di nuovo la tessera oppure cerca per cognome e nome.');
        }
        if (! $fiscale && $dati['cognome'].$dati['nome'] === '') {
            return $pagina(['tutti' => 1]);
        }
        $request->session()->put("elezioni.ricerca.{$elezione->id}", $fiscale ? ['cognome' => '', 'nome' => '', 'fiscale' => $fiscale] : ['cognome' => $dati['cognome'], 'nome' => $dati['nome'], 'fiscale' => null]);

        return $pagina();
    }

    private function cambiaElettori(Request $request, Collegio $c, array $fasi): void
    {
        $this->consenti($c->elezione->conduce($request->user()) && in_array($c->elezione->fase(), $fasi, true));
    }

    public function aggiungiElettore(Request $request, Collegio $collegio)
    {
        $this->cambiaElettori($request, $collegio, ['candidature', 'voto']);
        if (! $collegio->elezione->conSeggio()) {
            return back()->withErrors('Si vota solo online: chi non è nel registro non potrebbe votare.');
        }
        $request->merge(['codice_fiscale' => mb_strtoupper(trim((string) $request->input('codice_fiscale'))) ?: null]);
        $dati = $request->validate(['nome' => ['required', 'string', 'max:150', Rule::unique('elezioni_elettori')->where('collegio_id', $collegio->id)], 'nota' => 'nullable|string|max:150', 'codice_fiscale' => ['nullable', 'string', fn ($a, $v, $errore) => CodiceFiscale::valido($v) || $errore('Il codice fiscale non è valido.')]], ['nome.unique' => 'È già nell\'elenco.']);
        if (isset($collegio->esito['diritto']) || isset($collegio->esito['a_sorte'])) {
            return back()->withErrors('Per questa componente non si vota: l\'elenco non si può più cambiare.');
        }
        $this->elezioni->aggiungiElettore($collegio, $dati['nome'], $dati['nota'] ?? null, $dati['codice_fiscale'] ?? null);

        return $this->fatto('Elettore aggiunto. Per farlo votare a scuola prepara il suo codice.');
    }

    /** Chi non ha diritto al voto (per esempio per una sospensione) si toglie prima dell'apertura. */
    public function escludi(Request $request, Elettore $elettore)
    {
        $this->cambiaElettori($request, $elettore->collegio, ['candidature']);
        $motivo = $request->boolean('riammetti') ? null : $request->validate(['motivo' => 'required|string|max:200'])['motivo'];
        if ($motivo && Candidato::where('elettore_id', $elettore->id)->exists()) {
            return back()->withErrors('È candidato: prima va ritirata la candidatura.');
        }
        $elettore->update(['escluso' => $motivo]);
        LogAttivita::scrivi($motivo ? 'elettore tolto' : 'elettore riammesso', $elettore->collegio->elezione, ['elettore' => $elettore->nome, 'elenco' => $elettore->collegio->nome]);

        return $this->fatto($motivo ? 'Tolto dall\'elenco degli elettori.' : 'Riammesso nell\'elenco.');
    }

    public function codice(Request $request, Elettore $elettore)
    {
        $c = $elettore->collegio;
        $this->cambiaElettori($request, $c, ['voto']);
        $documento = null;
        if ($c->elezione->chiede_documento && $c->elezione->conSeggio()) {
            $request->merge(['documento_numero' => mb_strtoupper(trim((string) $request->input('documento_numero')))]);
            $documento = $request->validate([
                'documento_tipo' => ['required', Rule::in(array_keys(config('elezioni.documenti')))],
                'documento_altro' => 'nullable|required_if:documento_tipo,altro|string|max:100',
                'documento_numero' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9 \/.\-]{2,}$/'],
            ], ['documento_tipo.required' => 'Scegli il tipo di documento.', 'documento_altro.required_if' => 'Scrivi quale documento è.', 'documento_numero.required' => 'Scrivi il numero del documento.', 'documento_numero.regex' => 'Il numero del documento può contenere solo lettere e cifre.']);
            $documento['documento_altro'] = $documento['documento_tipo'] === 'altro' ? $documento['documento_altro'] : null;
        }
        try {
            $codice = $this->elezioni->codice($elettore, $documento);
        } catch (LogicException $e) {
            return back()->withErrors($e->getMessage());
        }

        $e = $c->elezione;

        return back()->with('codice_voto', [$elettore->nome, $codice, [
            'data' => $e->apre->format('d/m/Y'),
            'votazione' => 'Votazione per '.config("elezioni.votazione.{$e->tipo}").($c->classe ? ' della '.$c->classe->nome : ''),
            'ruolo' => config("elezioni.votante.{$c->componente}"),
            'elenco' => $c->nome,
            'scade' => $elettore->fresh()->codice_scade?->format('H:i'),
        ]]);
    }

    /** Tipo di codice e stampa del tagliando: li sceglie la commissione quando apre il seggio. */
    public function opzioniSeggio(Request $request, Elezione $elezione)
    {
        $this->consenti($elezione->conduce($request->user()) && $elezione->conSeggio() && in_array($elezione->fase(), ['candidature', 'voto'], true));
        $dati = $request->validate(['codice' => ['required', Rule::in(array_keys(config('elezioni.codici')))], 'carta' => 'required|integer|between:40,210']);
        $elezione->update(['seggio' => ['codice' => $dati['codice'], 'carta' => (int) $dati['carta'], 'stampa' => $request->boolean('stampa')]]);

        return $this->fatto('Impostazioni del seggio salvate.');
    }

    public function tagliandi(Request $request, Elezione $elezione, string $formato)
    {
        $this->consenti($elezione->conduce($request->user()) && $elezione->conSeggio() && in_array($elezione->fase(), ['candidature', 'voto'], true));

        return app(StampeElezioni::class)->tagliandi($elezione, $formato)->download("schede-monouso-$formato.pdf");
    }

    // --- Scrutinio e nomine

    public function scrutina(Request $request, Elezione $elezione)
    {
        $this->consenti($elezione->conduce($request->user()));

        return $this->prova(fn () => $this->elezioni->scrutina($elezione, $request->user()), 'Scrutinio completato: controlla il verbale.');
    }

    public function osservazioni(Request $request, Elezione $elezione)
    {
        $this->consenti($elezione->conduce($request->user()) && $elezione->stato === 'scrutinata');
        $this->elezioni->osservazioni($elezione, $request->validate(['osservazioni' => 'nullable|string|max:5000'])['osservazioni'] ?? null);

        return $this->fatto('Osservazioni aggiunte al verbale.');
    }

    public function proclama(Request $request, Elezione $elezione)
    {
        set_time_limit(180); // con molte classi le nomine sono centinaia

        return $this->prova(fn () => $this->elezioni->proclama($elezione, $request->user()), 'Eletti proclamati: ognuno ha ricevuto la nomina.');
    }

    public function sostituisci(Request $request, Nomina $nomina)
    {
        $dati = $request->validate(['stato' => 'required|in:rinuncia,decaduta', 'motivo' => 'nullable|string|max:200']);
        try {
            $nuova = $this->elezioni->sostituisci($nomina, $dati['stato'], $dati['motivo'] ?? null, $request->user());
        } catch (LogicException $e) {
            return back()->withErrors($e->getMessage());
        }

        return $this->fatto($nuova ? "Subentra {$nuova->nome}: la nomina è stata inviata." : 'Registrato. Non ci sono altri candidati che possano subentrare: servono elezioni suppletive.');
    }

    public function eliminaSchede(Elezione $elezione)
    {
        return $this->prova(fn () => $this->elezioni->eliminaSchede($elezione), 'Schede eliminate.');
    }

    // --- Documenti

    public function documento(Request $request, Elezione $elezione, string $documento)
    {
        $u = $request->user();
        $this->consenti($elezione->vede($u) && match ($documento) {
            'manifesto' => $elezione->conduce($u) || $elezione->manifesto_il !== null,
            'verbale' => $elezione->verbale && $elezione->conduce($u),
            'eletti' => $elezione->stato === 'proclamata',
        });

        return $this->scarica($documento, $elezione, $documento.'-'.$elezione->titolo, $request->query('formato') === 'a4' ? 'a4' : 'a3');
    }

    public function decreto(Request $request, Nomina $nomina)
    {
        $this->consenti($request->user()->dirigenza() || $nomina->user_id === $request->user()->id);

        return $this->scarica('decreto', $nomina, 'nomina-'.$nomina->nome);
    }

    /** Unico punto da cui escono i PDF delle elezioni. */
    private function scarica(string $quale, Elezione|Nomina $di, string $nome, string $formato = 'a3')
    {
        $tipo = ['manifesto' => 'manifesto_elezione', 'verbale' => 'verbale_elezione', 'eletti' => 'eletti_elezione', 'decreto' => 'nomina_elezione'][$quale];
        $bozza = fn () => app(StampeElezioni::class)->pdf($quale, $di, $formato)->download(Str::slug($nome).'.pdf');
        $elezione = $di instanceof Nomina ? $di->collegio->elezione : $di;
        $definitivo = $elezione->stato !== 'annullata' && ($quale === 'manifesto' ? $elezione->manifesto_il !== null : $elezione->stato === 'proclamata');

        // Un atto già emesso esce sempre dal protocollo, con il timbro.
        return $definitivo ? app(CopieProtocollate::class)->scarica($tipo, $di, Str::slug($nome).'.pdf', $bozza) : $bozza();
    }
}
