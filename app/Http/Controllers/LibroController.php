<?php

namespace App\Http\Controllers;

use App\Models\Adozione;
use App\Models\Classe;
use App\Models\ElencoLibri;
use App\Models\Impostazione;
use App\Models\Libro;
use App\Models\Materia;
use App\Services\Copertine;
use App\Services\EsportaTabella;
use App\Services\LibriDiTesto;
use App\Services\Sito;
use App\Support\Valutazione;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Libri di testo: proposte dei docenti, spesa delle classi, delibere. */
class LibroController extends Controller
{
    public function __construct(private LibriDiTesto $libri) {}

    private function anno(Request $request): int
    {
        $a = (int) $request->input('anno');

        return isset($this->libri->anni()[$a]) ? $a : $this->libri->annoProposto();
    }

    public function index(Request $request)
    {
        $u = $request->user();
        $anno = $this->anno($request);
        $elenchi = ElencoLibri::where('anno_inizio', $anno)->with(['adozioni.libro', 'consiglio'])->ordinati()->get();
        $mie = $u->gestione() ? collect() : $u->cattedreAttive()->pluck('classe_id')->merge($u->classiCoordinate()->pluck('id'))->unique();
        if ($mie->isNotEmpty() && ! $request->boolean('tutte')) {
            $elenchi = $elenchi->whereIn('consiglio_id', $mie)->values();
        }
        $conti = $elenchi->mapWithKeys(fn ($e) => [$e->id => $e->conti()]);

        return view('libri.index', ['anno' => $anno, 'anni' => $this->libri->anni(), 'elenchi' => $elenchi, 'conti' => $conti, 'mie' => $mie->isNotEmpty(), 'incremento' => $this->libri->incremento(),
            'daDeliberare' => $elenchi->filter(fn ($e) => $e->stato !== 'deliberata' && $e->adozioni->isNotEmpty() && ! $conti[$e->id]->contains('esito', 'oltre')),
            'daApprovare' => $elenchi->filter(fn ($e) => $e->stato === 'deliberata' && ! $e->pubblico())]);
    }

    public function prepara(Request $request)
    {
        $anno = $this->anno($request);
        $n = $this->libri->prepara($anno);

        return $this->fatto($n ? "Elenchi creati: $n. I libri dell'anno prima sono riportati come conferme." : 'Ogni classe ha già il suo elenco.', 'libri.index', ['anno' => $anno]);
    }

    public function show(Request $request, ElencoLibri $elenco)
    {
        $u = $request->user();
        $elenco->load(['adozioni.libro', 'adozioni.materia', 'adozioni.proponente', 'consiglio', 'riunione']);

        return view('libri.show', ['e' => $elenco, 'conti' => $elenco->conti(), 'cura' => $elenco->curatoDa($u), 'esterni' => $this->libri->serviziEsterni(), 'materie' => $elenco->materiePer($u), 'incremento' => $this->libri->incremento(),
            'consigli' => $u->gestione() ? Classe::correnti()->get()->pluck('nome_completo', 'id') : collect()]);
    }

    public function cerca(Request $request)
    {
        $q = trim((string) $request->query('q'));

        return response()->json(mb_strlen($q) < 3 ? [] : $this->libri->cerca(mb_substr($q, 0, 100), $request->boolean('ovunque')));
    }

    private function regoleLibro(): array
    {
        return ['isbn' => ['nullable', 'string', 'max:20', fn ($a, $v, $errore) => Libro::isbn($v) || Libro::where('isbn', $v)->exists() || DB::table('libri_repertorio')->where('isbn', $v)->exists() ? null : $errore('Il codice ISBN non è valido: controlla le cifre.')],
            'titolo' => 'required|string|max:300', 'sottotitolo' => 'nullable|string|max:300', 'autori' => 'nullable|string|max:300', 'volume' => 'nullable|string|max:20', 'editore' => 'nullable|string|max:150',
            'prezzo' => 'nullable|numeric|between:0,9999', 'versione' => ['nullable', Rule::in(array_keys(Libro::VERSIONI))]];
    }

