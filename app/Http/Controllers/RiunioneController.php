<?php

namespace App\Http\Controllers;

use App\Models\Allegato;
use App\Models\Aula;
use App\Models\Classe;
use App\Models\Materia;
use App\Models\MessaggioRiunione;
use App\Models\Riunione;
use App\Models\Scrutinio;
use App\Models\TipoRiunione;
use App\Models\User;
use App\Models\VersioneTesto;
use App\Services\CopieProtocollate;
use App\Services\LibriDiTesto;
use App\Services\OccupazioneAule;
use App\Services\Riunioni;
use App\Services\SeduteScrutinio;
use App\Support\TestoFormattato;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DocumentoPdf;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Riunioni degli organi collegiali diverse dagli scrutini. */
class RiunioneController extends Controller
{
    public function __construct(private Riunioni $riunioni) {}

    private function crea(User $u): bool
    {
        return $u->gestisceRiunioni() || $u->classiCoordinate()->isNotEmpty();
    }

    public function index(Request $request)
    {
        $u = $request->user();
        $vista = $request->query('vista') === 'tutte' && $u->personale() ? 'tutte' : 'mie';
        $q = Riunione::with(['tipo', 'classe', 'aula', 'partecipanti'])->where('anno_scolastico_id', anno_corrente()?->id)
            ->when($vista === 'mie', fn ($q) => $q->where('stato', '!=', 'calendarizzata')->whereHas('partecipanti', fn ($p) => $p->where('user_id', $u->id)), fn ($q) => $q->visibiliA($u))
            ->when($request->query('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('titolo', 'like', "%$t%")->orWhereHas('punti', fn ($p) => $p->where('titolo', 'like', "%$t%"))))
            ->when($request->query('tipo'), fn ($q, $t) => $q->where('tipo_id', $t))->when($request->query('stato'), fn ($q, $s) => $q->where('stato', $s))->when($request->query('classe'), fn ($q, $c) => $q->where('classe_id', $c))
            ->when($request->date('dal'), fn ($q, $d) => $q->where('data', '>=', $d->format('Y-m-d')))->when($request->date('al'), fn ($q, $d) => $q->where('data', '<=', $d->format('Y-m-d')));

        return view('riunioni.index', [
            'riunioni' => $q->orderByRaw('data < ?', [today()->format('Y-m-d')])->orderByRaw('case when data >= ? then data end', [today()->format('Y-m-d')])->orderByDesc('data')->orderBy('inizio')->paginate(25)->withQueryString(),
            'vista' => $vista, 'crea' => $this->crea($u), 'messaggi' => MessaggioRiunione::orderBy('nome')->get(), 'daFirmare' => Riunione::daFirmare($u)->count(), 'tipi' => TipoRiunione::orderBy('nome')->pluck('nome', 'id'), 'classi' => $u->personale() ? Classe::correnti()->get()->pluck('nome', 'id') : collect(),
        ]);
    }

    // --- Creazione, singola o in serie

    public function create(Request $request)
    {
        $this->consenti($this->crea($request->user()));

        return view('riunioni.form', $this->opzioni($request->user()));
    }

    private function opzioni(User $u): array
    {
        $gestione = $u->gestisceRiunioni();

        return [
            'tipi' => TipoRiunione::where('attivo', true)->when(! $gestione, fn ($q) => $q->where('ambito', 'classe')->where('scrutinio', false))->orderByDesc('di_sistema')->orderBy('id')->get(),
            'classi' => ($gestione ? Classe::correnti()->get() : $u->classiCoordinate())->pluck('nome', 'id'), 'materie' => Materia::orderBy('nome')->pluck('nome', 'id'),
            'aule' => Aula::where('attiva', true)->orderBy('nome')->pluck('nome', 'id'), 'personale' => $this->personale(), 'periodi' => anno_corrente()?->periodi->pluck('nome', 'id') ?? collect(),
        ];
    }

    private function personale()
    {
        return User::whereIn('ruolo', ['dirigente', 'vicedirigente', 'segreteria', 'docente'])->where('attivo', true)->orderBy('cognome')->orderBy('nome')->get()->mapWithKeys(fn ($u) => [$u->id => $u->nominativo.($u->ruolo->value === 'docente' ? '' : ' ('.$u->ruolo->etichetta().')')]);
    }

    public function store(Request $request, OccupazioneAule $occupazione)
    {
        $this->consenti($this->crea($request->user()));
        abort_unless(anno_corrente(), 422, 'Definire l\'anno scolastico corrente.');
        $o = $this->opzioni($request->user());
        $dati = $request->validate([
            'tipo_id' => ['required', Rule::in($o['tipi']->pluck('id'))], 'titolo' => 'nullable|string|max:120', 'classi' => 'nullable|array', 'classi.*' => Rule::in($o['classi']->keys()), 'materie' => 'nullable|array', 'materie.*' => 'exists:materie,id',
            'data' => 'required|date', 'inizio' => 'required|date_format:H:i', 'durata' => 'required|integer|between:10,600', 'pausa' => 'nullable|integer|between:0,120', 'ripeti' => 'nullable|integer|between:1,20', 'ogni' => 'nullable|integer|between:1,12',
            'aula_id' => 'nullable|exists:aule,id', 'luogo' => 'nullable|string|max:120', 'collegamento' => 'nullable|url:https,http|max:300', 'odg' => 'nullable|string|max:5000', 'invitati' => 'nullable|array', 'invitati.*' => Rule::in($o['personale']->keys()),
            'periodo_id' => ['nullable', Rule::in($o['periodi']->keys())], 'allegati' => 'nullable|array|max:10', 'allegati.*' => self::REGOLE_FILE,
        ]);
        $tipo = $o['tipi']->firstWhere('id', (int) $dati['tipo_id']);
        if ($tipo->scrutinio && empty($dati['periodo_id'])) {
            throw ValidationException::withMessages(['periodo_id' => 'Scegli il periodo dello scrutinio.']);
        }
        $soggetti = match ($tipo->ambito) {
            'classe' => Classe::whereIn('id', $dati['classi'] ?? [])->orderBy('anno')->orderBy('sezione')->get()->all(), 'materia' => Materia::whereIn('id', $dati['materie'] ?? [])->orderBy('nome')->get()->all(), default => [null]
        };
        if (! $soggetti) {
            throw ValidationException::withMessages([$tipo->ambito === 'classe' ? 'classi' : 'materie' => $tipo->ambito === 'classe' ? 'Scegli almeno una classe.' : 'Scegli almeno una materia.']);
        }
        $righe = array_filter(array_map('trim', explode("\n", $dati['odg'] ?? '')));
        $create = DB::transaction(function () use ($dati, $tipo, $soggetti, $righe, $request, $occupazione) {
            $create = [];
            for ($n = 0; $n < ($dati['ripeti'] ?? 1); $n++) {
                $quando = Carbon::parse($dati['data'].' '.$dati['inizio'])->addWeeks($n * ($dati['ogni'] ?? 1));
                foreach ($soggetti as $s) {
                    $fine = $quando->copy()->addMinutes((int) $dati['durata']);
                    if (! $fine->isSameDay($quando)) {
                        throw ValidationException::withMessages(['durata' => 'Le riunioni in sequenza finiscono dopo la mezzanotte: riduci la durata o le classi.']);
                    }
                    if ($e = $occupazione->conflitto($dati['aula_id'] ?? null, $quando, $quando->format('H:i'), $fine->format('H:i'))) {
                        throw ValidationException::withMessages(['aula_id' => $e]);
                    }
                    $r = Riunione::create(['anno_scolastico_id' => anno_corrente()->id, 'tipo_id' => $tipo->id, 'titolo' => ($dati['titolo'] ?? $tipo->nome).($s ? ' - '.$s->nome : ''),
                        'classe_id' => $s instanceof Classe ? $s->id : null, 'materia_id' => $s instanceof Materia ? $s->id : null, 'data' => $quando, 'inizio' => $quando->format('H:i'), 'fine' => $fine->format('H:i'),
                        'firma' => $tipo->firma, 'firmatari' => $tipo->firmatari, 'autore_id' => $request->user()->id, 'avvisa_dirigente' => $request->boolean('avvisa_dirigente'), 'periodo_id' => $tipo->scrutinio ? $dati['periodo_id'] : null, 'integrativo' => $tipo->scrutinio && $request->boolean('integrativo')] + array_intersect_key($dati, array_flip(['aula_id', 'luogo', 'collegamento'])));
                    foreach (array_values($righe) as $i => $t) {
                        $r->punti()->create(['ordine' => $i + 1, 'titolo' => mb_substr($t, 0, 300)]);
                    }
                    $this->riunioni->componi($r, $dati['invitati'] ?? []);
                    $this->allega($request, $r);
                    $create[] = $r;
                    if (count($soggetti) > 1) {
                        $quando = $fine->addMinutes((int) ($dati['pausa'] ?? 0));
                    }
                }
            }

            return $create;
        });

        return count($create) === 1 ? $this->fatto('Riunione in calendario: controlla i convocati e invia la convocazione.', 'riunioni.show', $create[0])
            : $this->fatto(count($create).' riunioni in calendario: ora puoi convocarle insieme.', 'riunioni.index', ['vista' => 'tutte', 'stato' => 'calendarizzata']);
    }

    public function show(Request $request, Riunione $riunione)
    {
        $u = $request->user();
        $riunione->load(['tipo', 'classe', 'materia', 'aula', 'partecipanti.user', 'punti', 'votazioni.opzioni', 'votazioni.punto', 'delibere.punto', 'delibere.protocolli', 'allegati', 'annoScolastico']);
        $this->consenti($riunione->vede($u));
        $io = $riunione->partecipazione($u);
        if ($io && ! $io->letta_il && $riunione->convocata_il) {
            $io->update(['letta_il' => now()]);
        }
        $organizza = $riunione->organizza($u);

        return view('riunioni.show', [
            'r' => $riunione, 'scrutinio' => $riunione->scrutinio(), 'libri' => $u->personale() ? app(LibriDiTesto::class)->elenchi($riunione) : collect(), 'messaggi' => $organizza && $riunione->modificabile() ? MessaggioRiunione::orderBy('nome')->get() : collect(), 'io' => $io, 'organizza' => $organizza, 'conduce' => $riunione->conduce($u), 'vedeVerbale' => $riunione->vedeVerbale($u),
            'occupati' => $organizza && $riunione->modificabile() ? $this->riunioni->occupati($riunione) : [],
            'sovrapposizioni' => $organizza && $riunione->modificabile() ? $this->riunioni->sovrapposizioni($riunione) : collect(),
            'proposta' => $organizza && $riunione->modificabile() ? ($riunione->convocazione ?? $this->riunioni->convocazione($riunione)) : null,
            'aule' => $organizza ? Aula::where('attiva', true)->orderBy('nome')->pluck('nome', 'id') : collect(), 'personale' => $organizza ? $this->personale() : collect(),
            'versioni' => $riunione->conduce($u) && $riunione->stato === 'in_corso' ? $riunione->versioni()->with('autore')->limit(10)->get() : collect(),
        ]);
    }

    private function organizzabile(Request $request, Riunione $r): void
    {
        $this->consenti($r->organizza($request->user()));
        abort_unless($r->modificabile(), 422, 'La riunione è già iniziata o conclusa.');
    }

    public function update(Request $request, Riunione $riunione, OccupazioneAule $occupazione)
    {
        $this->organizzabile($request, $riunione);
        $dati = $request->validate(['titolo' => 'required|string|max:150', 'data' => 'required|date', 'inizio' => 'required|date_format:H:i', 'fine' => 'required|date_format:H:i|after:inizio', 'aula_id' => 'nullable|exists:aule,id', 'luogo' => 'nullable|string|max:120',
            'collegamento' => 'nullable|url:https,http|max:300', 'firma' => ['required', Rule::in(array_keys(Riunione::FIRME))], 'firmatari' => ['required', Rule::in(array_keys(Riunione::FIRMATARI))]]);
        if ($e = $occupazione->conflitto($dati['aula_id'] ?? null, $dati['data'], $dati['inizio'], $dati['fine'], $riunione)) {
            throw ValidationException::withMessages(['aula_id' => $e]);
        }
        $riunione->update($dati);
        $this->sedute()->allinea($riunione);

        return $this->fatto($riunione->stato === 'convocata' ? 'Dati aggiornati. I convocati lo sapranno quando invii di nuovo la convocazione.' : 'Dati aggiornati.');
    }

    public function partecipanti(Request $request, Riunione $riunione)
    {
        $this->consenti($riunione->organizza($request->user()));
        abort_if(in_array($riunione->stato, ['in_firma', 'terminata', 'annullata'], true), 422, 'I partecipanti non si possono più modificare.');
        $dati = $request->validate(['ruoli' => 'nullable|array', 'ruoli.*' => [Rule::in(array_keys(Riunione::RUOLI))], 'vota' => 'nullable|array', 'firme' => 'nullable|array', 'firme.*' => ['nullable', Rule::in(array_keys(Riunione::FIRME))], 'togli' => 'nullable|array', 'nuovi' => 'nullable|array', 'nuovi.*' => 'exists:users,id', 'username' => 'nullable|string|max:100', 'esterno' => 'nullable|string|max:120', 'ruolo' => ['nullable', Rule::in(array_keys(Riunione::RUOLI))]]);
        $ruolo = $dati['ruolo'] ?? 'membro';
        $utenti = User::whereIn('id', array_intersect($dati['nuovi'] ?? [], $this->personale()->keys()->all()))->get();
        if ($dati['username'] ?? null) {
            // Rappresentanti di genitori e studenti: si indicano con il nome utente, senza mostrare l'elenco delle famiglie.
            $utenti->push(User::where('username', $dati['username'])->where('attivo', true)->first() ?? throw ValidationException::withMessages(['username' => 'Nome utente non trovato.']));
        }
        DB::transaction(function () use ($riunione, $dati, $ruolo, $utenti) {
            foreach ($riunione->partecipanti()->get() as $p) {
                if (isset($dati['togli'][$p->id])) {
                    $p->delete();
                } elseif (isset($dati['ruoli'][$p->id])) {
                    $p->update(['ruolo' => $dati['ruoli'][$p->id], 'vota' => isset($dati['vota'][$p->id]), 'firma_prevista' => $dati['firme'][$p->id] ?? null]);
                }
            }
            foreach ($utenti as $u) {
                $this->riunioni->aggiungi($riunione, $u, $u->famiglia() && $ruolo === 'membro' ? 'rappresentante' : $ruolo);
            }
            if ($dati['esterno'] ?? null) {
                $riunione->partecipanti()->create(['nome' => $dati['esterno'], 'ruolo' => $ruolo === 'membro' ? 'esterno' : $ruolo, 'vota' => false]);
            }
        });
        foreach (['presidente', 'segretario'] as $unico) {
            if ($riunione->partecipanti()->where('ruolo', $unico)->count() > 1) {
                return back()->withErrors("C'è più di un $unico: lasciane uno solo.");
            }
        }

        $this->sedute()->allinea($riunione);

        return $this->fatto('Partecipanti aggiornati.');
    }

    public function odg(Request $request, Riunione $riunione)
    {
        $this->consenti($riunione->organizza($request->user()));
        abort_unless($riunione->modificabile() || $riunione->stato === 'in_corso', 422);
        $dati = $request->validate(['punti' => 'nullable|array', 'punti.*.titolo' => 'nullable|string|max:300', 'punti.*.ordine' => 'nullable|integer|between:1,99', 'nuovo' => 'nullable|string|max:300']);
        DB::transaction(function () use ($riunione, $dati) {
            foreach ($riunione->punti()->get() as $p) {
                if ($x = $dati['punti'][$p->id] ?? null) {
                    trim((string) $x['titolo']) === '' ? $p->delete() : $p->update(['titolo' => $x['titolo'], 'ordine' => $x['ordine'] ?? $p->ordine]);
                }
            }
            if ($dati['nuovo'] ?? null) {
                $riunione->punti()->create(['titolo' => $dati['nuovo'], 'ordine' => 1 + (int) $riunione->punti()->reorder()->max('ordine')]);
            }
        });

        return $this->fatto('Ordine del giorno aggiornato.');
    }

    private const MESSAGGIO = ['oggetto' => 'nullable|string|max:150', 'messaggio' => 'nullable|string|max:480'];

    public function convoca(Request $request, Riunione $riunione)
    {
        $this->organizzabile($request, $riunione);
        $dati = $request->validate(['convocazione' => ['required', 'string', 'max:100000', fn ($a, $v, $no) => TestoFormattato::vuoto($v) ? $no('Scrivi il testo della convocazione.') : null], 'azione' => 'required|in:bozza,invia,componi'] + self::MESSAGGIO);
        $riunione->update(['avvisa_dirigente' => $request->boolean('avvisa_dirigente')]);
        if ($dati['azione'] === 'componi') {
            $riunione->update(['convocazione' => $this->riunioni->convocazione($riunione)]);

            return $this->fatto('Testo ricomposto dal modello con i dati attuali.');
        }
        if ($dati['azione'] === 'bozza') {
            $riunione->update(['convocazione' => $dati['convocazione']]);

            return $this->fatto('Bozza della convocazione salvata.');
        }
        if ($riunione->partecipanti->isEmpty()) {
            return back()->withErrors('Aggiungi almeno un partecipante.');
        }
        $this->riunioni->convoca($riunione, $dati['convocazione'], [$dati['oggetto'] ?? null, $dati['messaggio'] ?? null]);

        return $this->fatto('Convocazione inviata a '.$this->riunioni->daAvvisare($riunione)->count().' partecipanti.');
    }

    public function convocaMolte(Request $request)
    {
        $dati = $request->validate(['riunioni' => 'required|array|max:100', 'riunioni.*' => 'integer', 'odg' => 'nullable|string|max:5000', 'allegati' => 'nullable|array|max:5', 'allegati.*' => self::REGOLE_FILE] + self::MESSAGGIO, ['riunioni.required' => 'Scegli almeno una riunione.']);
        $punti = array_values(array_filter(array_map('trim', explode("\n", $dati['odg'] ?? ''))));
        $n = 0;
        foreach (Riunione::with('partecipanti')->whereIn('id', $dati['riunioni'])->where('stato', 'calendarizzata')->get() as $r) {
            if ($r->organizza($request->user()) && $r->partecipanti->isNotEmpty()) {
                if ($punti) {
                    // Ordine del giorno comune a tutte le riunioni scelte.
                    $r->punti()->delete();
                    $r->punti()->createMany(array_map(fn ($t, $i) => ['ordine' => $i + 1, 'titolo' => mb_substr($t, 0, 300)], $punti, array_keys($punti)));
                    $r->convocazione = null;
                }
                // Senza spunta resta la scelta fatta per ogni riunione.
                $r->avvisa_dirigente = $r->avvisa_dirigente || $request->boolean('avvisa_dirigente');
                $this->allega($request, $r);
                $this->riunioni->convoca($r, null, [$dati['oggetto'] ?? null, $dati['messaggio'] ?? null]);
                $n++;
            }
        }

        return $this->fatto("$n riunioni convocate.");
    }

    public function annulla(Request $request, Riunione $riunione)
    {
        $this->organizzabile($request, $riunione);
        $convocata = $riunione->stato === 'convocata';
        $riunione->update(['stato' => 'annullata']);
        $this->sedute()->annulla($riunione);
        if ($convocata) {
            $this->riunioni->avvisa($riunione, 'riunione', "Riunione annullata: {$riunione->titolo}");
        }

        return $this->fatto('Riunione annullata: i convocati la vedono come annullata.');
    }

    public function destroy(Request $request, Riunione $riunione)
    {
        $this->consenti($riunione->organizza($request->user()));
        abort_unless($riunione->stato === 'calendarizzata', 422, 'Una riunione già convocata si annulla, non si elimina.');
        $this->eliminaAllegati($riunione);
        $riunione->delete();

        return $this->fatto('Riunione eliminata.', 'riunioni.index', ['vista' => 'tutte']);
    }

    // --- Svolgimento

    private function inCorso(Request $request, Riunione $r): void
    {
        $this->consenti($r->conduce($request->user()));
        abort_unless($r->stato === 'in_corso', 422, 'La riunione non è in corso.');
    }

    public function avvia(Request $request, Riunione $riunione)
    {
        $this->consenti($riunione->conduce($request->user()));
        abort_unless($riunione->stato === 'convocata', 422, 'Prima invia la convocazione.');
        if ($riunione->data > today()) {
            return back()->withErrors('La riunione si apre dal giorno stabilito.');
        }
        if ($dirige = $request->user()->dirigente()) {
            $this->riunioni->presiede($riunione, $request->user());
        }
        $riunione->update(['stato' => 'in_corso', 'aperta_alle' => $riunione->data->isToday() ? now()->format('H:i') : $riunione->inizio]);

        $this->sedute()->allinea($riunione);

        return $this->fatto($dirige ? 'Riunione aperta: la presiedi tu. Registra le presenze; i ruoli si cambiano da "Modifica i partecipanti".' : 'Riunione aperta: registra le presenze.');
    }

    public function appello(Request $request, Riunione $riunione)
    {
        $this->inCorso($request, $riunione);
        $dati = $request->validate(['presenze' => 'required|array', 'presenze.*.presenza' => ['nullable', Rule::in(array_keys(Riunione::PRESENZE))], 'presenze.*.entrata' => 'nullable|date_format:H:i', 'presenze.*.uscita' => 'nullable|date_format:H:i']);
        foreach ($riunione->partecipanti as $p) {
            $x = $dati['presenze'][$p->id] ?? null;
            // Chi si è collegato mentre si compilava l'appello resta presente.
            if ($x && ($x['presenza'] ?? null || ! $riunione->live_il || ! $p->presenza)) {
                $p->update(['presenza' => $x['presenza'] ?? null, 'entrata' => $x['entrata'] ?? null, 'uscita' => $x['uscita'] ?? null]);
            }
        }

        $this->sedute()->allinea($riunione);

        return $this->fatto('Presenze registrate.');
    }

    public function discussione(Request $request, Riunione $riunione)
    {
        $this->inCorso($request, $riunione);
        $dati = $request->validate(['testi' => 'nullable|array', 'testi.*' => 'nullable|string|max:100000']);
        foreach ($riunione->punti as $p) {
            if (array_key_exists($p->id, $dati['testi'] ?? [])) {
                $p->update(['testo' => $dati['testi'][$p->id]]);
            }
        }

        $this->sedute()->allinea($riunione);

        return $this->fatto('Discussione salvata.');
    }

    public function verbale(Request $request, Riunione $riunione)
    {
        $this->inCorso($request, $riunione);
        $dati = $request->validate(['azione' => 'required|in:componi,salva,chiudi,ripristina', 'verbale' => 'nullable|string|max:200000', 'chiusa_alle' => 'nullable|date_format:H:i', 'documenti_firma' => 'nullable|array', 'documenti_firma.*' => Rule::in(array_keys(Riunione::DOCUMENTI_FIRMA)), 'orientamento' => 'nullable|in:portrait,landscape', 'versione' => ['nullable', Rule::exists('versioni_testo', 'id')->where('documento_type', $riunione->getMorphClass())->where('documento_id', $riunione->id)]]);
        if ($dati['azione'] === 'ripristina') {
            abort_unless(isset($dati['versione']), 422);
            $riunione->update(['verbale' => VersioneTesto::find($dati['versione'])->testo]);

            return $this->fatto('Versione del verbale ripristinata.');
        }
        $riunione->update(['chiusa_alle' => $dati['chiusa_alle'] ?? $riunione->chiusa_alle] + ($request->boolean('opzioni') ? ['documenti_firma' => $dati['documenti_firma'] ?? [], 'stampa' => ['intestazione' => $request->boolean('intestazione'), 'numeri' => $request->boolean('numeri'), 'orientamento' => $dati['orientamento'] ?? 'portrait']] : []));
        $this->sedute()->allinea($riunione);
        if ($dati['azione'] === 'componi') {
            $riunione->update(['verbale' => $this->riunioni->verbale($riunione)]);

            return $this->fatto('Verbale composto: ora puoi modificarlo. L\'eventuale testo precedente resta fra le versioni.');
        }
        $riunione->update(['verbale' => $dati['verbale'] ?? null]);
        if ($dati['azione'] === 'salva') {
            return $this->fatto('Verbale salvato.');
        }
        $errori = array_filter([
            ($s = $riunione->scrutinio()) && ! ($riunione->integrativo ? $s->integrativo_chiuso_il : $s->chiuso()) ? 'Prima chiudi lo scrutinio: il verbale deve riportare voti ed esiti definitivi.' : null,
            TestoFormattato::vuoto($riunione->verbale) ? 'Il verbale è vuoto.' : null,
            $riunione->partecipanti->contains(fn ($p) => $p->presenza === null) ? 'Completa l\'appello: manca la presenza di qualcuno.' : null,
            $riunione->votazioni->contains(fn ($v) => $v->inCorso()) ? 'C\'è una votazione ancora aperta.' : null,
            $riunione->firma !== 'nessuna' && $riunione->firmatari === 'presidenza' && $riunione->partecipanti->filter(fn ($p) => in_array($p->ruolo, ['presidente', 'segretario'], true) && $p->presente() && $p->user_id)->count() < 2 ? 'Servono un presidente e un segretario presenti e con accesso al registro.' : null,
        ]);
        if ($errori) {
            return back()->withErrors($errori);
        }
        $this->riunioni->chiudi($riunione);

        return $this->fatto($riunione->stato === 'terminata' ? 'Verbale chiuso e archiviato.' : 'Verbale chiuso: ora raccoglie le firme.');
    }

    /** Solo la dirigenza riapre, al verbale o alle firme; può anche archiviare senza le firme mancanti. */
    public function riapri(Request $request, Riunione $riunione)
    {
        $this->consenti($request->user()->dirigenza());
        abort_unless(in_array($riunione->stato, ['in_firma', 'terminata'], true), 422);
        $a = $request->validate(['a' => 'required|in:verbale,firme,termina'])['a'];
        if ($a === 'termina') {
            abort_unless($riunione->stato === 'in_firma', 422);
            $riunione->update(['stato' => 'terminata', 'terminata_il' => now()]);
            $this->riunioni->protocolla($riunione);

            return $this->fatto('Riunione archiviata: nel verbale risultano le firme mancanti.');
        }
        $this->riunioni->riapri($riunione, $a === 'verbale' || ! $riunione->partecipanti->contains('deve_firmare', true));

        return $this->fatto('Riunione riaperta: le firme già raccolte sono state annullate.');
    }

    // --- Firme

    public function libroFirma(Request $request)
    {
        $u = $request->user();

        return view('riunioni.firma', ['u' => $u, 'gruppi' => Riunione::daFirmare($u)->groupBy(fn ($r) => $r->partecipazione($u)->tipoFirma($r))]);
    }

    public function firma(Request $request)
    {
        $u = $request->user();
        $dati = $request->validate(['riunioni' => 'required_without:documenti|array', 'riunioni.*' => 'integer', 'documenti' => 'nullable|array', 'documenti.*' => 'array', 'documenti.*.*' => 'string|max:40', 'firma' => ['required', Rule::in(['codice', 'grafica', 'presa_visione'])], 'password' => 'required_if:firma,codice|nullable|current_password', 'immagine' => 'required_if:firma,grafica|nullable|string|max:300000', 'confermo' => 'accepted'],
            ['riunioni.required_without' => 'Scegli almeno un documento.', 'immagine.required_if' => 'Disegna la firma.', 'confermo.accepted' => 'Conferma di aver letto i documenti.', 'password.current_password' => 'La password non è corretta.']);
        $immagine = $dati['firma'] === 'grafica' ? $this->immagine($dati['immagine']) : null;
        $n = 0;
        $scelti = $dati['documenti'] ?? [];
        foreach (Riunione::daFirmare($u)->whereIn('id', [...$dati['riunioni'] ?? [], ...array_keys($scelti)]) as $r) {
            if ($r->partecipazione($u)->tipoFirma($r) !== $dati['firma']) {
                continue;
            }
            if ($r->impronta !== $this->riunioni->impronta($r)) {
                return back()->withErrors("{$r->titolo}: il documento è cambiato dopo la chiusura. Chiedi alla dirigenza di riaprirlo.");
            }
            $this->riunioni->firma($r, $r->partecipazione($u), $immagine, $scelti[$r->id] ?? null);
            $n += count($scelti[$r->id] ?? $r->documentiDaFirmare());
        }

        return $this->fatto($n === 1 ? 'Documento firmato.' : "$n documenti firmati.");
    }

    /** La firma arriva dal riquadro di disegno come JPEG: si accetta solo una vera immagine di dimensioni ragionevoli. */
    private function immagine(string $dato): string
    {
        $binario = str_starts_with($dato, 'data:image/jpeg;base64,') ? base64_decode(substr($dato, 23), true) : false;
        $info = $binario ? @getimagesizefromstring($binario) : false;
        if (! $info || $info[2] !== IMAGETYPE_JPEG || $info[0] > 1200 || $info[1] > 600) {
            throw ValidationException::withMessages(['immagine' => 'La firma non è valida: disegnala di nuovo.']);
        }

        return 'data:image/jpeg;base64,'.base64_encode($binario);
    }

    // --- Seduta a distanza

    /** Apre o chiude il collegamento; senza un indirizzo se ne crea uno casuale su Jitsi Meet. */
    public function live(Request $request, Riunione $riunione)
    {
        $this->inCorso($request, $riunione);
        $dati = $request->validate(['azione' => 'required|in:avvia,termina', 'collegamento' => 'nullable|url:https,http|max:300', 'collegamento_password' => 'nullable|string|max:60']);
        if ($dati['azione'] === 'termina') {
            $riunione->update(['live_fine' => now()]);

            return $this->fatto('Seduta a distanza conclusa.');
        }
        $riunione->update(['live_il' => now(), 'live_fine' => null, 'collegamento' => $dati['collegamento'] ?? 'https://meet.jit.si/riunione-'.Str::lower(Str::random(24)), 'collegamento_password' => $dati['collegamento_password'] ?? null]);
        $this->riunioni->avvisa($riunione, 'riunione', "Riunione a distanza iniziata: {$riunione->titolo}");

        return $this->fatto('Seduta a distanza avviata: chi partecipa risulta presente da solo.');
    }

    /** L'ingresso segna la presenza e l'ora, come un appello. */
    public function partecipa(Request $request, Riunione $riunione)
    {
        $io = $riunione->partecipazione($request->user());
        $this->consenti($io !== null);
        abort_unless($riunione->live(), 422, 'La seduta a distanza non è in corso.');
        $io->update(['presenza' => 'presente', 'entrata' => $io->entrata ?? now()->format('H:i'), 'uscita' => null]);

        return redirect()->away($riunione->collegamento);
    }

    public function esci(Request $request, Riunione $riunione)
    {
        $io = $riunione->partecipazione($request->user());
        $this->consenti($io !== null);
        abort_unless($riunione->stato === 'in_corso' && $io->presente(), 422);
        $io->update(['uscita' => now()->format('H:i')]);

        return $this->fatto('Uscita registrata alle '.$io->uscita.'.');
    }

    // --- Scrutini

    private function sedute(): SeduteScrutinio
    {
        return app(SeduteScrutinio::class);
    }

    private function scrutinioDi(Request $request, Riunione $r): Scrutinio
    {
        $s = $r->scrutinio();
        abort_unless($s, 422, 'Lo scrutinio di questa classe non è ancora stato aperto.');
        $this->consenti($request->user()->vedeScrutinio($s));

        return $s;
    }

    public function tabellone(Request $request, Riunione $riunione, ScrutinioController $scrutini)
    {
        $this->inCorso($request, $riunione);
        $percorso = 'allegati/'.now()->format('Y').'/'.Str::uuid().'.pdf';
        Storage::put($percorso, $pdf = $scrutini->tabellone($this->scrutinioDi($request, $riunione)));
        $riunione->allegati()->create(['nome' => 'Tabellone '.now()->format('d-m-Y H.i').'.pdf', 'percorso' => $percorso, 'mime' => 'application/pdf', 'dimensione' => strlen($pdf)]);

        return $this->fatto('Tabellone allegato.');
    }

    /** Dalla seduta dello scrutinio al verbale con firme, senza passare da calendario e convocazione. */
    public function daScrutinio(Request $request, Scrutinio $scrutinio)
    {
        $this->consenti($request->user()->gestisceScrutinio($scrutinio));
        $tipo = TipoRiunione::where('scrutinio', true)->firstOrFail();
        $r = $scrutinio->riunione();
        if ($r) {
            return redirect()->route('riunioni.show', $r);
        }
        if (! $scrutinio->data) {
            return back()->withErrors('Prima salva data e presenze della seduta.');
        }
        $r = DB::transaction(function () use ($scrutinio, $tipo, $request) {
            $inizio = $scrutinio->ora_inizio ?? '15:00';
            $r = Riunione::create(['anno_scolastico_id' => $scrutinio->classe->anno_scolastico_id, 'tipo_id' => $tipo->id, 'titolo' => "Scrutinio {$scrutinio->periodo->nome} - {$scrutinio->classe->nome}", 'classe_id' => $scrutinio->classe_id, 'periodo_id' => $scrutinio->periodo_id,
                'data' => $scrutinio->data, 'inizio' => $inizio, 'fine' => $scrutinio->ora_fine ?? Carbon::parse($inizio)->addHour()->format('H:i'), 'luogo' => $scrutinio->luogo, 'firma' => $tipo->firma, 'firmatari' => $tipo->firmatari,
                'autore_id' => $request->user()->id, 'stato' => 'in_corso', 'aperta_alle' => $inizio, 'chiusa_alle' => $scrutinio->ora_fine]);
            $this->riunioni->componi($r, array_filter([$scrutinio->segretario?->user_id]));
            if ($s = $scrutinio->segretario?->user_id) {
                $r->partecipanti()->reorder()->where('ruolo', 'segretario')->where('user_id', '!=', $s)->update(['ruolo' => 'membro']);
                $r->partecipanti()->reorder()->where('ruolo', '!=', 'presidente')->where('user_id', $s)->update(['ruolo' => 'segretario']);
            }
            $this->sedute()->versoRiunione($scrutinio, $r);
            $r->update(['verbale' => $this->riunioni->verbale($r)]);

            return $r;
        });

        return $this->fatto('Verbale dello scrutinio aperto fra le riunioni: controlla presenze e testo.', 'riunioni.show', $r);
    }

    // --- Riepilogo dei documenti

    public function documenti(Request $request)
    {
        $u = $request->user();
        $dati = $request->validate(['tipo' => 'nullable|in:convocazione,verbale,delibera,allegato', 'q' => 'nullable|string|max:100', 'dal' => 'nullable|date', 'al' => 'nullable|date']);
        // Del verbale serve sapere solo se esiste: i testi non si caricano.
        $riunioni = Riunione::select(['id', 'titolo', 'data', 'stato', 'classe_id', 'autore_id', 'convocata_il', 'documenti_firma', 'firma', 'firmatari'])->selectRaw('substr(verbale, 1, 1) as verbale, substr(convocazione, 1, 1) as convocazione')
            ->with(['classe', 'partecipanti.firme', 'delibere:id,riunione_id,numero,oggetto', 'allegati'])->where('anno_scolastico_id', anno_corrente()?->id)->visibiliA($u)
            ->when($dati['q'] ?? null, fn ($q, $t) => $q->where('titolo', 'like', "%$t%"))->when($dati['dal'] ?? null, fn ($q, $d) => $q->where('data', '>=', $d))->when($dati['al'] ?? null, fn ($q, $d) => $q->where('data', '<=', $d))
            ->orderByDesc('data')->orderByDesc('id')->get();
        $righe = $riunioni->flatMap(function (Riunione $r) use ($u) {
            $verbale = $r->vedeVerbale($u);
            $delibere = $r->conduce($u) || $r->stato === 'terminata';
            $d = [];
            if ($r->convocata_il && $r->convocazione) {
                $d[] = ['convocazione', 'convocazione', 'Convocazione', route('riunioni.pdf', [$r, 'convocazione'])];
            }
            if ($verbale) {
                $d[] = ['verbale', 'verbale', 'Verbale', route('riunioni.pdf', [$r, 'verbale'])];
            }
            foreach ($delibere ? $r->delibere : [] as $x) {
                $d[] = ['delibera', "delibera-$x->id", "Delibera n. {$x->numero}: {$x->oggetto}", route('riunioni.delibere.pdf', $x)];
            }
            foreach ($r->allegati as $x) {
                $d[] = ['allegato', "allegato-$x->id", $x->nome, route('allegati.scarica', $x)];
            }
            $firmano = $r->partecipanti->where('deve_firmare', true);

            return array_map(fn ($x) => (object) ['tipo' => $x[0], 'nome' => $x[2], 'url' => $x[3], 'riunione' => $r, 'firme' => $firmano->isNotEmpty() && ($x[1] === 'verbale' || in_array(['delibera' => 'delibere', 'allegato' => 'allegati'][$x[0]] ?? $x[0], $r->documenti_firma ?? [], true))
                ? $firmano->filter(fn ($p) => $p->firme->contains('documento', $x[1]) || ($x[1] === 'verbale' && $p->firmata_il))->count().' su '.$firmano->count() : null], $d);
        })->when($dati['tipo'] ?? null, fn ($c, $t) => $c->where('tipo', $t))->values();
        $pagina = LengthAwarePaginator::resolveCurrentPage();

        return view('riunioni.documenti', ['documenti' => (new LengthAwarePaginator($righe->forPage($pagina, 40)->values(), $righe->count(), 40, $pagina, ['path' => $request->url()]))->withQueryString()]);
    }

    // --- Allegati e stampe

    public function allegati(Request $request, Riunione $riunione)
    {
        $this->consenti($riunione->organizza($request->user()));
        abort_unless($riunione->modificabile() || $riunione->stato === 'in_corso', 422, 'Il verbale è chiuso.');
        $request->validate(['allegati' => 'required|array|max:10', 'allegati.*' => self::REGOLE_FILE]);
        $this->allega($request, $riunione);

        return $this->fatto('Allegati aggiunti.');
    }

    public function eliminaAllegato(Request $request, Riunione $riunione, Allegato $allegato)
    {
        $this->consenti($riunione->organizza($request->user()) && $allegato->allegabile?->is($riunione));
        abort_unless($riunione->modificabile() || $riunione->stato === 'in_corso', 422, 'Il verbale è chiuso.');
        Storage::delete($allegato->percorso);
        $allegato->delete();

        return $this->fatto('Allegato eliminato.');
    }

    public function pdf(Request $request, Riunione $riunione, string $documento)
    {
        $u = $request->user();
        $this->consenti(match ($documento) {
            'convocazione' => $riunione->convocazione && $riunione->vede($u), 'verbale' => $riunione->vedeVerbale($u), 'firme' => in_array($riunione->stato, ['in_firma', 'terminata'], true) && $riunione->vedeVerbale($u), default => $riunione->organizza($u)
        });

        $nome = $documento.'-'.Str::slug($riunione->titolo).'-'.$riunione->data->format('Y-m-d').'.pdf';
        $definitivo = ($documento === 'verbale' && $riunione->stato === 'terminata') || ($documento === 'convocazione' && $riunione->convocata_il && $riunione->stato !== 'annullata');
        $bozza = fn () => $this->componiPdf($riunione, $documento)->download($nome);

        return $definitivo ? app(CopieProtocollate::class)->scarica($documento, $riunione, $nome, $bozza) : $bozza();
    }

    /** Stesso documento per la stampa e per il protocollo; i permessi li controlla chi lo chiede. */
    public function componiPdf(Riunione $riunione, string $documento): DocumentoPdf
    {
        $s = $documento === 'verbale' ? $riunione->stampa ?? [] : [];
        $pdf = Pdf::loadView("pdf.riunione-$documento", ['r' => $riunione->load(['partecipanti.firme', 'classe', 'annoScolastico', 'aula', 'allegati', 'delibere']), 'intestazione' => $s['intestazione'] ?? true])->setPaper('a4', $s['orientamento'] ?? 'portrait');
        if ($s['numeri'] ?? false) {
            $pdf->render();
            $tela = $pdf->getDomPDF()->getCanvas();
            $tela->page_text($tela->get_width() - 90, $tela->get_height() - 26, 'Pagina {PAGE_NUM} di {PAGE_COUNT}', null, 7, [.33, .33, .33]);
        }

        return $pdf;
    }
}
