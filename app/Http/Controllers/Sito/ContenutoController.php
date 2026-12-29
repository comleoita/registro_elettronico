<?php

namespace App\Http\Controllers\Sito;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Sito\Concerns\ControllaImmagini;
use App\Models\Incarico;
use App\Models\Indirizzo;
use App\Models\Sito\Argomento;
use App\Models\Sito\Contenuto;
use App\Models\Sito\File;
use App\Models\User;
use App\Models\VersioneTesto;
use App\Services\ArchivioSito;
use App\Services\Notifiche;
use App\Services\Sito;
use App\Support\TestoFormattato;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Contenuti del sito. Chi ha il permesso Web fa tutto; chi cura una pagina modifica quella e propone le sottopagine. */
class ContenutoController extends Controller
{
    use ControllaImmagini;

    public function __construct(private Sito $sito, private ArchivioSito $archivio) {}

    private function entra(Request $request): void
    {
        $u = $request->user();
        $this->consenti($u->gestisceSito() || $u->pagineAssegnate()->isNotEmpty());
        $this->sito->prepara();
    }

    public function index(Request $request)
    {
        $this->entra($request);
        $u = $request->user();
        $tutto = $u->gestisceSito();
        $tipo = isset(config('sito.tipi')[$request->query('tipo')]) ? $request->query('tipo') : null;
        $stato = $request->query('stato');
        $q = trim((string) $request->query('q'));
        $sue = $u->pagineAssegnate();
        $elenco = Contenuto::query()->with(['autore', 'genitore'])->withCount('figli')
            ->when(! $tutto, fn ($x) => $x->where(fn ($w) => $w->whereIn('id', $sue)->orWhereIn('genitore_id', $sue)))
            ->when($tipo, fn ($x) => $x->where('tipo', $tipo))->when($q !== '', fn ($x) => $x->cerca($q))
            ->when($request->integer('genitore'), fn ($x, $id) => $x->where('genitore_id', $id));
        match (true) {
            $stato === 'cestino' && $tutto => $elenco->onlyTrashed(),
            $stato === 'scaduti' => $elenco->where('stato', 'pubblicato')->where('al', '<', now()),
            isset(config('sito.stati')[$stato]) => $elenco->where('stato', $stato),
            default => null,
        };

        return view('sito.gestione.contenuti', ['contenuti' => $elenco->orderByDesc('updated_at')->orderByDesc('id')->paginate(25)->withQueryString(), 'tipo' => $tipo, 'stato' => $stato, 'q' => $q, 'tutto' => $tutto]);
    }

    private function modulo(Request $request, Contenuto $c)
    {
        $u = $request->user();
        $legami = collect($c->tipo('campi'))->pluck('con')->filter()->unique()
            ->mapWithKeys(fn ($t) => [$t => Contenuto::where('tipo', $t)->when($c->exists, fn ($q) => $q->whereKeyNot($c->id))->orderBy('titolo')->pluck('titolo', 'id')]);

        return view('sito.gestione.contenuto', [
            'c' => $c, 'legami' => $legami, 'tutto' => $u->gestisceSito(),
            'genitori' => $c->tipo === 'pagina' ? $this->genitori($u, $c) : collect(),
            'indirizzi' => $c->tipo === 'percorso' ? Indirizzo::orderBy('nome')->pluck('nome', 'id') : collect(),
            'argomenti' => Argomento::orderBy('nome')->pluck('nome'),
            'personale' => $c->exists && $c->tipo === 'pagina' && $u->gestisceSito() ? User::where('attivo', true)->whereIn('ruolo', ['docente', 'dsga', 'segreteria'])->orderBy('cognome')->orderBy('nome')->get()->mapWithKeys(fn ($x) => [$x->id => $x->nominativo]) : collect(),
        ]);
    }

