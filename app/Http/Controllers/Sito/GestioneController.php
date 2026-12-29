<?php

namespace App\Http\Controllers\Sito;

use App\Http\Controllers\Controller;
use App\Models\Impostazione;
use App\Models\Incarico;
use App\Models\Protocollo\Pubblicazione;
use App\Models\Sito\Area;
use App\Models\Sito\Argomento;
use App\Models\Sito\AvvisoSito;
use App\Models\Sito\Contenuto;
use App\Models\Sito\Elemento;
use App\Models\Sito\File;
use App\Models\Sito\Voce;
use App\Models\User;
use App\Services\AccessibilitaSito;
use App\Services\ArchivioSito;
use App\Services\Sito;
use App\Support\TestoFormattato;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Home, menu, file, avvisi, dati e permessi del sito. */
class GestioneController extends Controller
{
    private const URL = ['nullable', 'string', 'max:500', 'regex:#^(https?://|mailto:|/)[^\s]+$#i'];

    private const URL_ERRATO = ['url.regex' => 'L\'indirizzo deve iniziare con https://, oppure con / se è una pagina di questo sito.'];

    public function __construct(private Sito $sito, private ArchivioSito $archivio) {}

    public function index()
    {
        $this->sito->prepara();

        return view('sito.gestione.index', [
            'attivo' => $this->sito->attivo(), 'daCompletare' => $this->sito->daCompletare(),
            'daApprovare' => Contenuto::with('autore')->where('stato', 'da_approvare')->latest('updated_at')->limit(10)->get(),
            'recenti' => Contenuto::with('autore')->latest('updated_at')->limit(8)->get(), 'viste' => Contenuto::where('visite', '>', 0)->orderByDesc('visite')->limit(5)->get(),
        ]);
    }

    public function attiva(Request $request)
    {
        $si = $request->boolean('attivo');
        $this->sito->attiva($si);

        return $this->fatto($si ? 'Il sito è in linea: chi apre questo indirizzo senza accesso ora lo vede.' : 'Il sito è spento: chi apre questo indirizzo trova la pagina di accesso.');
    }

    public function accessibilita(AccessibilitaSito $controllo)
    {
        return view('sito.gestione.accessibilita', ['trovati' => $controllo->controlla(), 'quanti' => Contenuto::query()->inLinea()->count()]);
    }

    // --- Home e pagine a riquadri

    public function aree(?Contenuto $pagina = null)
    {
        $this->sito->prepara();
        abort_if($pagina?->exists && $pagina->tipo !== 'pagina', 404);

        return view('sito.gestione.aree', [
            'pagina' => $pagina?->exists ? $pagina : null, 'aree' => Area::where('contenuto_id', $pagina?->id)->with(['elementi.contenuto', 'elementi.file'])->orderBy('ordine')->orderBy('id')->get(),
            'contenuti' => $this->contenuti(), 'argomenti' => Argomento::orderBy('nome')->pluck('nome', 'id'),
        ]);
    }

    private function contenuti()
    {
        return Contenuto::where('stato', 'pubblicato')->orderBy('tipo')->orderBy('titolo')->get(['id', 'tipo', 'titolo'])->mapWithKeys(fn ($c) => [$c->id => $c->tipo('nome').': '.Str::limit($c->titolo, 80)]);
    }

    public function creaArea(Request $request)
    {
        $d = $request->validate(['tipo' => ['required', Rule::in(array_keys(config('sito.aree')))], 'pagina' => ['nullable', Rule::exists('sito_contenuti', 'id')->where('tipo', 'pagina')]]);
        $pagina = $d['pagina'] ?? null;
        // Nasce nascosta: si prepara con calma e poi si mostra.
        Area::create(['tipo' => $d['tipo'], 'titolo' => config('sito.aree')[$d['tipo']][0], 'contenuto_id' => $pagina, 'visibile' => false, 'ordine' => 1 + (int) Area::where('contenuto_id', $pagina)->max('ordine')]);

        return $this->fatto('Riquadro aggiunto in fondo, ancora nascosto: preparalo e poi mostralo.');
    }