    private function regoleAdozione(ElencoLibri $e): array
    {
        return ['materia_id' => ['required', Rule::exists('materie', 'id')], 'gruppo' => ['nullable', Rule::in(array_column($e->gruppi ?? [], 'nome'))], 'nuova' => 'boolean', 'da_acquistare' => 'boolean', 'consigliato' => 'boolean', 'relazione' => 'nullable|string|max:5000|required_if_accepted:nuova'];
    }

    private const MESSAGGI = ['relazione.required_if_accepted' => 'Per una nuova adozione scrivi la motivazione: va riportata nel verbale.'];

    public function aggiungi(Request $request, ElencoLibri $elenco, Copertine $copertine)
    {
        $d = $request->validate($this->regoleAdozione($elenco) + $this->regoleLibro(), self::MESSAGGI);
        $this->consenti($elenco->modificabileDa($request->user(), (int) $d['materia_id']));
        $dati = array_intersect_key($d, $this->regoleLibro());
        $dati['isbn'] = isset($d['isbn']) ? (Libro::isbn($d['isbn']) ?? $d['isbn']) : null;
        $libro = $dati['isbn'] ? Libro::firstWhere('isbn', $dati['isbn']) : null;
        if ($libro) {
            // Il libro è già in catalogo: si completano solo i dati che mancano.
            $libro->update(array_filter(array_diff_key($dati, ['isbn' => 1]), fn ($v, $k) => $v !== null && $libro->$k === null, ARRAY_FILTER_USE_BOTH));
        } else {
            $libro = Libro::create($dati + ['creato_da' => $request->user()->id]);
        }
        $gruppo = $d['gruppo'] ?? null;
        if ($elenco->adozioni()->where(['libro_id' => $libro->id, 'materia_id' => $d['materia_id'], 'gruppo' => $gruppo])->exists()) {
            throw ValidationException::withMessages(['isbn' => 'Questo libro è già nell\'elenco per la stessa materia.']);
        }
        $elenco->adozioni()->create($this->adozione($request, $d) + ['libro_id' => $libro->id, 'prezzo' => $libro->prezzo, 'proposto_da' => $request->user()->id]);
        if (! $libro->copertina && ! $libro->copertina_cercata_il && $this->libri->serviziEsterni()) {
            dispatch(fn () => $copertine->cerca($libro))->afterResponse();
        }

        return $this->fatto('Libro aggiunto.');
    }

    private function adozione(Request $request, array $d): array
    {
        return ['materia_id' => $d['materia_id'], 'disciplina' => Materia::find($d['materia_id'])->nome, 'gruppo' => $d['gruppo'] ?? null, 'nuova' => $request->boolean('nuova'), 'da_acquistare' => $request->boolean('da_acquistare'),
            'consigliato' => $request->boolean('consigliato'), 'relazione' => $request->boolean('nuova') ? $d['relazione'] : null];
    }

    public function aggiorna(Request $request, Adozione $adozione)
    {
        $e = $adozione->elenco;
        $d = $request->validate($this->regoleAdozione($e), self::MESSAGGI);
        $this->consenti($e->modificabileDa($request->user(), $adozione->materia_id) && $e->modificabileDa($request->user(), (int) $d['materia_id']));
        $adozione->update($this->adozione($request, $d));

        return $this->fatto('Adozione aggiornata.');
    }

    public function elimina(Request $request, Adozione $adozione)
    {
        $this->consenti($adozione->elenco->modificabileDa($request->user(), $adozione->materia_id));
        $adozione->delete();

        return $this->fatto('Libro tolto dall\'elenco. Resta nel catalogo.');
    }

