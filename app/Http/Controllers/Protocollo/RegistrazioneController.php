<?php

namespace App\Http\Controllers\Protocollo;

use App\Http\Controllers\Controller;
use App\Models\LogAttivita;
use App\Models\Protocollo\Assegnazione;
use App\Models\Protocollo\Attesa;
use App\Models\Protocollo\Busta;
use App\Models\Protocollo\Corrispondente;
use App\Models\Protocollo\Documento;
use App\Models\Protocollo\Emergenza;
use App\Models\Protocollo\ModelloRegistrazione;
use App\Models\Protocollo\Raccomandata;
use App\Models\Protocollo\Registrazione;
use App\Models\Protocollo\Regola;
use App\Models\Protocollo\Voce;
use App\Models\User;
use App\Services\EsportaTabella;
use App\Services\Fascicoli;
use App\Services\Protocollo;
use App\Services\RegistroProtocollo;
use App\Services\Segnatura;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;

/** Protocollo: scrivania, registro, nuova registrazione e scheda. */
class RegistrazioneController extends Controller
{
    public const FILE = ['file', 'max:20480', 'mimes:pdf,doc,docx,odt,rtf,xls,xlsx,ods,ppt,pptx,odp,csv,txt,xml,jpg,jpeg,png,tif,tiff,zip,p7m,eml'];

    public function __construct(private Protocollo $protocollo) {}

    public static function uffici(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', impostazione('protocollo_uffici') ?: config('protocollo.uffici')))));
    }

    public function index(Request $request)
    {
        $u = $request->user();
        $gestisce = $u->gestisceProtocollo();

        return view('protocollo.index', [
            'gestisce' => $gestisce,
            'attese' => $gestisce ? Attesa::aperte()->latest('id')->paginate(25) : null,
            'mie' => Assegnazione::aperte()->with(['registrazione.soggetti', 'user', 'presaDa'])->where(fn ($q) => $q->where('user_id', $u->id)->when($gestisce, fn ($w) => $w->orWhereNull('user_id')))->latest('id')->limit(50)->get(),
            'tornate' => $gestisce ? Assegnazione::tornate()->with(['registrazione.soggetti', 'registrazione.assegnazioni', 'registrazione.origine', 'user'])->latest('id')->limit(30)->get() : collect(),
            'raccomandate' => $gestisce ? Raccomandata::senzaRicevuta()->with('registrazione')->orderBy('spedita_il')->limit(20)->get() : collect(),
            'emergenza' => $gestisce ? Emergenza::whereNull('al')->latest('dal')->first() : null,
            'gare' => $gestisce ? Busta::whereNull('aperta_il')->whereHas('registrazione', fn ($q) => $q->whereNull('annullata_il'))->selectRaw('gara, max(scade_il) as scade_il, count(*) as buste')->groupBy('gara')->get() : collect(),
            'scadenze' => $gestisce ? Registrazione::valide()->with(['soggetti', 'assegnazioni', 'origine'])->whereNotNull('rispondere_entro')->whereNull('risposta_il')->orderBy('rispondere_entro')->limit(20)->get() : collect(),
        ]);
    }

    private function elenco(Request $request)
    {
        $f = $request->validate(['q' => 'nullable|string|max:100', 'verso' => ['nullable', Rule::in(array_keys(config('protocollo.versi')))], 'anno' => 'nullable|integer|between:2000,2100', 'dal' => 'nullable|date', 'al' => 'nullable|date', 'voce' => 'nullable|integer', 'tipo' => ['nullable', Rule::in(array_keys(config('protocollo.tipi')))], 'stato' => 'nullable|in:annullate,riservate,senza_fascicolo,senza_voce']);

        return Registrazione::query()
            ->when($f['q'] ?? null, fn ($q, $t) => $q->cerca($t, $request->user()))
            ->when($f['verso'] ?? null, fn ($q, $v) => $q->where('verso', $v))->when($f['anno'] ?? null, fn ($q, $v) => $q->where('anno', $v))
            ->when($f['dal'] ?? null, fn ($q, $v) => $q->where('registrata_il', '>=', $v))->when($f['al'] ?? null, fn ($q, $v) => $q->where('registrata_il', '<=', "$v 23:59:59"))
            ->when($f['voce'] ?? null, fn ($q, $v) => $q->where('voce_id', $v))->when($f['tipo'] ?? null, fn ($q, $v) => $q->where('tipo', $v))
            ->when($f['stato'] ?? null, fn ($q, $v) => match ($v) {
                'annullate' => $q->whereNotNull('annullata_il'), 'riservate' => $q->where('riservata', true), 'senza_fascicolo' => $q->whereNull('annullata_il')->whereDoesntHave('fascicoli'), 'senza_voce' => $q->whereNull('annullata_il')->whereNull('voce_id'),
            });
    }