    public function aggiornaArea(Request $request, Area $area)
    {
        if ($request->has('visibile_solo')) {
            $area->update(['visibile' => ! $area->visibile]);

            return $this->fatto($area->visibile ? 'Il riquadro ora si vede.' : 'Il riquadro è nascosto.');
        }
        $d = $request->validate([
            'titolo' => 'nullable|string|max:120', 'testo' => 'nullable|string|max:50000', 'colonne' => 'nullable|integer|between:1,4', 'quanti' => 'nullable|integer|between:1,24', 'argomento' => 'nullable|exists:sito_argomenti,id',
            'mostra' => 'nullable|in:tutto,notizie,circolari', 'sottotitolo' => 'nullable|string|max:300', 'immagine' => ['nullable', File::esiste()],
        ]);
        $opzioni = array_filter(array_diff_key($d, ['titolo' => 1]), fn ($v) => $v !== null && $v !== '');
        if (isset($opzioni['testo'])) {
            $opzioni['testo'] = TestoFormattato::pulisci($opzioni['testo'], true);
        }
        $area->update(['titolo' => $d['titolo'] ?? null, 'opzioni' => $opzioni + ['senza_immagini' => $request->boolean('senza_immagini')]]);

        return $this->fatto('Riquadro aggiornato.');
    }

    public function eliminaArea(Area $area)
    {
        $area->delete();

        return $this->fatto('Riquadro eliminato. I contenuti che mostrava restano sul sito.');
    }

    private function validaElemento(Request $request, Area $area): array
    {
        $d = $request->validate([
            'titolo' => 'nullable|string|max:200', 'testo' => 'nullable|string|max:20000', 'url' => self::URL, 'contenuto_id' => 'nullable|exists:sito_contenuti,id', 'file_id' => ['nullable', File::esiste()],
            'file' => ['nullable', ...ArchivioSito::REGOLE_IMMAGINE], 'file_testo' => 'nullable|required_with:file|string|max:250',
        ], self::URL_ERRATO + ['file_testo.required_with' => 'Descrivi l\'immagine: serve a chi non può vederla.']);
        if ($f = $request->file('file')) {
            $d['file_id'] = $this->archivio->salva($f, ['cartella' => $area->nome(), 'descrizione' => $d['file_testo']])->id;
        }
        $errore = match ($area->tipo) {
            'evidenza' => empty($d['contenuto_id']) ? 'Scegli un contenuto.' : null,
            'carosello', 'galleria' => empty($d['file_id']) ? 'Scegli o carica un\'immagine.' : null,
            'domande' => empty($d['titolo']) || empty($d['testo']) ? 'Scrivi la domanda e la risposta.' : null,
            default => empty($d['contenuto_id']) && (empty($d['titolo']) || empty($d['url'])) ? 'Scegli un contenuto, oppure scrivi titolo e indirizzo.' : null,
        };
        if ($errore) {
            throw ValidationException::withMessages(['titolo' => $errore]);
        }

        return array_diff_key($d, ['file' => 1, 'file_testo' => 1]);
    }

    public function creaElemento(Request $request, Area $area)
    {
        abort_unless($area->conElementi(), 422);
        $area->elementi()->create($this->validaElemento($request, $area) + ['ordine' => 1 + (int) $area->elementi()->max('ordine')]);

        return $this->fatto('Aggiunto.');
    }

    public function aggiornaElemento(Request $request, Elemento $elemento)
    {
        $elemento->update($this->validaElemento($request, $elemento->area));

        return $this->fatto('Aggiornato.');
    }

    public function eliminaElemento(Elemento $elemento)
    {
        $elemento->delete();

        return $this->fatto('Tolto dal riquadro.');
    }

    /** Nuovo ordine dopo un trascinamento o dopo i pulsanti Su e Giù. */
    public function ordina(Request $request, string $cosa)
    {
        $ids = $request->validate(['ids' => 'required|array|max:300', 'ids.*' => 'integer'])['ids'];
        $tabella = ['aree' => 'sito_aree', 'elementi' => 'sito_elementi', 'menu' => 'sito_menu'][$cosa];
        $padre = ['aree' => 'contenuto_id', 'elementi' => 'area_id', 'menu' => 'genitore_id'][$cosa];
        $righe = DB::table($tabella)->whereIn('id', $ids)->pluck($padre, 'id');
        abort_unless($righe->count() === count(array_unique($ids)) && $righe->unique()->count() === 1, 422);
        DB::transaction(function () use ($ids, $tabella) {
            foreach (array_values($ids) as $n => $id) {
                DB::table($tabella)->where('id', $id)->update(['ordine' => $n + 1]);
            }
        });

        return $request->expectsJson() ? response()->noContent() : $this->fatto('Ordine aggiornato.');
    }

