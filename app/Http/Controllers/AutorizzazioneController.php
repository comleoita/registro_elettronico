<?php

namespace App\Http\Controllers;

use App\Models\Alunno;
use App\Models\Autorizzazione;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\Modello;
use App\Services\ApprovazioneUscite;
use App\Services\AssenzeDocenti;
use App\Services\Azioni\Autorizzazioni;
use App\Services\EsportaTabella;
use App\Services\Notifiche;
use App\Services\Protocollo;
use App\Support\TestoFormattato;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Autorizzazioni per uscite, visite, viaggi ed eventi. */
class AutorizzazioneController extends Controller
{
    private const RIGHE_PDF = 400;

    public function __construct(private Notifiche $notifiche, private AssenzeDocenti $assenze, private ApprovazioneUscite $approvazione, private Autorizzazioni $azioni) {}

    private string $avvisi = '';

    public function index(Request $request)
    {
        return view($request->user()->famiglia() ? 'moduli.autorizzazioni.famiglia' : 'moduli.autorizzazioni.index', $this->azioni->index($request));
    }

    /** Classi e studenti fra cui l'utente può scegliere. */
    private function classi(Request $request): Collection
    {
        $u = $request->user();

        return Classe::correnti()->get()->filter(fn ($c) => $u->gestione() || $u->insegnaIn($c) || $u->coordina($c))->values();
    }

    private function modulo(Request $request, Autorizzazione $a)
    {
        $classi = $this->classi($request);
        $oggi = today()->format('Y-m-d');

        return view('moduli.autorizzazioni.form', [
            'a' => $a, 'classi' => $classi, 'modelli' => Modello::generali('autorizzazione')->pluck('nome', 'id'),
            'docenti' => Docente::where('attivo', true)->orderBy('cognome')->orderBy('nome')->get()->mapWithKeys(fn ($d) => [$d->id => $d->nominativo]),
            'studenti' => Alunno::whereHas('iscrizioneCorrente', fn ($q) => $q->whereIn('classe_id', $classi->pluck('id'))->where(fn ($w) => $w->whereNull('al')->orWhere('al', '>=', $oggi)))
                ->with('iscrizioneCorrente.classe')->orderBy('cognome')->orderBy('nome')->get()->mapWithKeys(fn ($s) => [$s->id => $s->nominativo.' ('.$s->classe?->nome.')']),
        ]);
    }

    public function create(Request $request)
    {
        $this->consenti($this->azioni->crea($request));
        $modello = $request->integer('modello') ? Modello::generali('autorizzazione')->findOrFail($request->integer('modello')) : Modello::predefinito('autorizzazione');

        return $this->modulo($request, new Autorizzazione(['tipo' => 'uscita', 'testo' => $modello->testo, 'classi' => [], 'singoli' => []]));
    }

    public function edit(Request $request, Autorizzazione $autorizzazione)
    {
        $this->consenti($autorizzazione->gestisce($request->user()));
        abort_if($autorizzazione->pubblicata_il || $autorizzazione->annullata_il, 422, 'Dopo la pubblicazione il testo non si modifica.');

        return $this->modulo($request, $autorizzazione);
    }