    public function registro(Request $request)
    {
        return view('protocollo.registro', [
            'righe' => $this->elenco($request)->with(['soggetti.user.docente', 'soggetti.user.genitore', 'soggetti.alunno', 'voce', 'assegnazioni', 'origine'])->withCount('documenti')->orderByDesc('anno')->orderByDesc('numero')->paginate(30)->withQueryString(),
            'anni' => Registrazione::distinct()->orderByDesc('anno')->pluck('anno', 'anno')->all(), 'voci' => Voce::scelte(),
            'filtri' => collect($request->only(['anno', 'dal', 'al', 'voce', 'tipo', 'stato']))->filter()->isNotEmpty(),
        ]);
    }

    public function esporta(Request $request, string $formato, RegistroProtocollo $registro, EsportaTabella $esporta)
    {
        $u = $request->user();
        LogAttivita::scrivi('esportazione', null, ['cosa' => 'registro di protocollo', 'formato' => $formato]);
        if ($formato === 'pdf') {
            $pdf = $registro->elenco($this->elenco($request), $u, 'Estratto del '.now()->format('d/m/Y H:i').', per consultazione');

            return response()->streamDownload(fn () => print ($pdf), 'registro-protocollo-'.now()->format('Ymd').'.pdf', ['Content-Type' => 'application/pdf']);
        }
        $righe = $this->elenco($request)->with(['soggetti', 'voce', 'assegnazioni', 'origine', 'fascicoli', 'documenti'])->orderBy('anno')->orderBy('numero')->lazy(300)->map(function (Registrazione $r) use ($u) {
            $v = $r->vede($u);

            return [$r->numero_completo, $r->registrata_il->format('d/m/Y H:i'), config('protocollo.versi')[$r->verso], $v ? $r->soggetti->pluck('nome')->join('; ') : 'Riservato', $v ? $r->oggetto : 'Riservato', $r->voce?->codice, $v ? $r->fascicoli->pluck('codice')->join('; ') : '', $r->mittente_protocollo, $r->documenti->count(), $r->annullata_il ? 'Annullato' : ''];
        });

        return $esporta->risposta($formato, 'Registro di protocollo', ['Numero', 'Data e ora', 'Tipo', 'Corrispondenti', 'Oggetto', 'Titolario', 'Fascicoli', 'Protocollo del mittente', 'File', 'Stato'], $righe);
    }

    public function nuovo(Request $request)
    {
        $u = $request->user();
        $attesa = $request->integer('attesa') ? Attesa::aperte()->findOrFail($request->integer('attesa')) : null;
        $risposta = $request->integer('risposta') ? Registrazione::with('soggetti')->findOrFail($request->integer('risposta')) : null;
        $modello = $request->integer('modello') ? ModelloRegistrazione::findOrFail($request->integer('modello')) : null;
        $this->consenti((! $attesa || $attesa->vede($u)) && (! $risposta || $risposta->vede($u)));
        $regola = $attesa?->origine_type ? Regola::per($attesa->tipo) : null;
        $prima = $attesa ? ($attesa->dati ?? []) : [];

        return view('protocollo.nuovo', [
            'attesa' => $attesa, 'risposta' => $risposta, 'dati' => $prima, 'regola' => $regola, 'modelli' => ModelloRegistrazione::orderBy('nome')->pluck('nome', 'id'),
            'iniziali' => match (true) {
                $attesa !== null => ['verso' => $attesa->verso, 'oggetto' => $attesa->oggetto, 'corrispondente' => $prima['corrispondenti'][0]['nome'] ?? null, 'recapito' => $prima['corrispondenti'][0]['recapito'] ?? null, 'mezzo' => $prima['mezzo'] ?? null, 'voce_id' => $regola?->voce_id, 'arrivata_il' => isset($prima['arrivata_il']) ? substr($prima['arrivata_il'], 0, 10) : null, 'riservata' => $attesa->riservata],
                $risposta !== null => ['verso' => 'uscita', 'oggetto' => 'Risposta: '.$risposta->oggetto, 'corrispondente' => $risposta->controparte, 'voce_id' => $risposta->voce_id, 'riservata' => $risposta->riservata],
                default => $modello?->dati ?? ['verso' => 'entrata'],
            },
            'voci' => Voce::scelte(), 'rubrica' => Corrispondente::where('attivo', true)->orderBy('nome')->limit(1000)->pluck('nome'), 'gruppi' => Corrispondente::where('attivo', true)->whereNotNull('gruppo')->distinct()->orderBy('gruppo')->pluck('gruppo', 'gruppo')->all(),
            'persone' => self::persone(), 'uffici' => self::uffici(), 'emergenze' => Emergenza::where('dal', '>=', now()->subMonths(3))->latest('dal')->get(),
        ]);
    }

