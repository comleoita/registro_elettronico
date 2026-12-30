<?php

namespace App\Http\Controllers;

use App\Models\AccessoAtti;
use App\Models\AccessoAttiControinteressato as Controinteressato;
use App\Models\Allegato;
use App\Models\Alunno;
use App\Models\Impostazione;
use App\Models\LogAttivita;
use App\Services\AccessoAtti as Servizio;
use App\Services\ArchivioRiservato;
use App\Services\EsportaTabella;
use App\Services\Protocollo;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Richieste di accesso ai documenti. Le vedono dirigenza, segreteria, DSGA e protocollo; esito e riesame solo la dirigenza. */
class AccessoAttiController extends Controller
{
    private const FILE = ['file', 'max:10240', 'mimes:pdf,doc,docx,odt,xls,xlsx,ods,txt,jpg,jpeg,png,zip,p7m,eml'];

    public function __construct(private Servizio $servizio) {}

    public function index(Request $request)
    {
        $tutte = $this->elenco($request);

        return view('accesso-atti.index', [
            'richieste' => $tutte, 'anni' => AccessoAtti::query()->distinct()->orderByDesc('anno')->pluck('anno', 'anno'),
            'allarmi' => AccessoAtti::aperte()->with('controinteressati')->get()->map->allarme()->filter()->countBy(),
        ]);
    }