    // --- Menu

    public function menu()
    {
        $this->sito->prepara();

        return view('sito.gestione.menu', ['voci' => Voce::whereNull('genitore_id')->with(['voci.contenuto', 'contenuto'])->orderBy('ordine')->get(), 'contenuti' => $this->contenuti()]);
    }

    private function validaVoce(Request $request): array
    {
        $d = $request->validate(['nome' => 'required|string|max:60', 'url' => self::URL, 'contenuto_id' => 'nullable|exists:sito_contenuti,id'], self::URL_ERRATO);
        if (! empty($d['contenuto_id'])) {
            $d['url'] = null;
        }

        return $d + ['url' => null, 'contenuto_id' => null];
    }

    public function creaVoce(Request $request)
    {
        $padre = $request->validate(['genitore_id' => ['nullable', Rule::exists('sito_menu', 'id')->whereNull('genitore_id')]])['genitore_id'] ?? null;
        $d = $this->validaVoce($request);
        if (! $padre && Voce::whereNull('genitore_id')->whereNull('chiave')->count() >= 3) {
            throw ValidationException::withMessages(['nome' => 'Il modello ministeriale ammette al massimo tre voci principali oltre a Scuola, Servizi, Novità e Didattica.']);
        }
        if ($padre && ! $d['url'] && ! $d['contenuto_id']) {
            throw ValidationException::withMessages(['url' => 'Scegli un contenuto o scrivi un indirizzo.']);
        }
        Voce::create($d + ['genitore_id' => $padre, 'ordine' => 1 + (int) Voce::where('genitore_id', $padre)->max('ordine')]);

        return $this->fatto('Voce aggiunta al menu.');
    }

    public function aggiornaVoce(Request $request, Voce $voce)
    {
        if ($request->has('visibile_solo')) {
            abort_if($voce->chiave && ! $voce->genitore_id, 422, 'Le quattro voci principali sono obbligatorie.');
            $voce->update(['visibile' => ! $voce->visibile]);

            return $this->fatto($voce->visibile ? 'La voce ora si vede nel menu.' : 'La voce è nascosta.');
        }
        // I nomi delle voci previste dal modello non cambiano: li controllano gli strumenti ufficiali.
        abort_if($voce->chiave && ! $voce->contenuto_id, 422, 'Questa voce è fissa: puoi solo nasconderla.');
        $d = $this->validaVoce($request);
        $voce->update($voce->chiave ? ['contenuto_id' => $d['contenuto_id'] ?? $voce->contenuto_id] : $d);

        return $this->fatto('Voce aggiornata.');
    }

    public function eliminaVoce(Voce $voce)
    {
        abort_if($voce->chiave, 422, 'Le voci previste dal modello ministeriale si possono solo nascondere.');
        $voce->delete();

        return $this->fatto('Voce eliminata dal menu. La pagina collegata resta sul sito.');
    }

    // --- Archivio dei file

    public function file(Request $request)
    {
        $cestino = $request->boolean('cestino');
        $cartella = $request->query('cartella');
        $q = trim((string) $request->query('q'));
        $archivio = fn () => File::archivio()->senzaImmagini();

        return view('sito.gestione.file', [
            'cestino' => $cestino, 'cartella' => $cartella, 'q' => $q, 'cartelle' => $archivio()->whereNotNull('cartella')->distinct()->orderBy('cartella')->pluck('cartella'),
            'file' => ($cestino ? $archivio()->onlyTrashed() : $archivio())->when($cartella, fn ($x) => $x->where('cartella', $cartella))->when($q !== '', fn ($x) => $x->cerca($q))->latest('id')->paginate(30)->withQueryString(),
            'spazio' => (int) File::withTrashed()->sum('dimensione'),
        ]);
    }

