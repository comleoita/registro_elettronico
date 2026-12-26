<?php

namespace App\Http\Controllers\Protocollo;

use App\Http\Controllers\Controller;
use App\Models\Impostazione;
use App\Models\Incarico;
use App\Models\Modello;
use App\Models\Protocollo\Corrispondente;
use App\Models\Protocollo\Documento;
use App\Models\Protocollo\Emergenza;
use App\Models\Protocollo\Giornaliero;
use App\Models\Protocollo\ModelloRegistrazione;
use App\Models\Protocollo\Registrazione;
use App\Models\Protocollo\Regola;
use App\Models\Protocollo\Versamento;
use App\Models\Protocollo\Voce;
use App\Models\User;
use App\Services\CasellaProtocollo;
use App\Services\Contrassegno;
use App\Services\CopieProtocollate;
use App\Services\DocumentiProtocollo;
use App\Services\PacchettiProtocollo;
use App\Services\Protocollo;
use App\Services\RegistroProtocollo;
use App\Services\Segnatura;
use App\Support\PdfTimbrato;
use App\Support\Segnaposto;
use App\Support\Segreti;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Impostazioni del protocollo: regole, titolario, rubrica, conservazione, casella e persone. */
class ImpostazioniController extends Controller
{
    public function index()
    {
        return view('protocollo.impostazioni.index');
    }

    // --- Documenti del registro

    public function documenti()
    {
        return view('protocollo.impostazioni.documenti', ['regole' => Regola::tutte(), 'voci' => Voce::scelte()]);
    }

    public function regola(Request $request, string $tipo)
    {
        $t = config("protocollo.tipi.$tipo") ?? abort(404);
        $d = $request->validate(['modo' => ['required', Rule::in(array_keys(config('protocollo.modi')))], 'voce_id' => ['nullable', Rule::exists('protocollo_voci', 'id')->where(fn ($q) => $q->where('livello', '>', 1))]]);
        Regola::updateOrCreate(['tipo' => $tipo], $d + ['voce_id' => null, 'fascicola' => $request->boolean('fascicola'), 'riservata' => $request->boolean('riservata') || ! empty($t['sempre_riservata'])]);

        return $this->fatto("{$t['nome']}: regola salvata. Vale per i prossimi documenti.");
    }

    /** Mette fra i documenti da protocollare quelli dell'anno in corso che non hanno ancora un numero. */
    public function recupera(string $tipo, DocumentiProtocollo $tipi, Protocollo $protocollo)
    {
        abort_unless(config("protocollo.tipi.$tipo"), 404);
        $n = 0;
        $tipi->esistenti($tipo)->orderBy('id')->chunkById(100, function ($gruppo) use ($tipo, $tipi, $protocollo, &$n) {
            foreach ($gruppo as $m) {
                foreach ($tipi->fasi($tipo, $m) as $fase) {
                    $a = rescue(fn () => $protocollo->proponi($tipo, $m, $fase));
                    $n += $a?->wasRecentlyCreated && $a->stato === 'attesa' ? 1 : 0;
                }
            }
        });

        return $this->fatto($n ? "$n documenti aggiunti a quelli da protocollare." : 'Tutti i documenti di questo tipo hanno già un numero o sono già in elenco.', $n ? 'protocollo.index' : null);
    }

    // --- Titolario

    public function titolario()
    {
        return view('protocollo.impostazioni.titolario', ['titoli' => Voce::where('livello', 1)->with('voci.voci')->orderBy('ordine')->get()]);
    }

    /** Le voci ufficiali non cambiano: la scuola aggiunge le sue sotto una classe. */
    public function creaVoce(Request $request)
    {
        $d = $request->validate(['genitore_id' => ['required', Rule::exists('protocollo_voci', 'id')->where('livello', 2)], 'nome' => 'required|string|max:250', 'conservazione' => ['nullable', Rule::in(array_keys(config('protocollo.conservazione')))]]);
        $p = Voce::findOrFail($d['genitore_id']);
        $n = 1 + (int) $p->voci()->reorder()->get()->max(fn ($v) => (int) substr(strrchr($v->codice, '.'), 1));
        $v = Voce::create($d + ['codice' => "{$p->codice}.$n", 'livello' => 3, 'ordine' => $p->ordine]);

        return $this->fatto("Voce {$v->codice} aggiunta.");
    }