    /** Motivazione dello sforamento, consiglio che propone, tetto diverso, versione comune a tutti i libri. */
    public function dati(Request $request, ElencoLibri $elenco)
    {
        $u = $request->user();
        $this->consenti($elenco->curatoDa($u) && $elenco->stato !== 'deliberata');
        if ($request->input('azione') === 'miste') {
            $ids = $elenco->adozioni()->pluck('libro_id');
            Libro::whereIn('id', $ids)->whereNull('versione')->get()->each->update(['versione' => 'mista']);

            return $this->fatto('Libri segnati come misti, carta e digitale. Puoi correggere i singoli dal catalogo.');
        }
        if ($request->input('azione') === 'conferma') {
            $this->consenti($elenco->stato === 'proposta');
            $n = $this->libri->conferma($elenco);

            return $this->fatto($n ? "Libri riportati dall'anno prima: $n." : 'Non ci sono altri libri da riportare dall\'anno prima.');
        }
        $d = $request->validate(['motivazione' => 'nullable|string|max:5000', 'tetto' => 'nullable|numeric|between:0,9999', 'consiglio_id' => ['nullable', Rule::exists('classi', 'id')->where('anno_scolastico_id', anno_corrente()?->id)]]);
        $elenco->update(['motivazione' => $d['motivazione'] ?? null] + ($u->gestione() ? ['tetto' => $d['tetto'] ?? null, 'consiglio_id' => $d['consiglio_id'] ?? $elenco->consiglio_id] : []));

        return $this->fatto('Elenco aggiornato.');
    }

    // --- Delibere

    public function delibera(Request $request)
    {
        $d = $request->validate(['elenchi' => 'required|array', 'elenchi.*' => 'integer', 'deliberato_il' => 'required|date', 'delibera' => 'nullable|string|max:40'], ['elenchi.required' => 'Scegli almeno una classe.']);
        $elenchi = ElencoLibri::with('adozioni.libro')->whereIn('id', $d['elenchi'])->where('stato', '!=', 'deliberata')->ordinati()->get();
        $errori = [];
        foreach ($elenchi as $e) {
            $conti = $e->conti();
            $errori[] = match (true) {
                $e->adozioni->isEmpty() => "{$e->nome}: l'elenco è vuoto.",
                $conti->contains('esito', 'oltre') => "{$e->nome}: la spesa supera il massimo consentito anche con l'incremento del ".Valutazione::numero($this->libri->incremento(), 0).'%.',
                $e->sfora() && ! filled($e->motivazione) => "{$e->nome}: la spesa supera il tetto, serve la motivazione.",
                $conti->sum('senzaPrezzo') > 0 => "{$e->nome}: manca il prezzo di qualche libro.", default => null
            };
        }
        if ($errori = array_filter($errori)) {
            throw ValidationException::withMessages(['elenchi' => array_values($errori)]);
        }
        $elenchi->each->update(['stato' => 'deliberata', 'deliberato_il' => $d['deliberato_il'], 'delibera' => $d['delibera'] ?? null, 'approvato_il' => null, 'approvazione' => null]);
        $attesa = $elenchi->filter->sfora()->count();

        return $this->fatto("Delibera registrata per {$elenchi->count()} classi.".($attesa ? " $attesa superano il tetto: saranno visibili dopo l'approvazione del consiglio di istituto." : ' Gli elenchi sono visibili a famiglie e sito.'));
    }

    public function approva(Request $request)
    {
        $d = $request->validate(['elenchi' => 'required|array', 'elenchi.*' => 'integer', 'approvato_il' => 'required|date', 'approvazione' => 'nullable|string|max:40'], ['elenchi.required' => 'Scegli almeno una classe.']);
        $elenchi = ElencoLibri::whereIn('id', $d['elenchi'])->where('stato', 'deliberata')->get();
        $elenchi->each->update(['approvato_il' => $d['approvato_il'], 'approvazione' => $d['approvazione'] ?? null]);

        return $this->fatto("Approvazione registrata per {$elenchi->count()} classi: gli elenchi sono visibili a famiglie e sito.");
    }