    /** Pagine che possono contenere questa: mai sé stessa o una sua discendente. */
    private function genitori(User $u, Contenuto $c)
    {
        $tutte = Contenuto::where('tipo', 'pagina')->orderBy('titolo')->get(['id', 'titolo', 'genitore_id', 'tipo']);
        if ($c->exists) {
            $vietate = [$c->id];
            do {
                $n = count($vietate);
                $vietate = array_unique([...$vietate, ...$tutte->whereIn('genitore_id', $vietate)->pluck('id')]);
            } while (count($vietate) > $n);
            $tutte = $tutte->whereNotIn('id', $vietate);
        }

        return ($u->gestisceSito() ? $tutte : $tutte->filter(fn ($p) => $p->cura($u)))->pluck('titolo', 'id');
    }

    public function nuovo(Request $request, string $tipo)
    {
        $this->entra($request);
        abort_unless(isset(config('sito.tipi')[$tipo]), 404);
        $u = $request->user();
        $this->consenti($u->gestisceSito() || $tipo === 'pagina');
        $c = new Contenuto(['tipo' => $tipo, 'genitore_id' => $request->integer('genitore') ?: null]);

        return $this->modulo($request, $c);
    }

    public function modifica(Request $request, Contenuto $contenuto)
    {
        $this->consenti($contenuto->cura($request->user()));

        return $this->modulo($request, $contenuto);
    }

    public function crea(Request $request, string $tipo)
    {
        $this->entra($request);
        abort_unless(isset(config('sito.tipi')[$tipo]), 404);
        $this->consenti($request->user()->gestisceSito() || $tipo === 'pagina');

        return $this->salva($request, new Contenuto(['tipo' => $tipo, 'autore_id' => $request->user()->id]));
    }

    public function aggiorna(Request $request, Contenuto $contenuto)
    {
        $this->consenti($contenuto->cura($request->user()));

        return $this->salva($request, $contenuto);
    }

