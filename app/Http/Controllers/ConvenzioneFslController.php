<?php

namespace App\Http\Controllers;

use App\Models\Fsl\Convenzione;
use App\Models\Fsl\Documento;
use App\Models\Fsl\Struttura;
use App\Models\Modello;
use App\Services\ConvenzioniFsl;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Strutture ospitanti e convenzioni: referenti di istituto, dirigenza e segreteria. */
class ConvenzioneFslController extends Controller
{
    public function __construct(private ConvenzioniFsl $servizio) {}

    private function gestore(Request $request): void
    {
        $this->consenti($request->user()->gestisceConvenzioni());
    }

    /** Coordinatori e referenti di classe consultano l'elenco; solo chi le gestisce apre i documenti. */
    public function index(Request $request)
    {
        $u = $request->user();
        $this->consenti($u->gestisceConvenzioni() || $u->classiFsl()->isNotEmpty());
        $stato = $request->query('stato');
        $strutture = Struttura::conOccupati()->with('convenzioni.documenti')->when(! $request->boolean('tutte'), fn ($q) => $q->where('attiva', true))
            ->when(trim((string) $request->query('q')), fn ($q, $t) => $q->where(fn ($w) => $w->where('nome', 'like', "%$t%")->orWhere('settore', 'like', "%$t%")->orWhere('sede', 'like', "%$t%")))->orderBy('nome')->get()
            ->each(fn ($s) => $s->setAttribute('ultima', $s->convenzioni->sortBy(fn ($c) => array_search($c->stato, ['attiva', 'in_scadenza', 'da_firmare', 'bozza', 'scaduta', 'chiusa'], true))->first()));

        return view('scuola-lavoro.strutture.index', ['strutture' => $stato ? $strutture->filter(fn ($s) => $stato === 'senza' ? ! $s->ultima : $s->ultima?->stato === $stato)->values() : $strutture, 'gestisce' => $u->gestisceConvenzioni()]);
    }

    public function salva(Request $request, ?Struttura $struttura = null)
    {
        $this->gestore($request);
        $dati = $request->validate(['nome' => 'required|string|max:160', 'tipo' => ['required', Rule::in(array_keys(Struttura::TIPI))], 'codice_fiscale' => ['nullable', 'regex:/^([0-9]{11}|[A-Za-z0-9]{16})$/'], 'sede' => 'nullable|string|max:200', 'settore' => 'nullable|string|max:120', 'rappresentante' => 'nullable|string|max:120',
            'referente' => 'nullable|string|max:120', 'email' => 'nullable|email|max:160', 'telefono' => 'nullable|string|max:40', 'posti' => 'nullable|integer|between:0,500', 'rischio' => ['nullable', Rule::in(array_keys(Struttura::RISCHI))], 'note' => 'nullable|string|max:500'],
            ['codice_fiscale.regex' => 'Il codice fiscale ha 16 caratteri, la partita IVA 11 cifre.']);
        $s = $struttura ?? new Struttura;
        $s->fill($dati + ['attiva' => $struttura === null || $request->boolean('attiva')])->save();

        return $struttura ? $this->fatto('Struttura aggiornata.') : $this->fatto('Struttura aggiunta: ora prepara la convenzione.', 'scuola-lavoro.strutture.show', $s);
    }

    public function struttura(Request $request, Struttura $struttura)
    {
        $this->gestore($request);

        return view('scuola-lavoro.strutture.show', ['s' => $struttura->load(['convenzioni.documenti']), 'percorsi' => $struttura->percorsi()->with(['alunno.iscrizioneCorrente.classe', 'tutor', 'documenti'])->orderByDesc('fsl_percorsi.dal')->limit(100)->get()]);
    }

    public function eliminaStruttura(Request $request, Struttura $struttura)
    {
        $this->gestore($request);
        if ($struttura->convenzioni()->exists()) {
            return back()->withErrors('La struttura ha delle convenzioni: togli la spunta "Attiva" per non usarla più.');
        }
        $struttura->delete();

        return $this->fatto('Struttura eliminata.', 'scuola-lavoro.strutture.index');
    }

    // --- Convenzioni

    public function store(Request $request, Struttura $struttura)
    {
        $this->gestore($request);
        $dati = $request->validate(['dal' => 'required|date', 'al' => 'required|date|after:dal', 'modello_id' => Modello::regola('convenzione_fsl')]);
        $c = $this->servizio->crea($struttura, $dati['dal'], $dati['al'], $request->user(), $request->boolean('gia_firmata'), $dati['modello_id'] ?? null);

        return $this->fatto($c->testo ? 'Bozza pronta: controlla il testo e prepara la stampa.' : 'Convenzione registrata: ora carica il file firmato.', 'scuola-lavoro.convenzioni.show', $c);
    }

    public function show(Request $request, Convenzione $convenzione)
    {
        $this->gestore($request);

        return view('scuola-lavoro.convenzioni.show', ['c' => $convenzione->load(['struttura', 'documenti.autore', 'documenti.confrontatore', 'protocolli']), 'percorsi' => $convenzione->percorsi()->count(), 'dichiara' => $request->user()->gestione()]);
    }

    private function inBozza(Convenzione $c): void
    {
        abort_unless($c->stato === 'bozza', 422, 'Il testo si modifica solo quando la convenzione è una bozza.');
    }