    private function elenco(Request $request)
    {
        $q = trim((string) $request->query('q'));

        return AccessoAtti::with(['controinteressati', 'protocolli'])
            ->when(isset(AccessoAtti::TIPI[$request->query('tipo')]), fn ($x) => $x->where('tipo', $request->query('tipo')))
            ->when((int) $request->query('anno'), fn ($x, $anno) => $x->where('anno', $anno))
            ->when($request->query('vista') === 'aperte', fn ($x) => $x->aperte())
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('richiedente', 'like', "%$q%")->orWhere('oggetto', 'like', "%$q%")->when(ctype_digit($q), fn ($z) => $z->orWhere('numero', (int) $q))))
            ->orderByDesc('arrivata_il')->orderByDesc('id')->paginate(25)->withQueryString();
    }

    /** Il registro completo, per l'ufficio; con "pubblico" quello senza dati personali. */
    public function esporta(Request $request, string $formato, EsportaTabella $esporta)
    {
        $decisione = ['Controinteressati', 'Data decisione', 'Esito', 'Riesame'];
        if ($request->boolean('pubblico')) {
            return $esporta->risposta($formato, 'Registro degli accessi', ['Numero', 'Data richiesta', 'Tipo', 'Oggetto', ...$decisione], $this->servizio->registroPubblico(impostazione('accessi_documentale_pubblico') === '1'));
        }
        $righe = AccessoAtti::with(['controinteressati', 'alunno'])->when((int) $request->query('anno'), fn ($x, $anno) => $x->where('anno', $anno))->orderBy('anno')->orderBy('numero')->get()
            ->map(fn (AccessoAtti $r) => [
                $r->codice, $r->arrivata_il->format('d/m/Y'), AccessoAtti::TIPI_BREVI[$r->tipo], $r->richiedente, $r->alunno?->nominativo, $r->oggetto, $r->scadenza()?->format('d/m/Y'),
                $r->controinteressati->pluck('nome')->join(', '), $r->esito_il?->format('d/m/Y'), $r->esito ? AccessoAtti::ESITI[$r->esito] : AccessoAtti::STATI[$r->stato()],
                $r->esito_motivazione, $r->consegnata_il?->format('d/m/Y'), $r->riesame_esito ? AccessoAtti::RIESAME_ESITI[$r->riesame_esito] : ($r->riesame_il ? 'In corso' : ''), $r->annullata_motivo,
            ]);

        return $esporta->risposta($formato, 'Registro degli accessi completo', ['Numero', 'Arrivo', 'Tipo', 'Richiedente', 'Studente', 'Oggetto', 'Scadenza', 'Controinteressati', 'Data decisione', 'Esito', 'Motivazione', 'Consegna', 'Riesame', 'Annullata per'], $righe);
    }

    public function create()
    {
        return view('accesso-atti.nuova', ['studenti' => $this->studenti()]);
    }

    private function studenti()
    {
        return Alunno::with('iscrizioneCorrente.classe')->orderBy('cognome')->orderBy('nome')->get()->mapWithKeys(fn ($a) => [$a->id => $a->nominativo.($a->classe ? " ({$a->classe->nome})" : '')]);
    }

    private function regole(): array
    {
        return [
            'richiedente' => ['required', 'string', 'max:200'], 'recapito' => ['nullable', 'string', 'max:500'], 'email' => ['nullable', 'email', 'max:200'],
            'alunno_id' => ['nullable', 'integer', 'exists:alunni,id'], 'oggetto' => ['required', 'string', 'max:500'],
        ];
    }

    public function store(Request $request)
    {
        $d = $request->validate($this->regole() + [
            'tipo' => ['required', Rule::in(array_keys(AccessoAtti::TIPI))], 'arrivata_il' => ['required', 'date', 'before_or_equal:today', 'after:2000-01-01'],
            'mezzo' => ['required', Rule::in(array_keys(AccessoAtti::MEZZI))], 'motivazione' => ['required_if:tipo,documentale', 'nullable', 'string', 'max:5000'],
            'allegati' => ['nullable', 'array', 'max:10'], 'allegati.*' => self::FILE,
        ], ['motivazione.required_if' => 'La richiesta di accesso ai documenti deve essere motivata: riporta il motivo scritto dal richiedente.']);
        unset($d['allegati']);
        // Per l'accesso civico la motivazione non è dovuta: non si conserva.
        if ($d['tipo'] !== 'documentale') {
            $d['motivazione'] = null;
        }
        $r = $this->servizio->registra($d, (array) $request->file('allegati', []), $request->user());

        return $this->fatto("Richiesta n. {$r->codice} registrata. Scade il {$r->scadenza()->format('d/m/Y')}.", 'accesso-atti.show', $r);
    }

    public function show(AccessoAtti $accesso)
    {
        $accesso->load(['controinteressati', 'eventi', 'allegati', 'alunno', 'decisore', 'protocolli']);

        return view('accesso-atti.show', ['r' => $accesso, 'studenti' => $this->studenti()]);
    }

    /** Errori di un'azione: il messaggio compare nella finestra da cui è partita. */
    private function errore(string $campo, string $messaggio): never
    {
        throw ValidationException::withMessages([$campo => $messaggio]);
    }

    private function viva(AccessoAtti $r): void
    {
        if ($r->annullata_il) {
            $this->errore('richiesta', 'La richiesta è annullata: non si modifica più.');
        }
    }

    public function update(Request $request, AccessoAtti $accesso)
    {
        $this->viva($accesso);
        $accesso->update($request->validate($this->regole()));
        if ($accesso->wasChanged()) {
            $campi = array_keys(array_diff_key($accesso->getChanges(), ['updated_at' => 1]));
            $this->servizio->annota($accesso, 'Dati corretti', implode(', ', str_replace(['alunno_id', 'recapito'], ['studente', 'recapiti'], $campi)));
        }

        return $this->fatto('Dati aggiornati.');
    }

    public function aggiungiFile(Request $request, AccessoAtti $accesso)
    {
        $this->viva($accesso);
        $request->validate(['allegati' => ['required', 'array', 'max:10'], 'allegati.*' => self::FILE]);
        $this->servizio->allega($accesso, $request->file('allegati'));
        $this->servizio->annota($accesso, 'File aggiunti', collect($request->file('allegati'))->map->getClientOriginalName()->join(', '));

        return $this->fatto('File aggiunti.');
    }

    public function allegato(AccessoAtti $accesso, Allegato $allegato)
    {
        abort_unless($allegato->allegabile_type === $accesso->getMorphClass() && $allegato->allegabile_id === $accesso->id, 404);
        $contenuto = app(ArchivioRiservato::class)->leggi($allegato);
        LogAttivita::scrivi('lettura', $accesso, ['allegato_id' => $allegato->id]);

        return response()->streamDownload(fn () => print ($contenuto), $allegato->nome, ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'no-store, private']);
    }

    public function aggiungiControinteressato(Request $request, AccessoAtti $accesso)
    {
        $this->viva($accesso);
        abort_unless($accesso->prevedeControinteressati(), 404);
        $c = $accesso->controinteressati()->create($this->datiControinteressato($request, $accesso));
        $this->servizio->annota($accesso, 'Controinteressato aggiunto', $c->nome.($c->avvisato_il ? ', avvisato il '.$c->avvisato_il->format('d/m/Y') : ''));

        return $this->fatto('Controinteressato aggiunto.');
    }

    private function datiControinteressato(Request $request, AccessoAtti $r): array
    {
        $da = $r->arrivata_il->format('Y-m-d');

        return $request->validate([
            'nome' => ['required', 'string', 'max:200'], 'recapito' => ['nullable', 'string', 'max:500'],
            'avvisato_il' => ['nullable', 'date', "after_or_equal:$da", 'before_or_equal:today', 'required_with:ricevuto_il,opposizione_il'],
            'ricevuto_il' => ['nullable', 'date', 'after_or_equal:avvisato_il', 'before_or_equal:today'],
            'opposizione_il' => ['nullable', 'date', 'after_or_equal:avvisato_il', 'before_or_equal:today'],
            'opposizione' => ['nullable', 'string', 'max:5000'], 'esito_comunicato_il' => ['nullable', 'date', "after_or_equal:$da", 'before_or_equal:today'],
        ]);
    }

    private function suo(AccessoAtti $r, Controinteressato $c): void
    {
        abort_unless($c->accesso_id === $r->id, 404);
    }

    public function controinteressato(Request $request, AccessoAtti $accesso, Controinteressato $controinteressato)
    {
        $this->viva($accesso);
        $this->suo($accesso, $controinteressato);
        $controinteressato->update($this->datiControinteressato($request, $accesso));
        $note = array_filter([
            $controinteressato->wasChanged('avvisato_il') && $controinteressato->avvisato_il ? 'avviso del '.$controinteressato->avvisato_il->format('d/m/Y') : null,
            $controinteressato->wasChanged('opposizione_il') && $controinteressato->opposizione_il ? 'opposizione del '.$controinteressato->opposizione_il->format('d/m/Y') : null,
            $controinteressato->wasChanged('esito_comunicato_il') && $controinteressato->esito_comunicato_il ? 'accoglimento comunicato il '.$controinteressato->esito_comunicato_il->format('d/m/Y') : null,
        ]);
        $this->servizio->annota($accesso, 'Controinteressato aggiornato', $controinteressato->nome.($note ? ': '.implode(', ', $note) : ''));

        return $this->fatto('Controinteressato aggiornato.');
    }

    public function togliControinteressato(AccessoAtti $accesso, Controinteressato $controinteressato)
    {
        $this->viva($accesso);
        $this->suo($accesso, $controinteressato);
        if ($controinteressato->avvisato_il) {
            return back()->withErrors(['nome' => 'Chi è già stato avvisato resta nella richiesta.']);
        }
        $controinteressato->delete();
        $this->servizio->annota($accesso, 'Controinteressato tolto prima dell\'avviso', $controinteressato->nome);

        return $this->fatto('Controinteressato tolto.');
    }

    public function avviso(AccessoAtti $accesso, Controinteressato $controinteressato)
    {
        $this->suo($accesso, $controinteressato);
        abort_unless($accesso->prevedeControinteressati() && ! $accesso->annullata_il, 404);

        return Pdf::loadView('accesso-atti.pdf.avviso', ['r' => $accesso, 'c' => $controinteressato])->setPaper('a4')->download("avviso-controinteressato-{$accesso->anno}-{$accesso->numero}.pdf");
    }

    public function integrazione(Request $request, AccessoAtti $accesso)
    {
        $this->viva($accesso);
        $d = $request->validate([
            'integrazione_chiesta_il' => ['required', 'date', 'after_or_equal:'.$accesso->arrivata_il->format('Y-m-d'), 'before_or_equal:today'],
            'integrazione_ricevuta_il' => ['nullable', 'date', 'after_or_equal:integrazione_chiesta_il', 'before_or_equal:today'],
            'integrazione_nota' => ['nullable', 'string', 'max:2000'],
        ]);
        $accesso->update($d);
        $this->servizio->annota($accesso, 'Richiesta di precisazioni', 'Chiesta il '.$accesso->integrazione_chiesta_il->format('d/m/Y').($accesso->integrazione_ricevuta_il ? ', risposta del '.$accesso->integrazione_ricevuta_il->format('d/m/Y') : ''));
        $messaggio = match (true) {
            $accesso->integrazioneInterrompe() => $accesso->integrazione_ricevuta_il ? 'Il termine riparte dalla domanda completata.' : 'Il termine riparte quando arriva la domanda completata.',
            $accesso->tipo === 'documentale' => 'Attenzione: sono passati più di dieci giorni dall\'arrivo, il termine continua a correre.',
            default => 'Per l\'accesso civico la legge non ferma il termine: continua a correre.',
        };

        return $this->fatto($messaggio);
    }

    public function proroga(Request $request, AccessoAtti $accesso)
    {
        $this->viva($accesso);
        $legge = $accesso->scadenzaDiLegge();
        if ($accesso->esito || ! $legge) {
            $this->errore('proroga_al', 'La scadenza si sposta solo mentre il termine è in corso e prima della decisione.');
        }
        $d = $request->validate(['proroga_al' => ['required', 'date', 'after:'.$legge->format('Y-m-d')], 'proroga_motivo' => ['required', 'string', 'max:500']]);
        $accesso->update($d);
        $this->servizio->annota($accesso, 'Nuova scadenza', 'Fino al '.$accesso->proroga_al->format('d/m/Y').": {$accesso->proroga_motivo}");

        return $this->fatto('Nuova scadenza registrata.');
    }

    public function esito(Request $request, AccessoAtti $accesso)
    {
        $this->viva($accesso);
        if (! $accesso->siPuoDecidere()) {
            $this->errore('esito', 'La richiesta ha già una decisione.');
        }
        $d = $request->validate([
            'esito' => ['required', Rule::in(array_keys(AccessoAtti::ESITI))],
            'esito_il' => ['required', 'date', 'after_or_equal:'.$accesso->arrivata_il->format('Y-m-d'), 'before_or_equal:today'],
            'esito_motivazione' => ['required_unless:esito,accolta', 'nullable', 'string', 'max:10000'],
            'differita_al' => ['required_if:esito,differita', 'nullable', 'date', 'after:esito_il'],
        ], ['esito_motivazione.required_unless' => 'Se la richiesta non è accolta per intero serve la motivazione.', 'differita_al.required_if' => 'Il differimento deve indicare la sua durata.']);
        if (in_array($d['esito'], ['accolta', 'parziale'], true) && $accesso->controinteressati->contains->inAttesa(Carbon::parse($d['esito_il']))) {
            $this->errore('esito', 'Non si può ancora accogliere: ogni controinteressato va avvisato e ha dieci giorni per opporsi.');
        }
        $d['differita_al'] = $d['esito'] === 'differita' ? $d['differita_al'] : null;
        $accesso->update($d + ['deciso_da' => $request->user()->id]);
        $this->servizio->annota($accesso, 'Decisione: '.AccessoAtti::ESITI[$accesso->esito], $accesso->esito_motivazione);
        app(Protocollo::class)->evento('esito_accesso', $accesso);

        return $this->fatto('Decisione registrata. Ora puoi scaricare il provvedimento.');
    }

    public function consegna(Request $request, AccessoAtti $accesso)
    {
        $this->viva($accesso);
        if (! $accesso->siPuoConsegnare()) {
            $this->errore('consegnata_il', 'Si consegna solo dopo un accoglimento.');
        }
        $d = $request->validate(['consegnata_il' => ['required', 'date', 'after_or_equal:'.$accesso->esito_il->format('Y-m-d'), 'before_or_equal:today'], 'modo_consegna' => ['required', Rule::in(array_keys(AccessoAtti::CONSEGNE))]]);
        // Nel civico, contro l'opposizione: documenti non prima di quindici giorni dalla comunicazione (art. 5, c. 6, D.Lgs. 33/2013).
        if ($accesso->tipo === 'generalizzato') {
            foreach ($accesso->controinteressati->filter->opposizione_il as $c) {
                $dal = $c->esito_comunicato_il?->copy()->addDays(15);
                if (! $dal || Carbon::parse($d['consegnata_il'])->lt($dal)) {
                    $this->errore('consegnata_il', 'Un controinteressato si è opposto: comunicagli l\'accoglimento e aspetta quindici giorni'.($dal ? " (dal {$dal->format('d/m/Y')})" : '').'.');
                }
            }
        }
        $accesso->update($d);
        $this->servizio->annota($accesso, 'Documenti consegnati', AccessoAtti::CONSEGNE[$accesso->modo_consegna].', '.$accesso->consegnata_il->format('d/m/Y'));

        return $this->fatto('Consegna registrata.');
    }

    public function riesame(Request $request, AccessoAtti $accesso)
    {
        $this->viva($accesso);
        if (! $accesso->riesame_il && ! $accesso->siPuoRiesaminare()) {
            $this->errore('riesame_il', 'Il riesame si registra dopo una decisione o un termine passato senza risposta.');
        }
        $d = $request->validate([
            'riesame_il' => ['required', 'date', 'after_or_equal:'.$accesso->arrivata_il->format('Y-m-d'), 'before_or_equal:today'],
            'riesame_a' => ['required', Rule::in($accesso->tipo === 'documentale' ? ['commissione', 'difensore'] : ['rpct', 'difensore'])],
            'garante_chiesto_il' => ['nullable', 'date', 'after_or_equal:riesame_il', 'before_or_equal:today'],
            'garante_risposto_il' => ['nullable', 'date', 'after_or_equal:garante_chiesto_il', 'before_or_equal:today'],
            'riesame_deciso_il' => ['nullable', 'date', 'after_or_equal:riesame_il', 'before_or_equal:today', 'required_with:riesame_esito'],
            'riesame_esito' => ['nullable', Rule::in(array_keys(AccessoAtti::RIESAME_ESITI)), 'required_with:riesame_deciso_il'],
        ]);
        $accesso->update($d);
        $this->servizio->annota($accesso, 'Riesame', 'Presentato il '.$accesso->riesame_il->format('d/m/Y').($accesso->riesame_esito ? ', '.mb_strtolower(AccessoAtti::RIESAME_ESITI[$accesso->riesame_esito]).' il '.$accesso->riesame_deciso_il->format('d/m/Y') : ''));

        return $this->fatto('Riesame registrato.');
    }

    public function testoPubblico(Request $request, AccessoAtti $accesso)
    {
        $this->viva($accesso);
        $d = $request->validate(['oggetto_pubblico' => ['nullable', 'string', 'max:300']]);
        $accesso->loadMissing(['controinteressati', 'alunno']);
        if (($testo = $d['oggetto_pubblico'] ?? null) && $trovato = $this->servizio->datoPersonale($accesso, $testo)) {
            $this->errore('oggetto_pubblico', "Il testo contiene $trovato: nel registro pubblico non devono esserci dati personali.");
        }
        $accesso->update($d);
        $this->servizio->annota($accesso, $testo ? 'Testo pubblico scritto' : 'Tolta dal registro pubblico', $testo);

        return $this->fatto($testo ? 'Testo pubblico salvato.' : 'La richiesta non compare nel registro pubblico.');
    }

    public function annulla(Request $request, AccessoAtti $accesso)
    {
        $this->viva($accesso);
        // Dopo la decisione annulla solo la dirigenza.
        $this->consenti(! $accesso->esito || $request->user()->dirigenza());
        $d = $request->validate(['motivo' => ['required', 'string', 'max:500']]);
        $this->servizio->annulla($accesso, $d['motivo'], $request->user());

        return $this->fatto('Richiesta annullata: resta nel registro con il motivo.');
    }

    public function provvedimento(AccessoAtti $accesso)
    {
        abort_unless($accesso->esito && ! $accesso->annullata_il, 404);

        return response($this->servizio->provvedimento($accesso), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"provvedimento-accesso-{$accesso->anno}-{$accesso->numero}.pdf\""]);
    }

    public function pubblicazione(Request $request)
    {
        Impostazione::scrivi('accessi_pubblicato', $request->boolean('pubblicato') ? '1' : '0');
        Impostazione::scrivi('accessi_documentale_pubblico', $request->boolean('documentale') ? '1' : '0');

        return $this->fatto($request->boolean('pubblicato') ? 'Il registro degli accessi è sul sito, senza dati personali.' : 'Il registro degli accessi non è sul sito.');
    }

    public function pubblico()
    {
        abort_unless(impostazione('accessi_pubblicato') === '1', 404);

        return view('accesso-atti.pubblico', ['righe' => $this->servizio->registroPubblico(impostazione('accessi_documentale_pubblico') === '1')]);
    }
}