    private function salva(Request $request, Contenuto $c)
    {
        $u = $request->user();
        $tutto = $u->gestisceSito();
        $t = $c->tipo();
        $conPeriodo = ! empty($t['periodo']);
        $regole = [
            'titolo' => 'required|string|max:200', 'sommario' => 'nullable|string|max:400', 'testo' => 'nullable|string|max:200000',
            'categoria' => ['nullable', Rule::in($t['categorie'])], 'argomenti' => 'nullable|string|max:500',
            'dal' => 'nullable|date', 'al' => 'nullable|date', 'visibilita' => ['nullable', Rule::in(array_keys(config('sito.visibilita')))],
            'genitore_id' => 'nullable|integer', 'copertina_id' => ['nullable', File::esiste()], 'copertina' => ['nullable', ...ArchivioSito::REGOLE_IMMAGINE], 'copertina_testo' => 'nullable|required_with:copertina|string|max:250',
            'allegati' => 'nullable|array|max:20', 'allegati.*' => ArchivioSito::REGOLE, 'galleria' => 'nullable|array|max:40', 'galleria.*' => ArchivioSito::REGOLE_IMMAGINE,
            'nomi' => 'nullable|array', 'nomi.*' => 'nullable|string|max:250', 'ordine' => 'nullable|integer|between:0,9999',
            'inizio_giorno' => [$c->tipo === 'evento' ? 'required' : 'nullable', 'date'], 'inizio_ora' => 'nullable|date_format:H:i', 'fine_giorno' => 'nullable|date|after_or_equal:inizio_giorno', 'fine_ora' => 'nullable|date_format:H:i',
            'giorni' => 'nullable|array', 'giorni.*' => 'integer|between:1,7',
        ];
        foreach ($t['campi'] as $k => $campo) {
            $regole["dati.$k"] = match ($campo['tipo']) {
                'editor' => 'nullable|string|max:100000', 'email' => 'nullable|email|max:150', 'url' => ['nullable', 'string', 'max:500', 'regex:#^(https?://|/)[^\s]+$#i'], 'date' => 'nullable|date', 'numero' => 'nullable|integer|between:0,100000',
                'scelta' => ['nullable', Rule::in($campo['opzioni'] ?? [])], 'indirizzo' => 'nullable|exists:indirizzi,id', 'contenuto' => ['nullable', Rule::exists('sito_contenuti', 'id')->where('tipo', $campo['con'])], 'contenuti' => 'nullable|array|max:50', default => 'nullable|string|max:300',
            };
            if ($campo['tipo'] === 'contenuti') {
                $regole["dati.$k.*"] = Rule::exists('sito_contenuti', 'id')->where('tipo', $campo['con']);
            }
        }
        $nomi = collect($t['campi'])->mapWithKeys(fn ($x, $k) => ["dati.$k" => mb_strtolower($x['nome'])])->all();
        $d = $request->validate($regole, ['copertina_testo.required_with' => 'Descrivi l\'immagine di copertina: serve a chi non può vederla.', 'inizio_giorno.required' => 'Indica quando si svolge l\'evento.', 'dati.*.regex' => 'L\'indirizzo deve iniziare con https://.'], $nomi + ['inizio_giorno' => 'inizio', 'fine_giorno' => 'fine', 'allegati.*' => 'allegato', 'galleria.*' => 'foto']);

        // La home e i documenti obbligatori restano a chi ha il permesso Web.
        if (! empty($d['dal']) && ! empty($d['al']) && strtotime($d['al']) <= strtotime($d['dal'])) {
            throw ValidationException::withMessages(['al' => 'La fine della pubblicazione deve seguire l\'inizio.']);
        }
        if (($d['fine_giorno'] ?? $d['inizio_giorno'] ?? null) === ($d['inizio_giorno'] ?? null) && ! empty($d['inizio_ora']) && ! empty($d['fine_ora']) && $d['fine_ora'] <= $d['inizio_ora']) {
            throw ValidationException::withMessages(['fine_ora' => 'L\'ora di fine deve seguire quella di inizio.']);
        }
        $this->controllaImmagini([$d['testo'] ?? '', ...array_filter($d['dati'] ?? [], 'is_string')]);
        $genitore = $d['genitore_id'] ?? null;
        if ($c->tipo === 'pagina') {
            $ammessi = $this->genitori($u, $c);
            if (($genitore && ! $ammessi->has($genitore)) || (! $tutto && ! $genitore && ! $u->pagineAssegnate()->contains($c->id))) {
                throw ValidationException::withMessages(['genitore_id' => 'Scegli la pagina che contiene questa tra quelle che curi.']);
            }
        }

        $dati = [];
        foreach ($t['campi'] as $k => $campo) {
            $v = $d['dati'][$k] ?? null;
            $dati[$k] = match ($campo['tipo']) {
                'editor' => TestoFormattato::pulisci($v, true), 'contenuto', 'indirizzo', 'numero' => $v ? (int) $v : null, 'contenuti' => $v ? array_map('intval', array_values($v)) : null, default => $v
            };
        }
        if ($c->tipo === 'evento' && ! empty($d['giorni'])) {
            $dati['giorni'] = array_map('intval', $d['giorni']);
        }
        $data = fn ($g, $o) => ! empty($d[$g]) ? $d[$g].' '.($d[$o] ?? '00:00') : null;
        $c->fill(['titolo' => $d['titolo'], 'sommario' => $d['sommario'] ?? null, 'testo' => $d['testo'] ?? null, 'categoria' => $d['categoria'] ?? null, 'dati' => array_filter($dati, fn ($x) => $x !== null && $x !== '' && $x !== []), 'genitore_id' => $c->tipo === 'pagina' ? $genitore : null]);
        if ($conPeriodo) {
            $c->fill(['inizio' => $data('inizio_giorno', 'inizio_ora'), 'fine' => $data(! empty($d['fine_giorno']) ? 'fine_giorno' : 'inizio_giorno', 'fine_ora')]);
            if (empty($d['fine_giorno']) && empty($d['fine_ora'])) {
                $c->fine = null;
            }
        }
        // Servizi e schede previste dal modello sono pubblici per legge; notizie, eventi e pagine si possono riservare.
        $c->visibilita = empty($t['pubblico']) ? ($d['visibilita'] ?? 'tutti') : 'tutti';
        if ($tutto) {
            $c->fill(['dal' => $d['dal'] ?? null, 'al' => $d['al'] ?? null, 'in_evidenza' => $request->boolean('in_evidenza'), 'ordine' => $d['ordine'] ?? $c->ordine ?? 0]);
        }
        if ($c->isDirty('titolo') && $c->exists && $c->stato !== 'pubblicato') {
            $c->slug = Contenuto::slugLibero($c->tipo, $c->titolo, $c->id);
        }

        $azione = $request->input('azione', 'bozza');
        if ($azione === 'pubblica') {
            // Chi cura una pagina già in linea la aggiorna subito; una pagina nuova la approva chi ha il permesso Web.
            $c->stato = $tutto || $c->getOriginal('stato') === 'pubblicato' ? 'pubblicato' : 'da_approvare';
        } else {
            $this->consenti($tutto || $c->getOriginal('stato') !== 'pubblicato');
            $c->stato = 'bozza';
        }
        $daApprovare = $c->stato === 'da_approvare' && $c->getOriginal('stato') !== 'da_approvare';

        DB::transaction(function () use ($request, $c, $d) {
            if ($file = $request->file('copertina')) {
                $c->copertina_id = $this->archivio->salva($file, ['cartella' => 'Copertine', 'descrizione' => $d['copertina_testo']])->id;
            } else {
                $c->copertina_id = $d['copertina_id'] ?? null;
            }
            $c->save();
            $c->argomenti()->sync(Argomento::daTesto($d['argomenti'] ?? null)->pluck('id'));
            foreach ($d['nomi'] ?? [] as $id => $nome) {
                $c->file()->whereKey($id)->update(['descrizione' => $nome]);
            }
            foreach (['allegati' => 'allegato', 'galleria' => 'galleria'] as $campo => $uso) {
                $n = (int) $c->file()->where('uso', $uso)->max('ordine');
                foreach ($request->file($campo, []) as $f) {
                    $this->archivio->salva($f, ['contenuto_id' => $c->id, 'uso' => $uso, 'ordine' => ++$n]);
                }
            }
        });
        if ($daApprovare) {
            $this->avvisaWeb($c);
        }
        $mancano = $c->stato === 'pubblicato' ? $c->mancanti() : [];

        return $this->fatto(match ($c->stato) {
            'pubblicato' => ($c->inLinea() ? 'Pubblicato sul sito.' : 'Salvato: sarà visibile solo nel periodo indicato.')
                .($mancano ? ' Per completare la scheda manca: '.mb_strtolower(implode(', ', $mancano)).'.' : ''),
            'da_approvare' => 'Inviato a chi cura il sito, che lo pubblicherà.', default => 'Bozza salvata: la vede solo chi cura il sito.',
        }, 'gestione-sito.contenuti.modifica', $c);
    }