    public function caricaFile(Request $request)
    {
        $d = $request->validate(['file' => 'required|array|max:30', 'file.*' => ArchivioSito::REGOLE, 'cartella' => 'nullable|string|max:80', 'descrizione' => 'nullable|string|max:250'], [], ['file.*' => 'file']);
        foreach ($request->file('file') as $f) {
            $this->archivio->salva($f, ['cartella' => trim((string) ($d['cartella'] ?? '')) ?: null, 'descrizione' => count($d['file']) === 1 ? ($d['descrizione'] ?? null) : null]);
        }

        $immagini = collect($request->file('file'))->contains(fn ($f) => in_array($f->getMimeType(), File::IMMAGINI, true));

        return $this->fatto((count($d['file']) === 1 ? 'File caricato.' : count($d['file']).' file caricati.').($immagini ? ' Le immagini si trovano nella pagina Immagini.' : ''));
    }

    public function aggiornaFile(Request $request, File $file)
    {
        abort_if($file->contenuto_id || $file->minisito_id, 404);
        $file->update($request->validate(['descrizione' => 'nullable|string|max:250', 'cartella' => 'nullable|string|max:80']));

        return $this->fatto('File aggiornato: i collegamenti già inseriti continuano a funzionare.');
    }

    public function eliminaFile(File $file)
    {
        abort_if($file->contenuto_id || $file->minisito_id, 404);
        if ($file->trashed()) {
            $this->archivio->elimina($file);

            return $this->fatto('File eliminato definitivamente.');
        }
        $usi = $this->archivio->usi($file);
        if ($usi->isNotEmpty()) {
            return back()->withErrors('Il file è ancora usato in: '.$usi->take(5)->join(', ').'. Toglilo prima da lì.');
        }
        $file->delete();

        return $this->fatto('File spostato nel cestino.');
    }

    public function ripristinaFile(File $file)
    {
        abort_if($file->contenuto_id || $file->minisito_id, 404);
        $file->restore();

        return $this->fatto('File ripristinato.');
    }

    // --- Avvisi e argomenti

    public function avvisi()
    {
        return view('sito.gestione.avvisi', ['avvisi' => AvvisoSito::latest('id')->limit(50)->get()]);
    }

    private function validaAvviso(Request $request): array
    {
        return $request->validate(['testo' => 'required|string|max:300', 'colore' => ['required', Rule::in(array_keys(config('sito.colori_avviso')))], 'url' => self::URL, 'dal' => 'nullable|date', 'al' => 'nullable|date|after_or_equal:dal'], self::URL_ERRATO);
    }

    public function creaAvviso(Request $request)
    {
        AvvisoSito::create($this->validaAvviso($request));

        return $this->fatto('Avviso pubblicato in cima alla home.');
    }

    public function aggiornaAvviso(Request $request, AvvisoSito $avviso)
    {
        $avviso->update($this->validaAvviso($request));

        return $this->fatto('Avviso aggiornato.');
    }

    public function eliminaAvviso(AvvisoSito $avviso)
    {
        $avviso->delete();

        return $this->fatto('Avviso eliminato.');
    }

    public function argomenti()
    {
        return view('sito.gestione.argomenti', ['argomenti' => Argomento::withCount('contenuti')->orderBy('nome')->get()]);
    }

    public function aggiornaArgomento(Request $request, Argomento $argomento)
    {
        $d = $request->validate(['nome' => 'required|string|max:60']);
        $menu = $request->boolean('nel_menu');
        if ($menu && ! $argomento->nel_menu && Argomento::where('nel_menu', true)->count() >= 3) {
            throw ValidationException::withMessages(['nome' => 'In alto a destra ci stanno al massimo tre argomenti: togline prima uno.']);
        }
        $argomento->update($d + ['nel_menu' => $menu]);

        return $this->fatto('Argomento aggiornato.');
    }

    public function eliminaArgomento(Argomento $argomento)
    {
        $argomento->delete();

        return $this->fatto('Argomento eliminato: i contenuti restano.');
    }

    // --- Dati dal registro