    public static function persone(): array
    {
        return User::where('attivo', true)->whereNotIn('ruolo', ['studente', 'genitore', 'ata'])->orderBy('cognome')->orderBy('nome')->get()->mapWithKeys(fn ($u) => [$u->id => $u->nominativo.' ('.mb_strtolower($u->ruolo->etichetta()).')'])->all();
    }

    public function store(Request $request)
    {
        $u = $request->user();
        $attesa = $request->integer('attesa') ? Attesa::aperte()->findOrFail($request->integer('attesa')) : null;
        $this->consenti(! $attesa || $attesa->vede($u));
        $registro = (bool) $attesa?->origine_type;
        $d = $request->validate([
            'verso' => ['required', Rule::in(array_keys(config('protocollo.versi')))], 'oggetto' => 'required|string|min:3|max:1000',
            'corrispondente' => $registro ? 'exclude' : 'required_unless:verso,interno|nullable|string|max:200', 'soggetto' => ['nullable', Rule::in(array_keys(config('protocollo.soggetti')))], 'recapito' => 'nullable|string|max:300',
            'altri' => 'nullable|string|max:20000', 'conoscenza' => 'nullable|string|max:20000', 'gruppi' => 'nullable|array', 'gruppi.*' => 'string|max:100', 'in_rubrica' => 'nullable|boolean',
            'voce_id' => ['nullable', Rule::exists('protocollo_voci', 'id')->where(fn ($q) => $q->where('livello', '>', 1))], 'fascicoli' => 'nullable|array|max:20', 'fascicoli.*' => 'string|max:20',
            'documenti' => 'nullable|array|max:20', 'documenti.*' => self::FILE, 'riservata' => 'nullable|boolean', 'riservata_fino' => 'nullable|date|after:today',
            'mezzo' => ['nullable', Rule::in(array_keys(config('protocollo.mezzi')))], 'tipo_documento' => 'nullable|string|max:100', 'mittente_protocollo' => 'nullable|string|max:100', 'mittente_data' => 'nullable|date|before_or_equal:today', 'arrivata_il' => 'nullable|date|before_or_equal:now',
            'differimento' => 'nullable|string|max:500', 'collocazione' => 'nullable|string|max:200', 'conservazione' => ['nullable', Rule::in(array_keys(config('protocollo.conservazione')))], 'rispondere_entro' => 'nullable|date|after_or_equal:today',
            'persone' => 'nullable|array|max:50', 'persone.*' => 'integer', 'uffici' => 'nullable|array', 'uffici.*' => Rule::in(self::uffici()), 'nota' => 'nullable|string|max:500', 'risposta' => 'nullable|exists:protocollo_registrazioni,id',
            'emergenza_id' => 'nullable|exists:protocollo_emergenze,id', 'emergenza_numero' => ['nullable', 'required_with:emergenza_id', 'integer', 'min:1', Rule::unique('protocollo_registrazioni')->where('emergenza_id', $request->input('emergenza_id'))], 'emergenza_il' => 'nullable|required_with:emergenza_id|date|before_or_equal:now',
            'salva_modello' => 'nullable|string|max:120', 'gara' => 'nullable|string|min:3|max:200', 'gara_scade' => 'nullable|required_with:gara|date',
        ], ['corrispondente.required_unless' => 'Scrivi chi lo manda, oppure a chi va.', 'emergenza_numero.unique' => 'Questo numero di emergenza è già stato riportato.', 'documenti.*.mimes' => 'Il formato del file non è fra quelli ammessi.'], ['verso' => 'tipo', 'documenti.*' => 'file', 'gara_scade' => 'termine delle offerte']);
        $this->ritardo($d, $attesa);

        $o = array_filter(Arr::only($d, ['riservata_fino', 'mezzo', 'tipo_documento', 'mittente_protocollo', 'mittente_data', 'arrivata_il', 'differimento', 'collocazione', 'conservazione', 'rispondere_entro', 'persone', 'uffici', 'nota', 'emergenza_id', 'emergenza_numero', 'emergenza_il']), fn ($v) => $v !== null && $v !== '');
        $o += ['voce' => $d['voce_id'] ?? null, 'riservata' => $request->boolean('riservata') || (bool) ($attesa?->riservata)];
        if (! $registro) {
            $o['corrispondenti'] = $this->corrispondenti($d);
        }
        if (! empty($d['gara']) && $d['verso'] === 'entrata' && ! $registro) {
            $o['busta'] = ['gara' => trim($d['gara']), 'scade_il' => $d['gara_scade']];
        }
        if (! empty($d['risposta'])) {
            $prima = Registrazione::findOrFail($d['risposta']);
            $this->consenti($prima->vede($u));
            $o['risposta_a'] = $prima;
        }
        // Nel modulo c'è solo il giorno: se non è cambiato resta anche l'ora di arrivo del messaggio.
        if (isset($o['arrivata_il']) && str_starts_with((string) ($attesa?->dati['arrivata_il'] ?? ''), $o['arrivata_il'])) {
            unset($o['arrivata_il']);
        }
        // Per i documenti del registro il fascicolo scelto si aggiunge a quello previsto.
        $altri = $this->fascicoli($d['fascicoli'] ?? [], $u);
        try {
            $r = $attesa ? $this->protocollo->protocolla($attesa, ['verso' => $registro ? $attesa->verso : $d['verso'], 'oggetto' => $d['oggetto'], 'documenti' => $request->file('documenti', [])] + $o) : $this->protocollo->registra($d['verso'], $d['oggetto'], $request->file('documenti', []), $o);
            foreach ($altri as $f) {
                app(Fascicoli::class)->inserisci($f, $r, $u);
            }
        } catch (InvalidArgumentException|RuntimeException $e) {
            throw ValidationException::withMessages(['oggetto' => $e->getMessage()]);
        }
        if ($request->boolean('in_rubrica') && ! empty($d['corrispondente'])) {
            Corrispondente::firstOrCreate(['nome' => $d['corrispondente']], ['tipo' => $d['soggetto'] ?? 'ente', ($d['mezzo'] ?? '') === 'pec' ? 'pec' : 'email' => filter_var($d['recapito'] ?? '', FILTER_VALIDATE_EMAIL) ?: null]);
        }
        if (! empty($d['salva_modello'])) {
            ModelloRegistrazione::updateOrCreate(['nome' => $d['salva_modello']], ['dati' => array_filter(Arr::only($d, ['verso', 'oggetto', 'corrispondente', 'soggetto', 'recapito', 'voce_id', 'mezzo', 'tipo_documento', 'conservazione']))]);
        }

        return $request->boolean('rispondi') ? redirect()->to(route('protocollo.posta.show', $r).'#rispondi')->with('ok', "Protocollo n. {$r->numero_completo} registrato. Ora puoi rispondere.") : $this->fatto("Protocollo n. {$r->numero_completo} registrato.", 'protocollo.show', $r);
    }

