<?php

namespace App\Http\Controllers;

use App\Models\Allegato;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\ContributoDocumento;
use App\Models\DocumentoDidattico;
use App\Models\Modello;
use App\Models\ScadenzaDocumento;
use App\Models\User;
use App\Services\CopieProtocollate;
use App\Services\DestinatariCircolare;
use App\Services\Documenti;
use App\Services\DocumentiProtocollo;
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

/** Piani di lavoro, programmi, relazioni e documento del 15 maggio: scrittura, consegna, approvazione e pubblicazione. */
class DocumentoDidatticoController extends Controller
{
    public function __construct(private Documenti $documenti, private Notifiche $notifiche) {}

    public function index(Request $request)
    {
        $u = $request->user();
        if ($u->dirigenza() && ! $u->insegnante()) {
            return redirect()->route('documenti.quadro');
        }
        $this->consenti($u->insegnante() || $u->segreteria());
        $cattedre = $u->cattedreAttive();
        $quinte = Classe::correnti()->get()->filter(fn ($c) => DocumentoDidattico::richiestoAllaClasse($c) && ($u->coordina($c) || $cattedre->contains('classe_id', $c->id)));
        $documenti = DocumentoDidattico::correnti()->with(['materia', 'classe'])
            ->where(fn ($q) => $u->segreteria() ? $q->whereNotNull('pubblicato_il') : $q->whereIn('cattedra_id', $cattedre->pluck('id'))->orWhere(fn ($w) => $w->where('tipo', 'documento_maggio')->whereIn('classe_id', $quinte->pluck('id'))))
            ->get()->keyBy('chiave');

        return view('documenti.index', [
            'cattedre' => $cattedre, 'quinte' => $quinte, 'documenti' => $documenti, 'scadenze' => DocumentoDidattico::scadenze(),
            'contributi' => ContributoDocumento::whereIn('cattedra_id', $cattedre->pluck('id'))->pluck('id', 'cattedra_id'),
        ]);
    }

