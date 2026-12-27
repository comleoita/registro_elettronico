<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Models\Docente;
use App\Models\Fsl\Convenzione;
use App\Models\Fsl\Documento;
use App\Models\Fsl\Giornata;
use App\Models\Fsl\Percorso;
use App\Services\ConvenzioniFsl;
use App\Services\Notifiche;
use App\Services\ScuolaLavoro;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Percorsi degli studenti presso le strutture: patto formativo, presenze e valutazione. */
class PercorsoFslController extends Controller
{
    /** Ore al giorno accettate presso una struttura. */
    private const MASSIMO = 8;

    public function __construct(private ScuolaLavoro $fsl, private ConvenzioniFsl $convenzioni) {}

    /** I percorsi seguiti come tutor e quelli delle proprie classi. */
    public function index(Request $request)
    {
        $u = $request->user();
        $this->consenti($u->insegnante() || $u->gestione());
        $classi = $u->classiFsl();
        $tutti = $u->gestisceFsl() || $u->segreteria();
        $chiusi = $request->boolean('conclusi');

        return view('scuola-lavoro.percorsi.index', ['chiusi' => $chiusi, 'classi' => $classi, 'percorsi' => Percorso::with(['alunno.iscrizioneCorrente.classe', 'convenzione.struttura', 'tutor', 'documenti'])
            ->withSum(['giornate as fatti' => fn ($q) => $q->whereNotNull('convalidata_il')], 'minuti')->withCount(['giornate as attesa' => fn ($q) => $q->whereNull('convalidata_il')])
            ->when(! $tutti, fn ($q) => $q->where(fn ($w) => $w->where('tutor_id', $u->docente?->id ?? 0)->orWhereHas('alunno.iscrizioneCorrente', fn ($i) => $i->whereIn('classe_id', $classi->pluck('id')))))
            ->when($chiusi, fn ($q) => $q->whereNotNull('chiuso_il'), fn ($q) => $q->whereNull('chiuso_il'))->orderByDesc('dal')->paginate(40)->withQueryString()]);
    }

    public function create(Request $request, Classe $classe)
    {
        $this->consenti($request->user()->gestisceFslClasse($classe));

        return view('scuola-lavoro.percorsi.nuovo', ['classe' => $classe, 'alunni' => $classe->alunniIl(), 'scelto' => $request->integer('alunno'), 'docenti' => $this->docenti(),
            'convenzioni' => Convenzione::inVigore()->with(['struttura' => fn ($q) => $q->conOccupati()])->get()->sortBy('struttura.nome')->values()]);
    }

    private function docenti()
    {
        return Docente::where('attivo', true)->orderBy('cognome')->orderBy('nome')->get()->mapWithKeys(fn ($d) => [$d->id => $d->nominativo]);
    }

    private function regole(): array
    {
        return ['titolo' => 'required|string|max:160', 'tutor_id' => ['required', Rule::exists('docenti', 'id')->where('attivo', true)], 'tutor_esterno' => 'required|string|max:120', 'dal' => 'required|date', 'al' => 'required|date|after_or_equal:dal',
            'ore_previste' => 'required|integer|between:1,600', 'orario' => 'nullable|string|max:200', 'attivita' => 'nullable|string|max:3000'];
    }

    private function nellaConvenzione(Convenzione $c, array $dati): void
    {
        if (Carbon::parse($dati['dal']) < $c->dal || Carbon::parse($dati['al']) > $c->al) {
            throw ValidationException::withMessages(['dal' => 'La convenzione vale dal '.$c->dal->format('d/m/Y').' al '.$c->al->format('d/m/Y').': il percorso deve stare in questo periodo.']);
        }
    }

    public function store(Request $request, Classe $classe, Notifiche $notifiche)
    {
        $u = $request->user();
        $this->consenti($u->gestisceFslClasse($classe));
        $dati = $request->validate($this->regole() + ['convenzione_id' => 'required|integer', 'alunni' => 'required|array', 'alunni.*' => 'integer'], ['alunni.required' => 'Scegli almeno uno studente.']);
        $c = Convenzione::inVigore()->find($dati['convenzione_id']);
        $alunni = $classe->alunniIl()->load(['user', 'genitori.user', 'iscrizioneCorrente.classe'])->whereIn('id', $dati['alunni'])->values();
        if (! $c || $alunni->count() !== count(array_unique($dati['alunni']))) {
            return back()->withInput()->withErrors($c ? 'Uno degli studenti scelti non è in questa classe.' : 'Scegli una convenzione firmata e ancora valida.');
        }
        $this->nellaConvenzione($c, $dati);
        $percorsi = $this->convenzioni->creaPercorsi($c, $alunni, array_diff_key($dati, ['alunni' => 1, 'convenzione_id' => 1]), $u);
        foreach ($percorsi as $p) {
            $a = $alunni->firstWhere('id', $p->alunno_id);
            $notifiche->invia([$a->user?->id, ...$a->genitori->pluck('user.id')], 'altro', 'Percorso di formazione scuola-lavoro', "{$p->titolo}, {$c->struttura->nome}. Apri per stampare il patto formativo.", route('scuola-lavoro.percorsi.show', $p));
        }
        $notifiche->invia([Docente::find($dati['tutor_id'])?->user_id], 'altro', 'Sei tutor di un percorso scuola-lavoro', "{$dati['titolo']}, {$c->struttura->nome}: {$alunni->count()} ".($alunni->count() === 1 ? 'studente' : 'studenti').", classe {$classe->nome}.", route('scuola-lavoro.percorsi.index'));

        return count($percorsi) === 1 ? $this->fatto('Percorso creato: ora stampa il patto formativo e fallo firmare.', 'scuola-lavoro.percorsi.show', $percorsi[0]) : $this->fatto(count($percorsi).' percorsi creati: ora stampa i patti formativi e falli firmare.', 'scuola-lavoro.classe', $classe);
    }