    /** Un documento registrato oltre i giorni previsti deve dire perché. */
    private function ritardo(array $d, ?Attesa $attesa): void
    {
        if ($d['verso'] !== 'entrata' || $attesa?->origine_type || ! empty($d['differimento']) || ! empty($d['emergenza_id'])) {
            return;
        }
        $arrivo = ! empty($d['arrivata_il']) ? Carbon::parse($d['arrivata_il']) : ($attesa ? Carbon::parse($attesa->dati['arrivata_il'] ?? $attesa->created_at) : null);
        if (Protocollo::ritardo($arrivo)) {
            throw ValidationException::withMessages(['differimento' => 'Il documento è arrivato il '.$arrivo->format('d/m/Y').', oltre i '.impostazione('protocollo_giorni', '3').' giorni lavorativi previsti: scrivi il motivo del ritardo.']);
        }
    }

    private function corrispondenti(array $d): array
    {
        $principale = $d['verso'] === 'uscita' ? 'destinatario' : 'mittente';
        $righe = fn (?string $t) => array_filter(array_map('trim', explode("\n", (string) $t)));
        $nomi = [];
        if (! empty($d['corrispondente'])) {
            $nomi[] = [$principale, $d['corrispondente'], $d['soggetto'] ?? null, $d['recapito'] ?? null];
        }
        foreach ($righe($d['altri'] ?? null) as $n) {
            $nomi[] = [$d['verso'] === 'entrata' ? 'mittente' : 'destinatario', $n, null, null];
        }
        foreach ($righe($d['conoscenza'] ?? null) as $n) {
            $nomi[] = ['conoscenza', $n, null, null];
        }
        if (! empty($d['gruppi']) && $d['verso'] !== 'entrata') {
            foreach (Corrispondente::where('attivo', true)->whereIn('gruppo', $d['gruppi'])->orderBy('nome')->pluck('nome') as $n) {
                $nomi[] = ['destinatario', $n, null, null];
            }
        }
        $noti = Corrispondente::whereIn('nome', array_column($nomi, 1))->get()->keyBy(fn ($c) => mb_strtolower($c->nome));

        return collect($nomi)->unique(fn ($x) => $x[0].'|'.mb_strtolower($x[1]))->map(function ($x) use ($noti) {
            $c = $noti->get(mb_strtolower($x[1]));

            return ['ruolo' => $x[0], 'nome' => $x[1], 'tipo' => $x[2] ?? $c?->tipo ?? 'ente', 'recapito' => $x[3] ?? $c?->pec ?? $c?->email ?? $c?->indirizzo, 'codice' => $c?->codice];
        })->values()->all();
    }