    public function registro()
    {
        return view('sito.gestione.registro', ['parti' => collect(Sito::DAL_REGISTRO)->map(fn ($p, $k) => [...$p, $this->sito->mostra($k)]), 'circolari' => $this->sito->circolari()->count(), 'attivita' => $this->sito->attivita()->count(),
            'indirizzi' => modulo('protocollo') ? [] : collect(Sito::ATTI)->map(fn ($n, $k) => [$n, impostazione("sito_esterno_$k"), Pubblicazione::inCorso()->where('dove', $k)->count()])->all()]);
    }

    public function salvaRegistro(Request $request)
    {
        if (! modulo('protocollo')) {
            $d = $request->validate(['esterni.*' => ['nullable', 'string', 'max:500', 'url:http,https']], ['esterni.*' => 'L\'indirizzo deve essere completo e iniziare con https://.']);
            foreach (Sito::ATTI as $k => $nome) {
                $url = $d['esterni'][$k] ?? null;
                if ($url && str_starts_with(preg_replace('#^https?://#i', '', $url).'/', preg_replace('#^https?://#i', '', route("sito.$k")).'/')) {
                    throw ValidationException::withMessages(["esterni.$k" => "Questo è l'indirizzo della pagina del registro: per \"$nome\" serve quello del nuovo servizio."]);
                }
                Impostazione::scrivi("sito_esterno_$k", $url);
            }
        }
        foreach (array_diff(array_keys(Sito::DAL_REGISTRO), array_filter(Sito::CON_MODULO, fn ($m) => ! modulo($m))) as $k) {
            $this->sito->imposta($k, $request->boolean("parti.$k"));
        }

        return $this->fatto('Impostazioni salvate.');
    }

    public function importa()
    {
        $n = DB::transaction(fn () => $this->sito->importa());

        return $this->fatto($n ? "$n schede aggiunte dal registro." : 'Il sito ha già tutte le schede che si possono prendere dal registro.');
    }

    // --- Permesso Web

    public function permessi(Request $request)
    {
        $web = Incarico::attivi()->with('user')->where('tipo', 'web')->get()->sortBy('user.nominativo');
        $q = trim((string) $request->query('q'));

        return view('sito.gestione.permessi', [
            'web' => $web, 'q' => $q, 'diritto' => User::where('attivo', true)->whereIn('ruolo', ['dirigente', 'vicedirigente'])->orderBy('ruolo')->orderBy('cognome')->get(),
            'persone' => User::where('attivo', true)->whereIn('ruolo', ['docente', 'dsga', 'segreteria'])->whereNotIn('id', $web->pluck('user_id'))
                ->when($q !== '', function ($x) use ($q) {
                    foreach (array_filter(explode(' ', $q)) as $p) {
                        $x->where(fn ($w) => $w->where('cognome', 'like', "%$p%")->orWhere('nome', 'like', "%$p%"));
                    }
                })->orderBy('cognome')->orderBy('nome')->get(),
            'pagine' => Contenuto::whereHas('curatori')->with('curatori')->orderBy('titolo')->get(),
        ]);
    }

    public function daiPermesso(Request $request)
    {
        abort_unless(anno_corrente(), 422, 'Definire prima l\'anno scolastico corrente.');
        $ids = $request->validate(['persone' => 'required|array|max:100', 'persone.*' => 'integer'], ['persone.required' => 'Scegli almeno una persona.'])['persone'];
        $gia = Incarico::attivi()->where('tipo', 'web')->pluck('user_id');
        $utenti = User::where('attivo', true)->whereIn('ruolo', ['docente', 'dsga', 'segreteria'])->whereIn('id', $ids)->whereNotIn('id', $gia)->get();
        foreach ($utenti as $x) {
            Incarico::create(['anno_scolastico_id' => anno_corrente()->id, 'tipo' => 'web', 'user_id' => $x->id, 'dal' => today(), 'autore_id' => $request->user()->id]);
        }

        return $this->fatto($utenti->count() === 1 ? $utenti[0]->nominativo.' ora cura il sito.' : $utenti->count().' persone ora curano il sito.');
    }

    public function togliPermesso(Incarico $incarico)
    {
        abort_unless($incarico->tipo === 'web', 404);
        // Resta traccia di chi ha avuto il permesso; se è di oggi si annulla del tutto.
        $incarico->dal >= today() ? $incarico->delete() : $incarico->update(['al' => today()->subDay()]);

        return $this->fatto('Permesso tolto.');
    }
}