    public function riapri(ElencoLibri $elenco)
    {
        $elenco->update(['stato' => 'proposta', 'deliberato_il' => null, 'delibera' => null, 'approvato_il' => null, 'approvazione' => null, 'riunione_id' => null, 'origine' => null]);

        return $this->fatto('Elenco riportato a proposta: famiglie e sito non lo vedono più.');
    }

    // --- Catalogo

    public function catalogo(Request $request, Copertine $copertine)
    {
        $libri = Libro::cerca($request->query('q'))->withCount('adozioni')->when($request->boolean('incompleti'), fn ($q) => $q->where(fn ($w) => $w->whereNull('prezzo')->orWhereNull('versione')))->orderBy('titolo')->orderBy('volume')->paginate(24)->withQueryString();

        return view('libri.catalogo', ['libri' => $libri, 'mancanti' => $request->user()->gestione() && $this->libri->serviziEsterni() ? $copertine->mancanti()->count() : 0]);
    }

    public function aggiornaLibro(Request $request, Libro $libro, Copertine $copertine)
    {
        $this->consenti($libro->modificabileDa($request->user()));
        $d = $request->validate($this->regoleLibro() + ['immagine' => 'nullable|file|max:10240', 'togli' => 'boolean']);
        $isbn = isset($d['isbn']) ? (Libro::isbn($d['isbn']) ?? $d['isbn']) : null;
        if ($isbn && Libro::where('isbn', $isbn)->whereKeyNot($libro->id)->exists()) {
            throw ValidationException::withMessages(['isbn' => 'Un altro libro del catalogo ha già questo codice.']);
        }
        try {
            if ($file = $request->file('immagine')) {
                $copertine->salva($libro, $file->get(), 'scuola');
            } elseif ($request->boolean('togli')) {
                $copertine->togli($libro);
            }
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['immagine' => $e->getMessage()]);
        }
        $libro->update(['isbn' => $isbn] + array_replace(array_fill_keys(['sottotitolo', 'autori', 'volume', 'editore', 'prezzo', 'versione'], null), array_diff_key($d, ['isbn' => 1, 'immagine' => 1, 'togli' => 1])));