    /** Valori della ricerca: f:id fascicolo, s:id studente, p:id persona della scuola. */
    private function fascicoli(array $scelti, User $u): array
    {
        return array_values(array_filter(array_map(fn ($x) => ArchivioController::daScelta($x, $u), $scelti)));
    }

    public function show(Request $request, Registrazione $registrazione)
    {
        $u = $request->user();
        $r = $registrazione->load(['soggetti', 'documenti.copiaFirma.firme.firmatario', 'documenti.verifica', 'documenti.marche', 'pubblicazioni', 'voce', 'assegnazioni.user', 'assegnazioni.presaDa', 'fascicoli', 'collegate.soggetti', 'collegateDa.soggetti', 'variazioni', 'origine', 'emergenza', 'busta', 'raccomandate.documento']);
        $this->consenti($r->vede($u));
        if ($r->eRiservata()) {
            LogAttivita::scrivi('lettura', $r, ['numero' => $r->numero_completo]);
        }

        return view('protocollo.show', [
            'r' => $r, 'apre' => $r->apre($u), 'gestisce' => $u->gestisceProtocollo(), 'voci' => $u->gestisceProtocollo() ? Voce::scelte($r->voce_id) : [], 'persone' => $u->gestisceProtocollo() || $r->assegnataA($u) ? self::persone() : [], 'uffici' => self::uffici(),
            'interoperabile' => app(Segnatura::class)->interoperabile(), 'altre' => $r->legami()->filter->vede($u),
        ]);
    }

    /** Classificazione, conservazione, riservatezza e scadenza: tutto il resto non cambia. */
    public function varia(Request $request, Registrazione $registrazione)
    {
        $this->modificabile($request, $registrazione);
        $d = $request->validate(['voce_id' => ['nullable', Rule::exists('protocollo_voci', 'id')->where(fn ($q) => $q->where('livello', '>', 1))], 'conservazione' => ['nullable', 'integer', 'between:1,9999'], 'riservata' => 'nullable|boolean', 'riservata_fino' => 'nullable|date', 'rispondere_entro' => 'nullable|date', 'collocazione' => 'nullable|string|max:200']);
        $riservata = $request->boolean('riservata');
        if ($registrazione->riservata && ! $riservata) {
            $this->consenti($request->user()->dirigenza() && ! config("protocollo.tipi.{$registrazione->tipo}.sempre_riservata"));
        }
        $this->protocollo->varia($registrazione, ['voce_id' => isset($d['voce_id']) ? (int) $d['voce_id'] : null, 'conservazione' => isset($d['conservazione']) ? (int) $d['conservazione'] : null, 'riservata' => $riservata, 'riservata_fino' => $riservata ? ($d['riservata_fino'] ?? null) : null, 'rispondere_entro' => $d['rispondere_entro'] ?? null, 'collocazione' => $d['collocazione'] ?? null]);

        return $this->fatto('Dati aggiornati: la variazione resta nella storia.');
    }