    public function show(Request $request, Percorso $percorso)
    {
        $u = $request->user();
        $this->consenti($percorso->vede($u));
        $percorso->load(['alunno.iscrizioneCorrente.classe', 'convenzione.struttura', 'convenzione.documenti', 'tutor', 'giornate.convalida', 'documenti.autore', 'protocolli']);
        $gestisce = $percorso->gestisce($u);

        return view('scuola-lavoro.percorsi.show', ['p' => $percorso, 'gestisce' => $gestisce, 'referente' => $u->gestisceFslAlunno($percorso->alunno), 'studente' => $this->eStudente($request, $percorso), 'avvisi' => $gestisce ? $this->fsl->avvisi($percorso) : [],
            // La segreteria conserva i documenti ma, come per i voti, non legge le valutazioni.
            'valutazioni' => ! $u->segreteria(), 'docenti' => $gestisce ? $this->docenti() : collect()]);
    }

    private function eStudente(Request $request, Percorso $p): bool
    {
        return $request->user()->alunno?->id === $p->alunno_id;
    }

    /** Cambiare i dati riscrive il patto: quello già firmato resta in archivio e ne serve uno nuovo. */
    public function update(Request $request, Percorso $percorso)
    {
        $this->consenti($request->user()->gestisceFslAlunno($percorso->alunno));
        abort_if($percorso->chiuso_il, 422, 'Il percorso è concluso.');
        if ($percorso->firmata && ! $request->boolean('nuovo_patto')) {
            return back()->withErrors('Il patto è già firmato: se cambi i dati ne serve uno nuovo.');
        }
        $dati = $request->validate($this->regole());
        $this->nellaConvenzione($percorso->convenzione, $dati);
        $percorso->documenti()->where('tipo', 'firmato')->whereNull('sostituito_il')->get()->each->update(['sostituito_il' => now()]);
        $percorso->update($dati);
        $this->convenzioni->aggiornaPatto($percorso);
        $this->fsl->aggiornaPercorso($percorso);

        return $this->fatto('Percorso aggiornato: se avevi già stampato il patto, stampalo di nuovo.');
    }

    public function destroy(Request $request, Percorso $percorso)
    {
        $this->consenti($request->user()->gestisceFslAlunno($percorso->alunno));
        if ($percorso->documenti()->exists() || $percorso->giornate()->exists()) {
            return back()->withErrors('Il percorso ha già documenti o presenze: concludilo invece di eliminarlo.');
        }
        $percorso->delete();

        return $this->fatto('Percorso eliminato.', 'scuola-lavoro.alunno', $percorso->alunno_id);
    }

    public function patto(Request $request, Percorso $percorso)
    {
        $this->consenti($percorso->vede($request->user()));

        return $this->convenzioni->pdfPatto($percorso->load(['alunno', 'convenzione.struttura', 'tutor']))->download(ConvenzioniFsl::nomeFile('patto '.$percorso->codice));
    }

    public function presenze(Request $request, Percorso $percorso)
    {
        $this->consenti($percorso->vede($request->user()));

        return $this->convenzioni->pdfPresenze($percorso->load(['alunno', 'convenzione.struttura', 'tutor', 'giornate.convalida']), $request->boolean('vuoto'))->download(ConvenzioniFsl::nomeFile('presenze '.$percorso->codice));
    }

    // --- Presenze