    public function update(Request $request, Convenzione $convenzione)
    {
        $this->gestore($request);
        $this->inBozza($convenzione);
        $dati = $request->validate(['dal' => 'required|date', 'al' => 'required|date|after:dal', 'testo' => 'required|string|max:200000']);
        $modello = $request->validate(['modello_id' => Modello::regola('convenzione_fsl')])['modello_id'] ?? null;
        $prima = [$convenzione->dal->format('Y-m-d'), $convenzione->al->format('Y-m-d')];
        $convenzione->update($dati);
        $cambiate = $prima !== [$convenzione->dal->format('Y-m-d'), $convenzione->al->format('Y-m-d')];
        if ($request->boolean('ricomponi')) {
            $convenzione->update(['testo' => $this->servizio->testo($convenzione, $modello)]);
        }

        return $this->fatto('Bozza salvata.'.($cambiate && ! $request->boolean('ricomponi') ? ' Le date sono cambiate: controlla che il testo dica lo stesso.' : ''));
    }

    public function prepara(Request $request, Convenzione $convenzione)
    {
        $this->gestore($request);
        $this->inBozza($convenzione);
        $this->servizio->prepara($convenzione);

        return $this->fatto('Convenzione pronta per la firma: scarica il PDF, falla firmare e carica qui la copia.');
    }

    public function bozza(Request $request, Convenzione $convenzione)
    {
        $this->gestore($request);
        abort_unless($convenzione->stato === 'da_firmare' && $convenzione->testo !== null, 422);
        $convenzione->update(['preparata_il' => null, 'impronta' => null]);

        return $this->fatto('La convenzione è di nuovo una bozza: le copie già stampate non valgono più.');
    }

    public function pdf(Request $request, Convenzione $convenzione)
    {
        $this->gestore($request);
        abort_if($convenzione->testo === null, 404);

        return $this->servizio->pdfConvenzione($convenzione->load('struttura'))->download(ConvenzioniFsl::nomeFile($convenzione->codice.' '.$convenzione->struttura->nome));
    }

    public function carica(Request $request, Convenzione $convenzione)
    {
        $this->gestore($request);
        abort_if($convenzione->chiusa_il, 422, 'La convenzione è chiusa.');
        $dati = $request->validate(['tipo' => ['required', Rule::in(['firmato', 'rischi', 'altro'])], 'firma' => ['required_if:tipo,firmato', 'nullable', Rule::in(array_keys(Documento::FIRME))], 'originale' => 'nullable|string|max:200', 'file' => ['required', 'file', 'max:10240']]);
        if ($dati['tipo'] === 'firmato' && $convenzione->stato === 'bozza') {
            return back()->withErrors('Prima prepara la convenzione per la firma: così il testo firmato è quello conservato qui.');
        }
        $this->servizio->carica($convenzione, $dati['tipo'], $request->file('file'), $dati['firma'] ?? null, $dati['originale'] ?? null, $request->user());

        return $this->fatto($dati['tipo'] === 'firmato' ? 'Convenzione firmata caricata.' : 'Documento caricato.');
    }

    /** Recesso o fine anticipata: i percorsi in corso restano, ma non se ne aprono altri. */
    public function chiudi(Request $request, Convenzione $convenzione)
    {
        $this->gestore($request);
        if ($convenzione->chiusa_il) {
            $convenzione->update(['chiusa_il' => null, 'motivo' => null]);

            return $this->fatto('Convenzione riaperta.');
        }
        $convenzione->update($request->validate(['motivo' => 'required|string|max:200']) + ['chiusa_il' => now()]);

        return $this->fatto('Convenzione chiusa.');
    }

    public function destroy(Request $request, Convenzione $convenzione)
    {
        $this->gestore($request);
        if ($convenzione->documenti()->exists() || $convenzione->percorsi()->exists()) {
            return back()->withErrors('La convenzione ha documenti o percorsi: si può solo chiudere.');
        }
        $s = $convenzione->struttura_id;
        $convenzione->delete();

        return $this->fatto('Convenzione eliminata.', 'scuola-lavoro.strutture.show', $s);
    }

    // --- File

    /** Il file com'è stato caricato, se corrisponde ancora alla sua impronta. */
    public function documento(Request $request, Documento $documento)
    {
        $u = $request->user();
        $di = $documento->soggetto;
        $this->consenti($di instanceof Convenzione ? $u->gestisceConvenzioni() : $di->vede($u) && ($documento->tipo !== 'valutazione' || ! $u->segreteria()));

        return $this->servizio->scarica($documento);
    }

    /** Solo dirigenza e segreteria, che conservano gli originali. */
    public function conforme(Request $request, Documento $documento)
    {
        $this->consenti($request->user()->gestione());
        abort_unless($documento->firma === 'carta', 422, 'La dichiarazione serve solo per le copie di documenti firmati su carta.');
        $dati = $request->validate(['originale' => 'required|string|max:200', 'confrontata' => 'accepted'], ['confrontata.accepted' => 'Conferma di aver confrontato la copia con l\'originale.', 'originale.required' => 'Scrivi dove si trova l\'originale.']);
        $this->servizio->dichiaraConforme($documento, $dati['originale'], $request->user());

        return $this->fatto('Dichiarazione registrata.');
    }
}