    private function modificabile(Request $request, Registrazione $r): void
    {
        $this->consenti($r->vede($request->user()));
        abort_if($r->annullata_il, 422, 'Un protocollo annullato non si modifica.');
    }

    public function annulla(Request $request, Registrazione $registrazione)
    {
        $this->modificabile($request, $registrazione);
        $this->consenti($request->user()->gestione());
        $d = $request->validate(['motivo' => 'required|string|min:5|max:500', 'provvedimento' => 'required|string|min:3|max:300'], [], ['provvedimento' => 'autorizzazione']);
        $this->protocollo->annulla($registrazione, $d['motivo'], $d['provvedimento']);

        return $this->fatto("Protocollo n. {$registrazione->numero_completo} annullato: resta nel registro con il motivo.");
    }

    public function annota(Request $request, Registrazione $registrazione)
    {
        $this->modificabile($request, $registrazione);
        $this->protocollo->annota($registrazione, 'annotazione', null, $request->validate(['testo' => 'required|string|max:1000'])['testo']);

        return $this->fatto('Annotazione aggiunta.');
    }

    public function assegna(Request $request, Registrazione $registrazione)
    {
        $this->modificabile($request, $registrazione);
        $d = $request->validate(['persone' => 'nullable|array|max:50|required_without:uffici', 'persone.*' => 'integer', 'uffici' => 'nullable|array', 'uffici.*' => Rule::in(self::uffici()), 'per' => ['required', Rule::in(array_keys(Assegnazione::PER))], 'nota' => 'nullable|string|max:500'], ['persone.required_without' => 'Scegli una persona o un ufficio.']);
        $this->protocollo->assegna($registrazione, $d['persone'] ?? [], $d['uffici'] ?? [], $d['per'], $d['nota'] ?? null);

        return $this->fatto('Documento assegnato.');
    }

    public function assegnazione(Request $request, Assegnazione $assegnazione, string $azione)
    {
        $u = $request->user();
        $r = $assegnazione->registrazione;
        $this->consenti($azione === 'togli' ? $u->gestisceProtocollo() && $r->vede($u) : $assegnazione->riguarda($u));
        abort_if($assegnazione->conclusa_il || $assegnazione->tolta_il, 422, 'L\'assegnazione è già chiusa.');
        if ($azione === 'rifiuta') {
            $this->protocollo->rifiuta($assegnazione, $request->validate(['motivo' => 'required|string|min:3|max:500'])['motivo'], $u);

            return $this->fatto('Documento restituito al protocollo.', 'protocollo.index');
        }
        if ($azione === 'riassegna') {
            // Un documento riservato torna al protocollo: chi lo riceve non decide chi altro può leggerlo.
            abort_if($r->eRiservata() && ! $u->dirigenza(), 422, 'Il documento è riservato: restituiscilo al protocollo.');
            $d = $request->validate(['persona' => ['nullable', 'required_without:ufficio', 'prohibits:ufficio', Rule::in(array_keys(Arr::except(self::persone(), [$u->id])))], 'ufficio' => ['nullable', Rule::in(self::uffici())], 'motivo' => 'required|string|min:3|max:400'], ['persona.required_without' => 'Scegli una persona o un ufficio.', 'persona.prohibits' => 'Scegli una persona oppure un ufficio, non tutti e due.']);
            $this->protocollo->riassegna($assegnazione, isset($d['persona']) ? (int) $d['persona'] : null, $d['ufficio'] ?? null, $d['motivo'], $u);

            return $this->fatto('Documento passato: la storia dice da chi e perché.', 'protocollo.index');
        }
        DB::transaction(function () use ($azione, $assegnazione, $u, $r) {
            $assegnazione->update(match ($azione) {
                'prendi' => ['presa_il' => now(), 'presa_da' => $u->id], 'concludi' => ['conclusa_il' => now(), 'presa_il' => $assegnazione->presa_il ?? now(), 'presa_da' => $assegnazione->presa_da ?? $u->id], 'togli' => ['tolta_il' => now()],
            });
            $this->protocollo->annota($r, ['prendi' => 'presa in carico', 'concludi' => 'lavorazione conclusa', 'togli' => 'assegnazione tolta'][$azione], null, $assegnazione->chi);
        });

        return $this->fatto(['prendi' => 'Documento preso in carico.', 'concludi' => 'Fatto: il documento esce dalle cose da fare.', 'togli' => 'Assegnazione tolta.'][$azione]);
    }