    /** Lo studente propone le proprie giornate; quelle scritte da tutor e referenti sono già convalidate. */
    public function giornata(Request $request, Percorso $percorso)
    {
        $u = $request->user();
        $gestisce = $percorso->gestisce($u);
        $this->consenti($gestisce || $this->eStudente($request, $percorso));
        abort_if($percorso->chiuso_il, 422, 'Il percorso è concluso.');
        $dati = $request->validate([
            'data' => ['required', 'date', 'after_or_equal:'.$percorso->dal->format('Y-m-d'), 'before_or_equal:'.min(today(), $percorso->al)->format('Y-m-d')], 'dalle' => 'required|date_format:H:i', 'alle' => 'required|date_format:H:i|after:dalle', 'pausa' => 'nullable|integer|between:0,240', 'attivita' => 'nullable|string|max:300',
        ], ['data.after_or_equal' => 'Il percorso inizia il '.$percorso->dal->format('d/m/Y').'.', 'data.before_or_equal' => 'La data non può essere futura né successiva alla fine del percorso.', 'alle.after' => 'L\'ora di uscita deve seguire quella di entrata.']);
        if (! $percorso->firmata) {
            return back()->withInput()->withErrors('Prima delle presenze serve il patto formativo firmato.');
        }
        $minuti = (int) Carbon::parse($dati['dalle'])->diffInMinutes(Carbon::parse($dati['alle'])) - (int) ($dati['pausa'] ?? 0);
        $giorno = $percorso->giornate()->where('data', Carbon::parse($dati['data'])->format('Y-m-d'))->get();
        $errore = match (true) {
            $minuti < 15 => 'La pausa è più lunga della presenza.',
            $giorno->contains(fn ($g) => $dati['dalle'] < $g->alle && $dati['alle'] > $g->dalle) => 'In questo orario c\'è già una presenza.',
            $giorno->sum('minuti') + $minuti > self::MASSIMO * 60 => 'Si registrano al massimo '.self::MASSIMO.' ore al giorno.',
            default => null,
        };
        if ($errore) {
            return back()->withInput()->withErrors($errore);
        }
        $g = $percorso->giornate()->create(array_diff_key($dati, ['pausa' => 1]) + ['minuti' => $minuti, 'autore_id' => $u->id]);
        if ($gestisce) {
            $this->fsl->convalida($percorso, $u, $g);
        }

        return $this->fatto($gestisce ? 'Presenza registrata.' : 'Presenza inviata: conta dopo la convalida del tutor.');
    }

    public function convalida(Request $request, Percorso $percorso)
    {
        $this->consenti($percorso->gestisce($request->user()));
        abort_if($percorso->chiuso_il, 422, 'Il percorso è concluso.');
        $solo = $request->integer('giornata') ? $percorso->giornate()->findOrFail($request->integer('giornata')) : null;
        $n = $this->fsl->convalida($percorso, $request->user(), $solo);

        return $this->fatto($n === 1 ? 'Una presenza convalidata.' : "$n presenze convalidate.");
    }

    public function eliminaGiornata(Request $request, Giornata $giornata)
    {
        $p = $giornata->percorso;
        $this->consenti($p->gestisce($request->user()) || ($this->eStudente($request, $p) && ! $giornata->convalidata_il));
        abort_if($p->chiuso_il, 422, 'Il percorso è concluso.');
        $giornata->delete();
        $this->fsl->aggiornaPercorso($p);

        return $this->fatto('Presenza eliminata.');
    }

    // --- Documenti e conclusione

    public function documento(Request $request, Percorso $percorso)
    {
        $u = $request->user();
        $this->consenti($percorso->gestisce($u) || $u->segreteria());
        $dati = $request->validate(['tipo' => ['required', Rule::in(['firmato', 'presenze', 'valutazione', 'altro'])], 'firma' => ['required_if:tipo,firmato', 'nullable', Rule::in(array_keys(Documento::FIRME))], 'originale' => 'nullable|string|max:200', 'file' => ['required', 'file', 'max:10240']]);
        $this->convenzioni->carica($percorso, $dati['tipo'], $request->file('file'), $dati['firma'] ?? null, $dati['originale'] ?? null, $u);

        return $this->fatto($dati['tipo'] === 'firmato' ? 'Patto firmato caricato.' : 'Documento caricato.');
    }

    public function concludi(Request $request, Percorso $percorso)
    {
        $this->consenti($percorso->gestisce($request->user()));
        abort_if($percorso->chiuso_il, 422, 'Il percorso è già concluso.');
        $dati = $request->validate(['livello' => ['required', Rule::in(array_keys(Percorso::LIVELLI))], 'relazione' => 'nullable|string|max:5000']);
        if ($percorso->giornate()->whereNull('convalidata_il')->exists()) {
            return back()->withInput()->withErrors('Ci sono presenze da convalidare: convalidale o eliminale prima di concludere.');
        }
        $percorso->update($dati + ['chiuso_il' => now(), 'riconosciuto' => $request->boolean('riconosci')]);
        $this->fsl->aggiornaPercorso($percorso);

        return $this->fatto($percorso->riconosciuto ? 'Percorso concluso: le ore sono nel monte ore dello studente.' : 'Percorso concluso: le ore non entrano nel monte ore.');
    }

    public function riapri(Request $request, Percorso $percorso)
    {
        $this->consenti($request->user()->gestisceFslAlunno($percorso->alunno));
        $percorso->update(['chiuso_il' => null, 'riconosciuto' => true]);
        $this->fsl->aggiornaPercorso($percorso);

        return $this->fatto('Percorso riaperto.');
    }

    /** Valutazione del percorso da parte dello studente (art. 4, comma 8, D.I. 195/2017). */
    public function parere(Request $request, Percorso $percorso)
    {
        $this->consenti($this->eStudente($request, $percorso));
        abort_if($percorso->dal > today(), 422, 'Il percorso non è ancora iniziato.');
        $percorso->update($request->validate(['voto_studente' => ['required', Rule::in(array_keys(Percorso::PARERI))], 'parere_studente' => 'nullable|string|max:2000']));

        return $this->fatto('Grazie: il tuo parere è stato registrato.');
    }
}