    private function salva(Request $request, Autorizzazione $a): Autorizzazione
    {
        $classi = $this->classi($request)->pluck('id');
        $dati = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(Autorizzazione::TIPI))], 'titolo' => 'required|string|max:150', 'dal' => 'required|date_format:Y-m-d|after_or_equal:today', 'al' => 'nullable|date_format:Y-m-d|after_or_equal:dal',
            'inizio' => 'nullable|date_format:H:i', 'fine' => ['nullable', 'date_format:H:i', ...($request->filled('inizio') && (! $request->filled('al') || $request->input('al') === $request->input('dal')) ? ['after:inizio'] : [])],
            'luogo' => 'nullable|string|max:150', 'costo' => 'nullable|numeric|between:0,99999', 'altri_accompagnatori' => 'nullable|string|max:300', 'scadenza' => 'required|date_format:Y-m-d|after_or_equal:today|before_or_equal:dal',
            'testo' => ['required', 'string', 'max:100000', fn ($k, $v, $no) => TestoFormattato::vuoto($v) ? $no('Scrivi il testo.') : null],
            'classi' => 'nullable|array', 'classi.*' => Rule::in($classi), 'singoli' => 'nullable|array', 'singoli.*' => 'integer', 'accompagnatori' => 'nullable|array', 'accompagnatori.*' => 'exists:docenti,id',
            'allegati' => 'nullable|array|max:10', 'allegati.*' => self::REGOLE_FILE,
        ], ['scadenza.before_or_equal' => 'Il termine per rispondere non può superare il giorno dell\'iniziativa.', 'classi.*.in' => 'Puoi scegliere solo le tue classi.', 'fine.after' => 'La fine deve essere successiva all\'inizio.']);
        $singoli = array_values(array_unique(array_map('intval', $dati['singoli'] ?? [])));
        if (empty($dati['classi']) && ! $singoli) {
            throw ValidationException::withMessages(['classi' => 'Scegli almeno una classe o uno studente.']);
        }
        if (Alunno::whereIn('id', $singoli)->whereHas('iscrizioneCorrente', fn ($q) => $q->whereIn('classe_id', $classi))->count() !== count($singoli)) {
            throw ValidationException::withMessages(['singoli' => 'Puoi scegliere solo studenti delle tue classi.']);
        }
        $prima = $a->exists ? $this->sostanza($a) : null;
        DB::transaction(function () use ($request, $a, $dati, $singoli, $prima) {
            $a->fill(['al' => $dati['al'] ?? $dati['dal'], 'classi' => array_map('intval', array_values($dati['classi'] ?? [])), 'singoli' => $singoli] + array_diff_key($dati, array_flip(['accompagnatori', 'allegati'])))->save();
            $a->accompagnatori()->sync($dati['accompagnatori'] ?? []);
            $a->componi();
            $this->avvisi = $this->azioni->controlla($a);
            $this->allega($request, $a);
            // Se cambia ciò che è stato approvato, l'approvazione va chiesta di nuovo.
            if ($a->inviata_il && $prima !== $this->sostanza($a->unsetRelation('accompagnatori'))) {
                $a->update(['inviata_il' => null, 'approva' => null, 'approvata_il' => null, 'approvatore_id' => null]);
                $this->assenze->accompagnatori($a);
                $this->avvisi .= ' I dati dell\'uscita sono cambiati: chiedi di nuovo l\'approvazione.';
            }
        });

        return $a;
    }

    private function sostanza(Autorizzazione $a): array
    {
        return [$a->tipo, $a->dal->format('Y-m-d'), $a->al->format('Y-m-d'), (string) $a->inizio, (string) $a->fine, (string) $a->luogo, (float) $a->costo, collect($a->classi)->sort()->values()->all(), collect($a->singoli)->sort()->values()->all(), $a->accompagnatori->pluck('id')->sort()->values()->all()];
    }

    public function store(Request $request)
    {
        $this->consenti($this->azioni->crea($request));
        abort_unless(anno_corrente(), 422, 'Definire l\'anno scolastico corrente.');

        $a = $this->salva($request, new Autorizzazione(['anno_scolastico_id' => anno_corrente()->id, 'autore_id' => $request->user()->id]));

        return $this->fatto('Bozza salvata: controlla l\'anteprima e prosegui.'.$this->avvisi, 'moduli.autorizzazioni.show', $a);
    }

    public function update(Request $request, Autorizzazione $autorizzazione)
    {
        $this->consenti($autorizzazione->gestisce($request->user()));
        abort_if($autorizzazione->pubblicata_il || $autorizzazione->annullata_il, 422, 'Dopo la pubblicazione il testo non si modifica.');

        $a = $this->salva($request, $autorizzazione);

        return $this->fatto('Bozza salvata.'.$this->avvisi, 'moduli.autorizzazioni.show', $a);
    }

    public function show(Request $request, Autorizzazione $autorizzazione)
    {
        return view($request->user()->famiglia() ? 'moduli.autorizzazioni.rispondi' : 'moduli.autorizzazioni.show', $this->azioni->show($request, $autorizzazione));
    }

    public function pubblica(Request $request, Autorizzazione $autorizzazione)
    {
        $this->consenti($autorizzazione->gestisce($request->user()));
        abort_if($autorizzazione->pubblicata_il || $autorizzazione->annullata_il, 422);
        if (! $autorizzazione->approvata_il && ! $this->approvazione->puoApprovare($request->user(), $autorizzazione, $this->approvazione->livello($autorizzazione))) {
            return back()->withErrors('Prima serve l\'approvazione: chiedila dalla pagina dell\'uscita.');
        }
        if ($autorizzazione->scadenza < today() || $autorizzazione->dal < today()) {
            return back()->withErrors('Il termine è già passato: aggiorna le date.');
        }
        $autorizzazione->componi();
        if ($autorizzazione->alunni->isEmpty()) {
            return back()->withErrors('Nessuno studente coinvolto.');
        }
        // Dalla bozza alla pubblicazione possono essersi aggiunti altri impegni.
        $avvisi = $this->azioni->controlla($autorizzazione);
        DB::transaction(function () use ($autorizzazione, $request) {
            if (! $autorizzazione->approvata_il) {
                $this->azioni->approvata($autorizzazione, $request->user());
            }
            $autorizzazione->update(['pubblicata_il' => now()]);
        });
        $this->avvisa($autorizzazione, Autorizzazione::firmatari($autorizzazione->alunni), 'Autorizzazione da firmare');
        app(Protocollo::class)->evento('autorizzazione', $autorizzazione);

        return $this->fatto('Pubblicata: le famiglie possono rispondere.'.($autorizzazione->accompagnatori->isEmpty() ? '' : ' Le ore degli accompagnatori sono fra quelle da coprire.').$avvisi);
    }

    /** Il docente chiede l'approvazione a chi prevedono le soglie. */
    public function invia(Request $request, Autorizzazione $autorizzazione)
    {
        $a = $autorizzazione;
        $this->consenti($a->gestisce($request->user()));
        abort_if($a->inviata_il || $a->approvata_il || $a->annullata_il, 422);
        if ($a->scadenza < today() || $a->dal < today()) {
            return back()->withErrors('Il termine è già passato: aggiorna le date.');
        }
        $a->componi();
        $avvisi = $this->azioni->controlla($a);
        $a->update(['inviata_il' => now(), 'approva' => $this->approvazione->livello($a), 'motivo_rifiuto' => null, 'approvatore_id' => null]);
        app(Protocollo::class)->evento('richiesta_gita', $a);
        $this->notifiche->invia($this->approvazione->approvatori($a), 'autorizzazione', 'Uscita da approvare', "{$a->titolo}, {$a->periodo}, di {$a->autore->nominativo}.", route('moduli.autorizzazioni.show', $a));

        return $this->fatto('Richiesta inviata. Decide: '.mb_strtolower(ApprovazioneUscite::LIVELLI[$a->approva]).'.'.$avvisi);
    }

    public function decidi(Request $request, Autorizzazione $autorizzazione)
    {
        return $this->prosegui($this->azioni->decidi($request, $autorizzazione));
    }

    public function regole(Request $request)
    {
        return view('moduli.autorizzazioni.regole', ['regole' => ApprovazioneUscite::regole()]);
    }

    public function salvaRegole(Request $request)
    {
        $livello = ['required', Rule::in(array_keys(ApprovazioneUscite::LIVELLI))];
        ApprovazioneUscite::salva($request->validate(['giorni' => 'required|integer|between:1,30', 'accompagnatori' => 'required|integer|between:0,30', 'lunga' => $livello, 'breve_pochi' => $livello, 'breve_molti' => $livello, 'altro' => $livello]));

        return $this->fatto('Soglie salvate: valgono per le prossime richieste.');
    }

    private function avvisa(Autorizzazione $a, iterable $utenti, string $titolo): void
    {
        $this->notifiche->invia($utenti, 'autorizzazione', $titolo, "{$a->titolo}, {$a->periodo}. Rispondi entro il {$a->scadenza->format('d/m/Y')}.", route('moduli.autorizzazioni.show', $a));
    }

    /** Dopo la pubblicazione si cambiano solo termine e accompagnatori e si aggiungono i nuovi iscritti. */
    public function organizza(Request $request, Autorizzazione $autorizzazione)
    {
        $a = $autorizzazione;
        $this->consenti($a->gestisce($request->user()));
        abort_unless($a->pubblicata_il && ! $a->annullata_il, 422);
        $dati = $request->validate(['scadenza' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.$a->dal->format('Y-m-d')], 'altri_accompagnatori' => 'nullable|string|max:300', 'accompagnatori' => 'nullable|array', 'accompagnatori.*' => 'exists:docenti,id'],
            ['scadenza.before_or_equal' => 'Il termine per rispondere non può superare il giorno dell\'iniziativa.']);
        [$nuovi, $avvisi] = DB::transaction(function () use ($a, $dati, $request, &$aggiunti) {
            $a->update(['scadenza' => $dati['scadenza'], 'altri_accompagnatori' => $dati['altri_accompagnatori'] ?? null]);
            $aggiunti = collect($a->accompagnatori()->sync($dati['accompagnatori'] ?? [])['attached']);
            $nuovi = $request->boolean('nuovi_iscritti') ? $a->componi(false) : [];
            $avvisi = $this->azioni->controlla($a);
            $this->assenze->accompagnatori($a);

            return [$nuovi, $avvisi];
        });
        $this->azioni->avvisaAccompagnatori($a, $aggiunti);
        if ($nuovi) {
            $this->avvisa($a, Autorizzazione::firmatari($a->alunni->whereIn('id', $nuovi)), 'Autorizzazione da firmare');
        }

        return $this->fatto('Organizzazione aggiornata.'.($nuovi ? ' Studenti aggiunti: '.count($nuovi).'.' : '').$avvisi);
    }

    public function annulla(Request $request, Autorizzazione $autorizzazione)
    {
        $this->consenti($autorizzazione->gestisce($request->user()));
        abort_unless($autorizzazione->inviata_il && ! $autorizzazione->annullata_il, 422);
        $autorizzazione->update(['annullata_il' => now()]);
        $this->assenze->accompagnatori($autorizzazione);
        $this->notifiche->invia($autorizzazione->pubblicata_il ? Autorizzazione::firmatari($autorizzazione->alunni) : $autorizzazione->accompagnatori->map->user->filter(), 'autorizzazione', 'Iniziativa annullata', $autorizzazione->titolo, route('moduli.autorizzazioni.show', $autorizzazione));

        return $this->fatto('Iniziativa annullata: le risposte restano in archivio.');
    }

    public function destroy(Request $request, Autorizzazione $autorizzazione)
    {
        $this->consenti($autorizzazione->gestisce($request->user()));
        abort_if($autorizzazione->inviata_il || $autorizzazione->protocolli()->exists(), 422, 'Si eliminano solo le bozze mai inviate: annulla l\'iniziativa.');
        $this->eliminaAllegati($autorizzazione);
        $autorizzazione->delete();

        return $this->fatto('Bozza eliminata.', 'moduli.autorizzazioni.index');
    }

    public function eliminaAllegato(Request $request, Autorizzazione $autorizzazione, int $allegato)
    {
        $this->consenti($autorizzazione->gestisce($request->user()));
        abort_if($autorizzazione->pubblicata_il, 422);
        $autorizzazione->setRelation('allegati', $autorizzazione->allegati()->whereKey($allegato)->get());
        abort_if($autorizzazione->allegati->isEmpty(), 404);
        $this->eliminaAllegati($autorizzazione);

        return $this->fatto('Allegato eliminato.');
    }

    /** Nuova bozza con gli stessi dati, per ripetere o correggere un'iniziativa. */
    public function duplica(Request $request, Autorizzazione $autorizzazione)
    {
        $this->consenti($autorizzazione->gestisce($request->user()));
        $copia = DB::transaction(function () use ($autorizzazione, $request) {
            $c = $autorizzazione->replicate(['pubblicata_il', 'annullata_il', 'promemoria_il', 'inviata_il', 'approva', 'approvata_il', 'approvatore_id', 'motivo_rifiuto'])->fill(['titolo' => mb_substr($autorizzazione->titolo.' (copia)', 0, 150), 'autore_id' => $request->user()->id, 'anno_scolastico_id' => anno_corrente()->id]);
            $c->save();
            $c->accompagnatori()->sync($autorizzazione->accompagnatori->pluck('id'));
            $c->componi();

            return $c;
        });

        return $this->fatto('Bozza creata: controlla date e destinatari. Gli allegati non vengono copiati.', 'moduli.autorizzazioni.edit', $copia);
    }

    public function rispondi(Request $request, Autorizzazione $autorizzazione)
    {
        return $this->prosegui($this->azioni->rispondi($request, $autorizzazione));
    }

    /** Autorizzazione consegnata su carta: la registra chi gestisce l'iniziativa, anche dopo il termine. */
    public function carta(Request $request, Autorizzazione $autorizzazione)
    {
        $a = $autorizzazione;
        $this->consenti($a->gestisce($request->user()));
        $dati = $request->validate(['alunno_id' => ['required', Rule::in($a->alunni->pluck('id'))], 'esito' => 'required|boolean', 'nota' => 'nullable|string|max:500']);
        abort_unless($a->pubblicata_il && ! $a->annullata_il && $a->al >= today(), 422, 'L\'iniziativa non è più modificabile.');
        $this->azioni->registra($a, $a->alunni->firstWhere('id', (int) $dati['alunno_id']), $request->user()->id, 'carta', $dati);

        return $this->fatto('Risposta su carta registrata.');
    }

    public function promemoria(Request $request, Autorizzazione $autorizzazione)
    {
        $this->consenti($autorizzazione->gestisce($request->user()));
        if (! $autorizzazione->aperta()) {
            return back()->withErrors('Il termine per rispondere è passato.');
        }
        if ($autorizzazione->promemoria_il?->isToday()) {
            return back()->withErrors('Oggi hai già inviato un promemoria.');
        }
        $utenti = $autorizzazione->destinatariMancanti();
        if ($utenti->isEmpty()) {
            return back()->withErrors('Non c\'è nessuno da avvisare: hanno risposto tutti oppure chi manca non ha un\'utenza.');
        }
        $this->avvisa($autorizzazione, $utenti, 'Promemoria: autorizzazione da firmare');
        $autorizzazione->update(['promemoria_il' => today()]);

        return $this->fatto('Promemoria per '.$utenti->count().($utenti->count() === 1 ? ' persona.' : ' persone.'));
    }

    public function esporta(Request $request, Autorizzazione $autorizzazione, string $formato, EsportaTabella $esporta)
    {
        $a = $autorizzazione->load(['alunni', 'risposte.user', 'accompagnatori']);
        $this->consenti($a->vede($request->user()));
        $esiti = $a->esiti();
        $note = $a->vedeTutti($request->user());
        $gruppi = $this->azioni->gruppi($request, $a)->when($request->integer('classe'), fn ($g, $c) => $g->where('classe.id', $c));
        // Un PDF con centinaia di righe esaurisce la memoria del server.
        if ($formato === 'pdf' && $gruppi->sum(fn ($g) => $g['alunni']->count()) > self::RIGHE_PDF) {
            return back()->withErrors('Per il PDF scegli prima una classe. L\'elenco completo si scarica in Excel o CSV.');
        }
        $risposte = $a->risposte->groupBy('alunno_id');

        return $esporta->risposta($formato, "{$a->titolo} - {$a->periodo}", ['Classe', 'Studente', 'Esito', 'Risposte', ...($note ? ['Note'] : [])],
            $gruppi->flatMap(fn ($g) => $g['alunni']->map(function ($s) use ($risposte, $g, $esiti, $note) {
                $r = $risposte[$s->id] ?? collect();

                return [$g['classe']->nome, $s->nominativo, Autorizzazione::ESITI[$esiti[$s->id]], $r->map(fn ($x) => ($x->esito ? 'Sì' : 'No').', '.($x->come === 'carta' ? 'su carta' : $x->user?->nominativo).', '.$x->created_at->format('d/m/Y H:i'))->join('; '), ...($note ? [$r->pluck('nota')->filter()->join('; ')] : [])];
            })));
    }

    /** Copia per la famiglia o per la scuola, con le risposte date per lo studente. */
    public function pdf(Request $request, Autorizzazione $autorizzazione, Alunno $alunno)
    {
        $a = $autorizzazione;
        $u = $request->user();
        $studente = $a->alunni->firstWhere('id', $alunno->id);
        $this->consenti($studente && ($u->famiglia() ? $a->riguarda($u) && $u->vedeAlunno($alunno) : $a->vedeTutti($u)));
        $risposte = $a->risposte()->with('user')->where('alunno_id', $alunno->id)->get();

        return Pdf::loadView('pdf.autorizzazione', ['a' => $a, 'alunno' => $alunno, 'classe' => Classe::find($studente->pivot->classe_id), 'risposte' => $risposte, 'esito' => Autorizzazione::esito($risposte)])
            ->download('autorizzazione-'.Str::slug($alunno->nominativo).'.pdf');
    }
}