    private function avvisaWeb(Contenuto $c): void
    {
        $chi = User::where('attivo', true)->where(fn ($q) => $q->whereIn('id', Incarico::attivi()->where('tipo', 'web')->select('user_id')))->pluck('id');
        if ($chi->isEmpty()) {
            $chi = User::where('attivo', true)->where('ruolo', 'dirigente')->pluck('id');
        }
        app(Notifiche::class)->invia($chi, 'documento', 'Sito: pagina da approvare', $c->titolo, route('gestione-sito.contenuti.modifica', $c));
    }

    public function stato(Request $request, Contenuto $contenuto)
    {
        $nuovo = $request->validate(['stato' => 'required|in:bozza,pubblicato'])['stato'];
        $contenuto->update(['stato' => $nuovo]);

        return $this->fatto($nuovo === 'pubblicato' ? 'Pubblicato sul sito.' : 'Tolto dal sito: ora è una bozza.');
    }

    public function elimina(Request $request, Contenuto $contenuto)
    {
        $u = $request->user();
        $this->consenti($u->gestisceSito() || ($contenuto->autore_id === $u->id && $contenuto->stato !== 'pubblicato' && $contenuto->cura($u)));
        if (in_array((string) $contenuto->id, [impostazione('sito_pagina_privacy'), impostazione('sito_pagina_note')], true)) {
            return back()->withErrors('Questa pagina è obbligatoria e collegata al piè di pagina: puoi modificarla, non eliminarla.');
        }
        $contenuto->delete();

        return $this->fatto('Spostato nel cestino.', 'gestione-sito.contenuti', ['tipo' => $contenuto->tipo]);
    }