    public function aggiornaVoce(Request $request, Voce $voce)
    {
        $d = $request->validate(['nome' => [$voce->ufficiale ? 'exclude' : 'required', 'string', 'max:250'], 'conservazione' => ['nullable', Rule::in(array_keys(config('protocollo.conservazione')))], 'note' => 'nullable|string|max:500']);
        $voce->update($d + ['conservazione' => null, 'note' => null, 'attiva' => $request->boolean('attiva')]);

        return $this->fatto("Voce {$voce->codice} aggiornata.");
    }

    // --- Rubrica

    public function rubrica(Request $request)
    {
        $q = trim((string) $request->query('q'));

        return view('protocollo.impostazioni.rubrica', [
            'voci' => Corrispondente::when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('nome', 'like', "%$q%")->orWhere('email', 'like', "%$q%")->orWhere('pec', 'like', "%$q%")->orWhere('gruppo', 'like', "%$q%")))->orderBy('nome')->paginate(30)->withQueryString(),
            'q' => $q, 'gruppi' => Corrispondente::whereNotNull('gruppo')->distinct()->orderBy('gruppo')->pluck('gruppo'), 'modelli' => ModelloRegistrazione::orderBy('nome')->get(),
        ]);
    }

    private function corrispondente(Request $request): array
    {
        return $request->validate(['tipo' => ['required', Rule::in(array_keys(config('protocollo.soggetti')))], 'nome' => 'required|string|max:200', 'codice' => 'nullable|string|max:40', 'email' => 'nullable|email|max:190', 'pec' => 'nullable|email|max:190', 'indirizzo' => 'nullable|string|max:300', 'gruppo' => 'nullable|string|max:100']);
    }

    public function creaCorrispondente(Request $request)
    {
        Corrispondente::create($this->corrispondente($request));

        return $this->fatto('Aggiunto alla rubrica.');
    }

    public function aggiornaCorrispondente(Request $request, Corrispondente $corrispondente)
    {
        $corrispondente->update($this->corrispondente($request));

        return $this->fatto('Rubrica aggiornata. I protocolli già registrati non cambiano.');
    }

    public function eliminaCorrispondente(Corrispondente $corrispondente)
    {
        $corrispondente->delete();

        return $this->fatto('Tolto dalla rubrica. I protocolli già registrati non cambiano.');
    }

    public function eliminaModello(ModelloRegistrazione $modello)
    {
        $modello->delete();

        return $this->fatto('Modello eliminato.');
    }

    // --- Registri giornalieri, pacchetti per il conservatore ed emergenza

    public function conservazione()
    {
        return view('protocollo.impostazioni.conservazione', ['giornalieri' => Giornaliero::orderByDesc('giorno')->paginate(15), 'versamenti' => Versamento::latest('id')->limit(20)->get(), 'emergenze' => Emergenza::withCount('registrazioni')->latest('dal')->limit(10)->get()]);
    }

    public function giornaliero(Giornaliero $giornaliero)
    {
        $file = $giornaliero->contenuto();

        return response()->streamDownload(fn () => print ($file), 'registro-giornaliero-'.$giornaliero->giorno->format('Y-m-d').'.pdf', ['Content-Type' => 'application/pdf', 'Cache-Control' => 'no-store, private']);
    }

    /** Il pacchetto contiene anche i documenti riservati: lo prepara solo la dirigenza. */
    public function versamento(Request $request, PacchettiProtocollo $pacchetti)
    {
        $this->consenti($request->user()->dirigenza());
        $d = $request->validate(['dal' => 'required|date', 'al' => 'required|date|after_or_equal:dal|before:today'], ['al.before' => 'Il periodo deve finire al più tardi ieri: i registri di oggi non sono ancora chiusi.']);
        set_time_limit(600);
        try {
            [$file, $v] = $pacchetti->versamento(Carbon::parse($d['dal']), Carbon::parse($d['al']), $request->user());
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['dal' => $e->getMessage()]);
        }

        return response()->download($file, 'versamento-'.$v->dal->format('Ymd').'-'.$v->al->format('Ymd').'.zip', ['Cache-Control' => 'no-store, private'])->deleteFileAfterSend();
    }

    /** Annota quando il conservatore ha preso in carico il pacchetto: il registro non lo trasmette e non lo può verificare. */
    public function consegna(Request $request, Versamento $versamento)
    {
        $this->consenti($request->user()->dirigenza());
        $versamento->update($request->validate(['consegnato_il' => 'required|date|before_or_equal:today', 'rapporto' => 'required|string|max:200'], [], ['rapporto' => 'rapporto di versamento']));

        return $this->fatto('Consegna annotata.');
    }

    public function apriEmergenza(Request $request)
    {
        $this->consenti($request->user()->gestione());
        $d = $request->validate(['causa' => 'required|string|max:500', 'autorizzazione' => 'required|string|max:300', 'dal' => 'required|date|before_or_equal:now', 'al' => 'nullable|date|after:dal|before_or_equal:now']);
        Emergenza::create($d + ['autore_id' => $request->user()->id]);

        return $this->fatto('Registro di emergenza annotato. Riporta le registrazioni con Protocolla, indicando il numero di emergenza.');
    }

    public function chiudiEmergenza(Request $request, Emergenza $emergenza)
    {
        $this->consenti($request->user()->gestione());
        abort_if($emergenza->al, 422);
        $emergenza->update(['al' => $request->validate(['al' => 'required|date|after:'.$emergenza->dal->format('Y-m-d H:i:s').'|before_or_equal:now'])['al']]);

        return $this->fatto('Ripresa del protocollo annotata.');
    }

    public function moduloEmergenza(RegistroProtocollo $registro)
    {
        $pdf = $registro->moduloEmergenza();

        return response()->streamDownload(fn () => print ($pdf), 'registro-di-emergenza.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function manuale()
    {
        return Pdf::loadView('pdf.protocollo.manuale', ['testo' => Segnaposto::applica(Modello::predefinito('manuale_protocollo')->testo, [])])->download('manuale-di-gestione.pdf');
    }

    // --- Timbro e contrassegno

    public function timbro(Segnatura $segnatura)
    {
        return view('protocollo.impostazioni.timbro', ['t' => Segnatura::timbro(), 'riga' => $segnatura->riga($this->esempio())]);
    }

    private function esempio(): Registrazione
    {
        return (new Registrazione(['anno' => now()->year, 'numero' => 123, 'registrata_il' => now(), 'verso' => 'interno']))->setRelation('voce', Voce::trova('I.1'));
    }

    private function sceltaTimbro(Request $request): array
    {
        $d = $request->validate(['posizione' => ['required', Rule::in(array_keys(Segnatura::POSIZIONI))], 'corpo' => 'required|numeric|between:6,16', 'colore' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'distanza' => 'required|integer|between:2,25', 'pagine' => 'required|in:prima,tutte']);

        return ['corpo' => (float) $d['corpo'], 'distanza' => (int) $d['distanza'], 'cornice' => $request->boolean('cornice')] + $d;
    }

    public function salvaTimbro(Request $request)
    {
        Impostazione::scrivi('protocollo_timbro', json_encode($this->sceltaTimbro($request)));
        Impostazione::scrivi('protocollo_contrassegno', $request->boolean('contrassegno') ? '1' : '0');

        return $this->fatto('Timbro salvato. Vale da subito per tutti i PDF protocollati, anche quelli di prima.');
    }

    /** PDF di prova con le scelte della pagina, anche se non sono ancora salvate. */
    public function provaTimbro(Request $request, Segnatura $segnatura, Contrassegno $contrassegno)
    {
        $t = $this->sceltaTimbro($request);
        $pdf = Pdf::loadView('pdf.protocollo.prova')->output();
        $glifo = $request->boolean('contrassegno') ? $contrassegno->per((new Documento(['sha256' => hash('sha256', $pdf)]))->forceFill(['id' => 0])->setRelation('registrazione', $this->esempio())) : null;

        return CopieProtocollate::risposta(PdfTimbrato::crea($pdf, Segnatura::latino($segnatura->riga($this->esempio())), $t, $glifo), 'prova-timbro.pdf');
    }

    // --- Scuola e casella

    public function dati(CasellaProtocollo $casella)
    {
        return view('protocollo.impostazioni.dati', ['attiva' => $casella->attiva(), 'password' => Segreti::leggi('protocollo_imap_password') !== null]);
    }

    public function salvaDati(Request $request)
    {
        $d = $request->validate([
            'aoo' => ['nullable', 'regex:/^A[A-Z0-9]{6}$/'], 'uffici' => 'nullable|string|max:500',
            'imap_host' => ['nullable', 'required_if:imap_attiva,1', 'string', 'max:190', 'regex:/^[A-Za-z0-9.\-]+$/'], 'imap_porta' => 'nullable|integer|between:1,65535', 'imap_utente' => 'nullable|required_if:imap_attiva,1|string|max:190', 'imap_password' => 'nullable|string|max:190', 'imap_cartella' => 'nullable|string|max:100',
        ], ['aoo.regex' => 'Il codice AOO è di 7 caratteri e inizia con A: si trova sull\'Indice delle pubbliche amministrazioni.', 'imap_host.required_if' => 'Per accendere la casella serve il server.', 'imap_utente.required_if' => 'Per accendere la casella serve il nome utente.']);
        foreach (['aoo', 'uffici', 'imap_host', 'imap_porta', 'imap_utente', 'imap_cartella'] as $k) {
            Impostazione::scrivi("protocollo_$k", isset($d[$k]) ? (string) $d[$k] : null);
        }
        if (! empty($d['imap_password'])) {
            Segreti::scrivi('protocollo_imap_password', $d['imap_password']);
        }
        if ($request->boolean('imap_attiva') && ! Segreti::leggi('protocollo_imap_password')) {
            Impostazione::scrivi('protocollo_imap_attiva', '0');
            throw ValidationException::withMessages(['imap_password' => 'Per accendere la casella serve la password.']);
        }
        Impostazione::scrivi('protocollo_imap_attiva', $request->boolean('imap_attiva') ? '1' : '0');

        return $this->fatto('Dati salvati.');
    }

    public function provaCasella(CasellaProtocollo $casella)
    {
        if (! $casella->attiva()) {
            return back()->withErrors('Prima inserisci i dati della casella e accendila.');
        }
        try {
            $casella->prova();
        } catch (RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }

        return $this->fatto('La casella risponde. I nuovi messaggi arrivano ogni dieci minuti fra quelli da protocollare.');
    }

    // --- Permesso Protocollo

    private const RUOLI = ['docente'];

    public function persone(Request $request)
    {
        $gia = Incarico::attivi()->with('user')->where('tipo', 'protocollo')->get()->sortBy('user.nominativo');
        $q = trim((string) $request->query('q'));

        return view('protocollo.impostazioni.persone', [
            'incaricati' => $gia, 'q' => $q, 'diritto' => User::where('attivo', true)->whereIn('ruolo', ['dirigente', 'vicedirigente', 'segreteria'])->orderBy('ruolo')->orderBy('cognome')->get(),
            'persone' => User::where('attivo', true)->whereIn('ruolo', self::RUOLI)->whereNotIn('id', $gia->pluck('user_id'))
                ->when($q !== '', function ($x) use ($q) {
                    foreach (array_filter(explode(' ', $q)) as $p) {
                        $x->where(fn ($w) => $w->where('cognome', 'like', "%$p%")->orWhere('nome', 'like', "%$p%"));
                    }
                })->orderBy('cognome')->orderBy('nome')->get(),
        ]);
    }

    public function daiPermesso(Request $request)
    {
        abort_unless(anno_corrente(), 422, 'Definire prima l\'anno scolastico corrente.');
        $ids = $request->validate(['persone' => 'required|array|max:100', 'persone.*' => 'integer'], ['persone.required' => 'Scegli almeno una persona.'])['persone'];
        $utenti = User::where('attivo', true)->whereIn('ruolo', self::RUOLI)->whereIn('id', $ids)->whereNotIn('id', Incarico::attivi()->where('tipo', 'protocollo')->pluck('user_id'))->get();
        foreach ($utenti as $x) {
            Incarico::create(['anno_scolastico_id' => anno_corrente()->id, 'tipo' => 'protocollo', 'user_id' => $x->id, 'dal' => today(), 'autore_id' => $request->user()->id]);
        }

        return $this->fatto($utenti->count() === 1 ? $utenti[0]->nominativo.' ora lavora al protocollo.' : $utenti->count().' persone ora lavorano al protocollo.');
    }

    public function togliPermesso(Incarico $incarico)
    {
        abort_unless($incarico->tipo === 'protocollo', 404);
        // Resta traccia di chi ha avuto il permesso; se è di oggi si annulla del tutto.
        $incarico->dal >= today() ? $incarico->delete() : $incarico->update(['al' => today()->subDay()]);

        return $this->fatto('Permesso tolto.');
    }
}