    /** Apre il documento; se non esiste lo prepara dal modello. */
    public function store(Request $request)
    {
        $u = $request->user();
        $dati = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(DocumentoDidattico::TIPI))],
            'cattedra_id' => 'required_unless:tipo,documento_maggio|nullable|exists:cattedre,id',
            'classe_id' => 'required_if:tipo,documento_maggio|nullable|exists:classi,id',
        ]);
        if ($dati['tipo'] === 'documento_maggio') {
            $classe = Classe::findOrFail($dati['classe_id']);
            $this->consenti($u->coordina($classe) || $u->insegnaIn($classe));
            abort_unless(DocumentoDidattico::richiestoAllaClasse($classe), 422, 'Il documento del 15 maggio riguarda solo le classi quinte.');
            $d = $this->documenti->crea('documento_maggio', $classe, null, $classe->coordinatore?->user_id ?? $u->id);
        } else {
            $cattedra = Cattedra::with(['classe', 'materia'])->findOrFail($dati['cattedra_id']);
            $this->consenti($u->cattedreAttive()->contains('id', $cattedra->id));
            $d = $this->documenti->crea($dati['tipo'], $cattedra->classe, $cattedra, $u->id);
        }

        return redirect()->route('documenti.show', $d);
    }

    public function show(Request $request, DocumentoDidattico $documento)
    {
        $u = $request->user();
        $this->consenti($documento->vede($u));
        $documento->load(['classe.coordinatore', 'materia', 'autore', 'esaminatore', 'allegati', 'contributi.cattedra']);

        return view('documenti.show', [
            'd' => $documento, 'scrive' => $documento->scrive($u), 'esamina' => $documento->esamina($u),
            'versioni' => $documento->scrive($u) ? $documento->versioni()->with('autore')->limit(20)->get() : collect(),
            'modelli' => $documento->scrive($u) ? Modello::generali($documento->tipo)->pluck('nome', 'id') : collect(),
            'cattedre' => $documento->diClasse() ? $documento->classe->cattedre()->valideIl()->with(['docente', 'materia'])->get()->filter(fn ($c) => $c->materia->conVoto())->sortBy('materia.ordine') : collect(),
            'mie' => $documento->diClasse() && $documento->aperto() ? $u->cattedreAttive()->where('classe_id', $documento->classe_id)->filter(fn ($c) => $c->materia->conVoto()) : collect(),
            'scadenza' => DocumentoDidattico::scadenze()[$documento->tipo] ?? null,
        ]);
    }

    private function modificabile(Request $request, DocumentoDidattico $d): void
    {
        $this->consenti($d->responsabile($request->user()));
        abort_unless($d->aperto(), 422, 'Il documento è già stato consegnato: per modificarlo va prima ripreso o restituito.');
    }

    public function update(Request $request, DocumentoDidattico $documento)
    {
        $this->modificabile($request, $documento);
        $dati = $request->validate(['testo' => 'nullable|string|max:190000', 'allegati' => 'nullable|array|max:5', 'allegati.*' => self::REGOLE_FILE]);
        $solo = $request->boolean('solo_file');
        if ($solo && ! $request->hasFile('allegati') && ! $documento->allegati()->exists()) {
            return back()->withInput()->withErrors('Carica il file del documento.');
        }
        DB::transaction(function () use ($request, $documento, $dati, $solo) {
            $documento->update(['testo' => $solo ? null : ($dati['testo'] ?? null)]);
            $this->allega($request, $documento);
        });
        if ($request->input('azione') === 'consegna') {
            return $this->consegna($request, $documento->fresh());
        }

        return $this->fatto('Documento salvato.');
    }

    /** Riscrive il testo dal modello con i dati aggiornati; quello attuale resta fra le copie di riserva. */
    public function rigenera(Request $request, DocumentoDidattico $documento)
    {
        $this->modificabile($request, $documento);
        $dati = $request->validate(['modello_id' => ['nullable', Rule::exists('modelli', 'id')->where('tipo', $documento->tipo)->whereNull('attivita_id')]]);
        $documento->update(['testo' => $this->documenti->componi($documento, isset($dati['modello_id']) ? Modello::find($dati['modello_id']) : null)]);

        return $this->fatto('Testo preparato di nuovo dal modello. Il precedente è fra le copie di riserva.');
    }

    public function ripristina(Request $request, DocumentoDidattico $documento)
    {
        $this->modificabile($request, $documento);
        $dati = $request->validate(['versione' => 'required|integer']);
        $documento->update(['testo' => $documento->versioni()->findOrFail($dati['versione'])->testo]);

        return $this->fatto('Versione ripristinata.');
    }

    public function eliminaAllegato(Request $request, DocumentoDidattico $documento, Allegato $allegato)
    {
        $this->modificabile($request, $documento);
        abort_unless($allegato->allegabile?->is($documento), 404);
        $documento->setRelation('allegati', collect([$allegato]));
        $this->eliminaAllegati($documento);

        return $this->fatto('File eliminato.');
    }

    public function contributo(Request $request, DocumentoDidattico $documento, Cattedra $cattedra)
    {
        $this->consenti($documento->diClasse() && $cattedra->classe_id === $documento->classe_id && $request->user()->cattedreAttive()->contains('id', $cattedra->id));
        abort_unless($documento->aperto(), 422, 'Il documento è già stato consegnato.');
        $dati = $request->validate(['testo' => ['required', 'string', 'max:12000', fn ($a, $v, $no) => TestoFormattato::vuoto($v) ? $no('Scrivi il contributo.') : null]]);
        $documento->contributi()->updateOrCreate(['cattedra_id' => $cattedra->id], ['testo' => $dati['testo'], 'autore_id' => $request->user()->id]);

        return $this->fatto('Contributo salvato: il coordinatore può inserirlo nel documento.');
    }

    public function consegna(Request $request, DocumentoDidattico $documento)
    {
        $this->modificabile($request, $documento);
        $conFile = $documento->allegati()->exists();
        if (TestoFormattato::vuoto($documento->testo) && ! $conFile) {
            return back()->withErrors('Scrivi il testo o carica un file prima di consegnare.');
        }
        if (preg_match('#<(p|td|li)[^>]*>\s*(…|&hellip;|\.\.\.)\s*</\1>#u', (string) $documento->testo)) {
            return back()->withErrors('Documento salvato ma non consegnato: ci sono parti da compilare, segnate con "…". Completale o eliminale'.($conFile ? ', oppure indica che il documento è solo il file caricato.' : '.'));
        }
        $documento->update(['stato' => 'consegnato', 'consegnato_il' => now(), 'autore_id' => $documento->diClasse() ? $request->user()->id : $documento->autore_id]);
        $this->notifiche->invia(User::whereIn('ruolo', ['dirigente', 'vicedirigente'])->where('attivo', true)->get(), 'documento', 'Documento consegnato', $documento->titolo, route('documenti.show', $documento));

        return $this->fatto('Documento consegnato.', 'documenti.show', $documento);
    }

    /** Il docente riprende un documento non ancora esaminato. */
    public function riprendi(Request $request, DocumentoDidattico $documento)
    {
        $this->consenti($documento->responsabile($request->user()));
        abort_unless($documento->stato === 'consegnato', 422, 'Il documento è già stato esaminato.');
        $documento->update(['stato' => 'bozza', 'consegnato_il' => null]);

        return $this->fatto('Puoi di nuovo modificare il documento.');
    }

    public function esamina(Request $request, DocumentoDidattico $documento)
    {
        $this->consenti($documento->esamina($request->user()));
        $dati = $request->validate(['esito' => 'required|in:approvato,restituito', 'osservazioni' => 'required_if:esito,restituito|nullable|string|max:3000'], ['osservazioni.required_if' => 'Scrivi che cosa va corretto.']);
        $approva = $dati['esito'] === 'approvato';
        abort_unless($documento->stato === 'consegnato' || (! $approva && $documento->stato === 'approvato'), 422, 'Il documento non è da esaminare.');
        $documento->update(['stato' => $dati['esito'], 'osservazioni' => $dati['osservazioni'] ?? null, 'esaminato_da' => $request->user()->id, 'esaminato_il' => now(), 'pubblicato_il' => null]);
        $this->notifiche->invia(collect([$documento->autore])->filter(), 'documento', $approva ? 'Documento approvato' : 'Documento da correggere', $documento->titolo, route('documenti.show', $documento));
        if ($approva) {
            app(Protocollo::class)->evento(DocumentiProtocollo::tipoDidattico($documento), $documento);
        }

        return $this->fatto($approva ? 'Documento approvato.'.($documento->pubblicabile() ? ' Ora puoi pubblicarlo.' : '') : 'Documento restituito al docente.');
    }

    /** Rende il documento visibile a famiglie e studenti della classe, o lo nasconde. */
    public function pubblica(Request $request, DocumentoDidattico $documento)
    {
        $this->consenti($request->user()->dirigenza());
        abort_unless($documento->pubblicabile() && $documento->stato === 'approvato', 422, 'Si pubblicano solo programmi svolti e documenti del 15 maggio già approvati.');
        $documento->update(['pubblicato_il' => $documento->pubblicato_il ? null : now()]);
        if ($documento->pubblicato_il) {
            $regole = collect(['classe_studenti', 'classe_genitori'])->map(fn ($g) => (object) ['gruppo' => $g, 'riferimento_id' => $documento->classe_id]);
            $utenti = User::whereIn('id', app(DestinatariCircolare::class)->utenti($regole))->get()->filter(fn ($x) => $documento->vede($x));
            $this->notifiche->invia($utenti, 'documento', 'Nuovo documento della classe', $documento->titolo, $documento->testo ? route('documenti.pdf', $documento) : route('home'));
        }

        return $this->fatto($documento->pubblicato_il ? 'Documento visibile a studenti e famiglie della classe.' : 'Pubblicazione revocata.');
    }

    public function pdf(Request $request, DocumentoDidattico $documento)
    {
        $this->consenti($documento->vede($request->user()));
        abort_if(TestoFormattato::vuoto($documento->testo), 404, 'Il documento è solo nel file allegato.');

        $nome = Str::slug($documento->titolo).'.pdf';
        $bozza = fn () => Pdf::loadView('pdf.documento', ['d' => $documento->load(['classe.coordinatore', 'classe.annoScolastico', 'materia', 'cattedra.docente', 'autore'])])->download($nome);

        return $documento->stato === 'approvato' ? app(CopieProtocollate::class)->scarica(DocumentiProtocollo::tipoDidattico($documento), $documento, $nome, $bozza) : $bozza();
    }

    /* ---------- Quadro delle consegne ---------- */

    private function classi(Request $request): Collection
    {
        $u = $request->user();
        $classi = $u->dirigenza() ? Classe::correnti()->with('coordinatore')->get() : Classe::with('coordinatore')->findMany($u->classiCoordinate()->pluck('id'));
        $this->consenti($u->dirigenza() || $classi->isNotEmpty());

        return $classi;
    }

    public function quadro(Request $request)
    {
        $classi = $this->classi($request);
        $scelta = $classi->firstWhere('id', $request->integer('classe')) ?? ($classi->count() === 1 ? $classi->first() : null);
        $quadro = $this->documenti->quadro($scelta ? collect([$scelta]) : $classi);

        return view('documenti.quadro', [
            'classi' => $classi, 'scelta' => $scelta, 'quadro' => $quadro, 'scadenze' => DocumentoDidattico::scadenze(),
            'daEsaminare' => $request->user()->dirigenza() ? DocumentoDidattico::correnti()->with(['classe', 'materia', 'autore'])->where('stato', 'consegnato')->when($scelta, fn ($q) => $q->where('classe_id', $scelta->id))->orderBy('consegnato_il')->limit(50)->get() : collect(),
        ]);
    }

    public function esporta(Request $request, string $tipo, string $formato, EsportaTabella $esporta)
    {
        abort_unless(isset(DocumentoDidattico::TIPI[$tipo]), 404);
        $mancanti = $this->documenti->mancanti($this->documenti->quadro($this->classi($request)), $tipo);

        return $esporta->risposta($formato, 'Da consegnare: '.DocumentoDidattico::TIPI[$tipo], ['Classe', 'Materia', 'Docente', 'Stato'],
            $mancanti->map(fn ($m) => [$m['classe']->nome_completo, $m['materia']?->nome, $m['docente']?->nominativo ?? 'coordinatore da nominare', $m['documento'] ? DocumentoDidattico::STATI[$m['documento']->stato] : 'Non iniziato']));
    }

    public function sollecita(Request $request, string $tipo)
    {
        abort_unless(isset(DocumentoDidattico::TIPI[$tipo]), 404);
        $mancanti = $this->documenti->mancanti($this->documenti->quadro($this->classi($request)), $tipo);
        $utenti = User::whereIn('id', $mancanti->pluck('docente.user_id')->filter()->unique())->where('attivo', true)->get();
        $scadenza = DocumentoDidattico::scadenze()[$tipo] ?? null;
        $this->notifiche->invia($utenti, 'documento', 'Documento da consegnare: '.DocumentoDidattico::TIPI[$tipo], $scadenza ? 'Scadenza: '.$scadenza->format('d/m/Y') : '', route('documenti.index'));

        return $this->fatto($utenti->count() === 1 ? 'Promemoria inviato a 1 docente.' : "Promemoria inviato a {$utenti->count()} docenti.");
    }

    public function scadenze(Request $request)
    {
        abort_unless(anno_corrente(), 422, 'Definire prima l\'anno scolastico corrente.');
        $dati = $request->validate(['date' => 'required|array:'.implode(',', array_keys(DocumentoDidattico::TIPI)), 'date.*' => 'nullable|date']);
        foreach ($dati['date'] as $tipo => $data) {
            $chiave = ['anno_scolastico_id' => anno_corrente()->id, 'tipo' => $tipo];
            $data ? ScadenzaDocumento::updateOrCreate($chiave, ['data' => $data]) : ScadenzaDocumento::where($chiave)->get()->each->delete();
        }

        return $this->fatto('Scadenze salvate.');
    }
}