    public function ripristina(Contenuto $contenuto)
    {
        $contenuto->restore();
        $contenuto->update(['stato' => 'bozza']);

        return $this->fatto('Ripristinato come bozza.', 'gestione-sito.contenuti.modifica', $contenuto);
    }

    public function eliminaDefinitivo(Contenuto $contenuto)
    {
        abort_unless($contenuto->trashed(), 422);
        $contenuto->file()->withTrashed()->get()->each(fn ($f) => $this->archivio->elimina($f));
        $contenuto->versioni()->delete();
        $contenuto->forceDelete();

        return $this->fatto('Eliminato definitivamente.');
    }

    /** Torna a un testo precedente; quello attuale diventa a sua volta una versione. */
    public function versione(Request $request, Contenuto $contenuto)
    {
        $this->consenti($contenuto->cura($request->user()));
        $v = $contenuto->versioni()->findOrFail($request->validate(['versione' => 'required|integer'])['versione']);
        $contenuto->update(['testo' => VersioneTesto::find($v->id)->testo]);

        return $this->fatto('Testo ripristinato.');
    }

    public function curatori(Request $request, Contenuto $contenuto)
    {
        abort_unless($contenuto->tipo === 'pagina', 422);
        $ids = $request->validate(['curatori' => 'nullable|array|max:30', 'curatori.*' => Rule::exists('users', 'id')->whereIn('ruolo', ['docente', 'dsga', 'segreteria'])])['curatori'] ?? [];
        $contenuto->curatori()->sync($ids);

        return $this->fatto($ids ? 'Ora queste persone possono modificare la pagina e proporne altre al suo interno.' : 'La pagina non è affidata a nessuno.');
    }

    public function eliminaAllegato(Request $request, File $file)
    {
        abort_unless($file->contenuto_id && $file->contenuto, 404);
        $this->consenti($file->contenuto->cura($request->user()));
        $this->archivio->elimina($file);

        return $this->fatto('File eliminato.');
    }

    /** Elenchi per le finestre dell'editor: pagine e file da collegare, immagini da inserire. */
    public function elenchi(Request $request, string $cosa)
    {
        $this->entra($request);
        $file = File::archivio()->orderBy('nome')->limit(1000)->get();
        $cartelle = fn ($lista) => $lista->groupBy(fn ($f) => $f->cartella ?: 'Senza cartella')->sortKeys()->map(fn ($x, $k) => ['title' => (string) $k, 'menu' => $x->map(fn ($f) => ['title' => $f->titolo, 'value' => $f->indirizzo])->values()])->values();
        if ($cosa === 'immagini') {
            return $cartelle($file->filter(fn ($f) => $f->immagine()));
        }
        $pagine = collect(config('sito.tipi'))->map(fn ($t, $k) => ['title' => $t['plurale'], 'menu' => Contenuto::where('tipo', $k)->orderBy('titolo')->limit(300)->get(['id', 'tipo', 'titolo', 'slug'])->map(fn ($c) => ['title' => Str::limit($c->titolo, 70), 'value' => '/'.$c->tipo('percorso').'/'.$c->slug])->values()])->filter(fn ($x) => $x['menu']->isNotEmpty())->values();

        return $pagine->concat($cartelle($file)->map(fn ($x) => ['title' => 'File: '.$x['title']] + $x));
    }

    /** Raccolta a quadratini da cui l'editor e i moduli prendono un'immagine. */
    public function scegli(Request $request)
    {
        $this->entra($request);

        return ImmaginiController::elenco(File::archivio(), $request);
    }

    /** Immagine caricata dall'editor. */
    public function carica(Request $request)
    {
        $this->entra($request);
        $request->validate(['file' => ['required', ...ArchivioSito::REGOLE_IMMAGINE]]);

        return ['location' => $this->archivio->salva($request->file('file'), ['cartella' => 'Immagini dei testi'])->indirizzo];
    }
}