    public function aggiungi(Request $request, Registrazione $registrazione)
    {
        $this->modificabile($request, $registrazione);
        $d = $request->validate(['documento' => ['required', ...self::FILE], 'nota' => 'required|string|max:300']);
        $this->protocollo->aggiungi($registrazione, $d['documento'], $d['nota']);

        return $this->fatto('File aggiunto con la sua impronta.');
    }

    public function collega(Request $request, Registrazione $registrazione)
    {
        $this->modificabile($request, $registrazione);
        $d = $request->validate(['numero' => ['required', 'regex:#^\s*\d{1,7}\s*/\s*\d{4}\s*$#']], ['numero.regex' => 'Scrivi numero e anno, per esempio 15/2026.']);
        [$n, $anno] = array_map('intval', explode('/', $d['numero']));
        $altra = Registrazione::firstWhere(['anno' => $anno, 'numero' => $n]);
        if (! $altra || $altra->is($registrazione) || ! $altra->vede($request->user())) {
            throw ValidationException::withMessages(['numero' => 'Questo protocollo non si trova.']);
        }
        $this->protocollo->collega($registrazione, $altra);

        return $this->fatto('Protocolli collegati.');
    }

    public function documento(Request $request, Documento $documento, Segnatura $segnatura, string $copia = 'originale')
    {
        $r = $documento->registrazione;
        $this->consenti($r->apre($request->user()));
        try {
            $file = $copia === 'timbrato' ? $segnatura->timbra($documento) : $documento->contenuto();
        } catch (RuntimeException $e) {
            report($e);
            abort(500, $e->getMessage());
        }
        if ($file === null) {
            return back()->withErrors('Questo file non si può timbrare senza alterarlo: usa il foglio di segnatura insieme all\'originale.');
        }
        if ($r->eRiservata()) {
            LogAttivita::scrivi('lettura', $documento, ['numero' => $r->numero_completo]);
        }

        return $this->scarica($file, $copia === 'timbrato' ? "prot-{$r->progressivo}-{$r->anno}-".$documento->nome : $documento->nome);
    }

    /** Un messaggio protocollato si legge anche senza scaricarlo. */
    public function visualizza(Request $request, Documento $documento)
    {
        $r = $documento->registrazione;
        $this->consenti($r->apre($request->user()));
        abort_unless($documento->mime === 'message/rfc822', 404);
        if ($r->eRiservata()) {
            LogAttivita::scrivi('lettura', $documento, ['numero' => $r->numero_completo]);
        }

        return AttesaController::eml($documento->contenuto(), route('protocollo.documento', $documento), $r->mezzo !== 'email');
    }

    private function scarica(string $file, string $nome, string $tipo = 'application/octet-stream')
    {
        return response()->streamDownload(fn () => print ($file), $nome, ['Content-Type' => $tipo, 'Cache-Control' => 'no-store, private']);
    }

    public function ricevuta(Request $request, Registrazione $registrazione, Segnatura $segnatura)
    {
        $this->consenti($registrazione->vede($request->user()));

        return $this->scarica($segnatura->foglio($registrazione, true), "ricevuta-protocollo-{$registrazione->progressivo}-{$registrazione->anno}.pdf", 'application/pdf');
    }

    public function foglio(Request $request, Registrazione $registrazione, Segnatura $segnatura)
    {
        $this->consenti($registrazione->vede($request->user()));

        return $this->scarica($segnatura->foglio($registrazione), "segnatura-{$registrazione->progressivo}-{$registrazione->anno}.pdf", 'application/pdf');
    }

    public function xml(Request $request, Registrazione $registrazione, Segnatura $segnatura)
    {
        $this->consenti($registrazione->vede($request->user()));
        abort_unless($segnatura->interoperabile() && $registrazione->documenti()->exists(), 422, 'Servono un documento e i codici IPA e AOO, da scrivere nelle impostazioni del protocollo.');

        return $this->scarica($segnatura->xml($registrazione), 'segnatura.xml', 'application/xml');
    }
}