        return $this->fatto('Libro aggiornato.');
    }

    public function eliminaLibro(Libro $libro)
    {
        if ($libro->adozioni()->exists()) {
            return back()->withErrors('Il libro è in qualche elenco: prima toglilo da lì.');
        }
        $libro->delete();

        return $this->fatto('Libro eliminato dal catalogo.');
    }

    public function copertina(Request $request, Libro $libro, Sito $sito)
    {
        $visibile = $request->user() || ($sito->attivo() && $sito->mostra('libri') && $sito->elenchiLibri()->contains(fn ($e) => $e->adozioni->contains('libro_id', $libro->id)));
        abort_unless($visibile && $libro->copertina && Storage::exists($libro->copertina), 404);

        return Storage::response($libro->copertina, null, ['Cache-Control' => 'private, max-age=86400', 'Content-Security-Policy' => "default-src 'none'", 'X-Content-Type-Options' => 'nosniff']);
    }

    public function cercaCopertine(Copertine $copertine)
    {
        abort_unless($this->libri->serviziEsterni(), 404);
        set_time_limit(300);
        $e = $copertine->cercaMancanti();

        return $this->fatto("Copertine cercate: {$e['cercate']}, trovate: {$e['trovate']}. Quelle che mancano si caricano a mano dal libro.");
    }

    // --- Tetti

    public function tetti(Request $request)
    {
        $anno = $this->anno($request);

        return view('libri.tetti', ['anno' => $anno, 'anni' => $this->libri->anni(), 'tetti' => $this->libri->tetti($anno), 'incremento' => $this->libri->incremento(), 'servizi' => $this->libri->serviziEsterni()]);
    }

    public function salvaTetti(Request $request)
    {
        $this->consenti($request->user()->dirigenza());
        $d = $request->validate(['anno' => ['required', 'integer', Rule::in(array_keys($this->libri->anni()))], 'incremento' => 'required|numeric|between:0,100', 'importi' => 'required|array', 'importi.*' => 'array', 'importi.*.*' => 'nullable|numeric|between:0,9999']);
        $this->libri->salvaTetti((int) $d['anno'], $d['importi']);
        Impostazione::scrivi('libri_incremento', (string) (float) $d['incremento']);
        Impostazione::scrivi('libri_copertine', $request->boolean('copertine') ? '1' : '0');

        return $this->fatto('Tetti di spesa salvati.', 'libri.tetti', ['anno' => $d['anno']]);
    }

    // --- Dati del Ministero

    public function importa()
    {
        return view('libri.importa', ['anni' => $this->libri->anni(), 'anno' => $this->libri->annoCorrente(), 'codici' => impostazione('libri_codici') ?: impostazione('istituto_codice'), 'regione' => impostazione('libri_regione'), 'repertorio' => DB::table('libri_repertorio')->count()]);
    }

    public function eseguiImporta(Request $request)
    {
        $d = $request->validate(['regione' => ['required_without:file', 'nullable', Rule::in(array_keys(config('libri.regioni')))], 'file' => 'nullable|file|extensions:csv|max:307200', 'codici' => ['nullable', 'string', 'max:500', 'regex:/^[A-Za-z0-9,;\s]*$/'], 'anno' => ['required', 'integer', Rule::in(array_keys($this->libri->anni()))]],
            ['regione.required_without' => 'Scegli la regione o carica il file.', 'codici.regex' => 'Scrivi i codici meccanografici separati da virgola.']);
        set_time_limit(600);
        $codici = array_values(array_unique(preg_split('/[,;\s]+/', strtoupper($d['codici'] ?? ''), -1, PREG_SPLIT_NO_EMPTY)));
        $file = $request->file('file');
        try {
            $percorso = $file ? $file->getRealPath() : $this->libri->scarica($d['regione']);
            $e = $this->libri->importa($percorso, $codici, (int) $d['anno']);
        } catch (RuntimeException $x) {
            throw ValidationException::withMessages(['regione' => $x->getMessage()]);
        } finally {
            if (! $file && isset($percorso)) {
                @unlink($percorso);
            }
        }
        Impostazione::scrivi('libri_codici', implode(', ', $codici));
        if (isset($d['regione'])) {
            Impostazione::scrivi('libri_regione', $d['regione']);
        }
        $testo = "Libri disponibili per la ricerca: {$e['repertorio']}. Classi compilate: {$e['elenchi']}, con {$e['libri']} libri."
            .($e['piene'] ? " Classi lasciate com'erano perché avevano già dei libri: {$e['piene']}." : '').($e['mancanti'] ? ' Nel file ma non nel registro: '.implode(', ', array_unique($e['mancanti'])).'.' : '')
            .($codici && ! $e['elenchi'] && ! $e['piene'] && ! $e['mancanti'] ? ' Nessuna classe trovata con i codici indicati: controlla che siano quelli dei plessi.' : '');

        return $this->fatto($testo, 'libri.index', ['anno' => $d['anno']]);
    }

    // --- Stampe

    private function righe(int $anno)
    {
        return ElencoLibri::where('anno_inizio', $anno)->with('adozioni.libro')->ordinati()->get();
    }

    public function esporta(Request $request, string $formato, EsportaTabella $esporta)
    {
        $anno = $this->anno($request);
        $si = fn ($v) => $v ? 'Sì' : 'No';
        $colonne = $formato === 'pdf' ? ['Classe', 'Materia', 'ISBN', 'Titolo', 'Volume', 'Editore', 'Prezzo', 'Nuova adozione', 'Da acquistare', 'Consigliato']
            : ['Classe', 'Indirizzo', 'Gruppo', 'Materia', 'ISBN', 'Autori', 'Titolo', 'Sottotitolo', 'Volume', 'Editore', 'Prezzo', 'Nuova adozione', 'Da acquistare', 'Consigliato', 'Stato'];

        return $esporta->risposta($formato, 'Libri di testo '.$anno.'-'.($anno + 1), $colonne, $this->righe($anno)->flatMap(fn ($e) => $e->adozioni->map(function ($a) use ($e, $si, $colonne) {
            $l = $a->libro;
            $r = ['Classe' => $e->nome, 'Indirizzo' => $e->indirizzo, 'Gruppo' => $a->gruppo, 'Materia' => $a->disciplina, 'ISBN' => $l->isbn, 'Autori' => $l->autori, 'Titolo' => $l->titolo, 'Sottotitolo' => $l->sottotitolo, 'Volume' => $l->volume, 'Editore' => $l->editore,
                'Prezzo' => $a->prezzo === null ? '' : number_format($a->prezzo, 2, ',', ''), 'Nuova adozione' => $si($a->nuova), 'Da acquistare' => $si($a->da_acquistare), 'Consigliato' => $si($a->consigliato), 'Stato' => ElencoLibri::STATI[$e->stato]];

            return array_map(fn ($c) => $r[$c], $colonne);
        })));
    }

    public function riepilogo(Request $request, string $formato, EsportaTabella $esporta)
    {
        $anno = $this->anno($request);
        $euro = fn ($v) => $v === null ? '' : number_format($v, 2, ',', '');

        return $esporta->risposta($formato, 'Spesa per i libri di testo '.$anno.'-'.($anno + 1), ['Classe', 'Indirizzo', 'Spesa', 'Tetto', 'Riduzione', 'Tetto applicato', 'Differenza', 'Massimo con incremento', 'Stato'],
            $this->righe($anno)->flatMap(fn ($e) => $e->conti()->map(fn ($c) => [trim("{$e->nome} {$c->gruppo}"), $e->indirizzo, $euro($c->spesa), $euro($c->base), $c->riduzione ? "{$c->riduzione}%" : '', $euro($c->tetto), $c->tetto === null ? '' : $euro($c->spesa - $c->tetto), $euro($c->massimo), ElencoLibri::STATI[$e->stato]])));
    }

    public function pdf(Request $request, ElencoLibri $elenco)
    {
        $u = $request->user();
        $this->consenti($u->personale() || $elenco->pubblico());

        return self::documento($elenco);
    }

    public static function documento(ElencoLibri $e)
    {
        $e->load('adozioni.libro');

        return Pdf::loadView('pdf.libri', ['e' => $e, 'conti' => $e->conti()])->setPaper('a4')->download(Str::slug("libri di testo {$e->nome} {$e->anno_scolastico}").'.pdf');
    }

    // --- Famiglie

    public function famiglia(Request $request)
    {
        $u = $request->user();
        $this->consenti($u->famiglia());
        $anno = $this->libri->annoCorrente();
        $figli = $u->alunniSeguiti()->map(function ($a) use ($anno) {
            $c = $a->classe;
            if (! $c) {
                return null;
            }
            $gruppo = $c->gruppoDi($a)?->nome;
            $prossimo = ElencoLibri::with('adozioni.libro')->where(['anno_inizio' => $anno + 1, 'ordine' => $c->ordine, 'anno' => $c->anno + 1, 'sezione' => $c->sezione])->first();

            return ['alunno' => $a, 'gruppo' => $gruppo, 'elenchi' => collect([ElencoLibri::with('adozioni.libro')->di($c, $anno)->first(), $prossimo])->filter(fn ($e) => $e?->pubblico())->sortByDesc('anno_inizio')->values()];
        })->filter()->values();

        return view('libri.famiglia', ['figli' => $figli, 'corrente' => $anno]);
    }
}
