<?php

namespace App\Http\Controllers;

use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\Classe;
use App\Models\FormazioneLavoro;
use App\Models\Fsl\Obiettivo;
use App\Models\Fsl\Percorso;
use App\Models\GruppoClasse;
use App\Models\Incarico;
use App\Models\Indirizzo;
use App\Services\EsportaTabella;
use App\Services\ScuolaLavoro;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Ore di formazione scuola-lavoro (ex PCTO): riepilogo per classe, dettaglio dello studente, monte ore. */
class ScuolaLavoroController extends Controller
{
    public function __construct(private ScuolaLavoro $fsl) {}

    /** Classi seguite; la dirigenza e i referenti di istituto vedono tutte le classi, anche degli anni passati. */
    public function index(Request $request)
    {
        $u = $request->user();
        if ($u->famiglia()) {
            $figli = $u->alunniSeguiti()->filter(fn ($a) => $this->fsl->alunno($a) !== null)->values();
            if ($figli->count() === 1) {
                return redirect()->route('scuola-lavoro.alunno', $figli[0]);
            }

            return view('scuola-lavoro.figli', ['figli' => $figli]);
        }
        [$classi, $anno] = $this->classi($request);
        $tutor = $u->insegnante() ? Percorso::where('tutor_id', $u->docente->id)->whereNull('chiuso_il')->count() : 0;
        $this->consenti($u->gestisceFsl() || $classi->isNotEmpty() || $tutor > 0);
        $righe = $this->fsl->sintesi($classi);

        return view('scuola-lavoro.index', ['righe' => $righe, 'tutte' => $u->gestisceFsl(), 'anno' => $anno, 'anni' => $u->gestisceFsl() ? AnnoScolastico::orderByDesc('inizio')->pluck('nome', 'id') : collect(), 'tutor' => $tutor,
            'referenti' => Incarico::attivi()->with('user')->where('tipo', 'fsl_istituto')->get()->map(fn ($i) => $i->user->nominativo)]);
    }

    /** @return array{0: Collection<int, Classe>, 1: ?AnnoScolastico} */
    private function classi(Request $request): array
    {
        $u = $request->user();
        $anno = anno_corrente();
        if ($u->gestisceFsl() && ($id = $request->integer('anno')) && $id !== $anno?->id) {
            $anno = AnnoScolastico::findOrFail($id);

            return [Classe::where('anno_scolastico_id', $id)->where('ordine', 'secondo_grado')->with(['indirizzoStudio', 'coordinatore', 'annoScolastico'])->orderBy('anno')->orderBy('sezione')->get()->filter(fn ($c) => $this->fsl->nelTriennio($c))->values(), $anno];
        }

        return [$u->classiFsl(), $anno];
    }

    public function esporta(Request $request, string $formato, EsportaTabella $esporta)
    {
        [$classi, $anno] = $this->classi($request);
        $this->consenti($classi->isNotEmpty());

        return $esporta->risposta($formato, 'Formazione scuola-lavoro '.$anno?->nome, ['Classe', 'Coordinatore', 'Referenti', 'Monte ore', 'Studenti', 'Completi', 'Indietro', 'Media %'],
            $this->fsl->sintesi($classi)->map(fn ($r) => [$r['classe']->nome, $r['classe']->coordinatore?->nominativo, $r['referenti']->join(', '), $r['ore']->join(' / '), $r['studenti'], $r['completi'], $r['indietro'], $r['media']]));
    }

    /** Tutte le attività, una riga per studente: serve anche per la piattaforma del Ministero, che si compila a parte. */
    public function dati(Request $request, string $formato, EsportaTabella $esporta)
    {
        $u = $request->user();
        [$classi, $anno] = $this->classi($request);
        $classi = $request->integer('classe') ? $classi->where('id', $request->integer('classe')) : $classi;
        $this->consenti($classi->isNotEmpty() && $formato !== 'pdf');
        // Il codice fiscale compare solo a chi lo vede già nelle anagrafiche.
        $cf = $u->gestione();

        return $esporta->risposta($formato, 'Attività di formazione scuola-lavoro '.$anno?->nome, [...($cf ? ['Codice fiscale'] : []), 'Cognome', 'Nome', 'Classe', 'Anno scolastico', 'Tipo', 'Attività', 'Struttura o ente', 'Codice fiscale struttura', 'Convenzione', 'Tutor interno', 'Tutor esterno', 'Dal', 'Al', 'Ore previste', 'Ore svolte', 'Conta nel monte ore'],
            $this->fsl->righe($classi->values(), $request->boolean('triennio') ? null : $anno)->map(fn ($f) => [...($cf ? [$f->alunno->codice_fiscale] : []), $f->alunno->cognome, $f->alunno->nome, $f->classe?->nome, $f->anno, FormazioneLavoro::TIPI[$f->tipo], $f->titolo, $f->ente,
                $f->percorso?->convenzione->struttura->codice_fiscale, $f->percorso?->convenzione->codice, $f->percorso?->tutor?->nominativo, $f->percorso?->tutor_esterno, $f->dal->format('d/m/Y'), $f->al->format('d/m/Y'), $f->percorso?->ore_previste, ScuolaLavoro::ore($f->minuti), $f->nel_triennio ? 'Sì' : 'No']));
    }

    // --- Monte ore

    public function minimi()
    {
        $anno = anno_corrente()?->id;
        $usati = Classe::where('anno_scolastico_id', $anno)->where('ordine', 'secondo_grado')->whereNotNull('indirizzo_id')->pluck('indirizzo_id')
            ->merge(GruppoClasse::whereHas('classe', fn ($q) => $q->where('anno_scolastico_id', $anno))->whereNotNull('indirizzo_id')->pluck('indirizzo_id'))->unique();

        return view('scuola-lavoro.minimi', ['indirizzi' => Indirizzo::whereIn('id', $usati)->orWhereNotNull('ore_fsl')->orderBy('id')->get()->filter(fn ($i) => $this->fsl->minimoDiLegge($i))->values(), 'fsl' => $this->fsl,
            'senza' => $this->fsl->classi()->filter(fn ($c) => ! $c->indirizzo_id && $c->gruppi->isEmpty())->map->nome]);
    }

    public function salvaMinimi(Request $request)
    {
        $ore = $request->validate(['ore' => 'required|array', 'ore.*' => 'nullable|integer|between:1,1000'])['ore'];
        foreach (Indirizzo::whereIn('id', array_keys($ore))->get() as $i) {
            $i->update(['ore_fsl' => (int) $ore[$i->id] === $this->fsl->minimoDiLegge($i) || ! $ore[$i->id] ? null : (int) $ore[$i->id]]);
        }

        return $this->fatto('Ore minime salvate: le percentuali sono già aggiornate.');
    }

    // --- Classe

    public function classe(Request $request, Classe $classe)
    {
        $u = $request->user();
        $this->consenti($u->gestisceFslClasse($classe));
        $classe->load(['indirizzoStudio', 'annoScolastico', 'coordinatore']);
        abort_unless($this->fsl->nelTriennio($classe), 404, 'La formazione scuola-lavoro riguarda gli ultimi tre anni.');
        $righe = $this->fsl->quadro(collect([$classe]))->first() ?? collect();

        return view('scuola-lavoro.classe', ['classe' => $classe, 'righe' => $righe, 'anni' => $righe->flatMap(fn ($r) => $r['anni']->keys())->unique()->sort()->values(), 'corrente' => $classe->anno_scolastico_id === anno_corrente()?->id,
            'referenti' => Incarico::attivi()->with('user')->where('tipo', 'fsl_classe')->where('classe_id', $classe->id)->get()->map(fn ($i) => $i->user->nominativo),
            'percorsi' => Percorso::with(['alunno', 'convenzione.struttura', 'documenti'])->whereNull('chiuso_il')->whereIn('alunno_id', $righe->pluck('alunno.id'))->orderBy('dal')->get()]);
    }

    public function esportaClasse(Request $request, Classe $classe, string $formato, EsportaTabella $esporta)
    {
        $this->consenti($request->user()->gestisceFslClasse($classe));
        $classe->load(['indirizzoStudio', 'annoScolastico', 'coordinatore']);
        if ($formato === 'pdf') {
            return $this->fsl->pdfClasse($classe)->download('scuola-lavoro-'.Str::slug($classe->nome).'.pdf');
        }
        $righe = $this->fsl->quadro(collect([$classe]))->first() ?? collect();
        $anni = $righe->flatMap(fn ($r) => $r['anni']->keys())->unique()->sort()->values();

        return $esporta->risposta($formato, "Formazione scuola-lavoro {$classe->nome} {$classe->annoScolastico->nome}", ['Studente', ...$anni->all(), 'Ore totali', 'Monte ore', '%', 'Ore mancanti', 'Situazione'],
            $righe->map(fn ($r) => [$r['alunno']->nominativo, ...$anni->map(fn ($a) => ScuolaLavoro::ore($r['anni'][$a] ?? 0)), ScuolaLavoro::ore($r['minuti']), $r['ore'], $r['percentuale'], ScuolaLavoro::ore($r['mancano']), ScuolaLavoro::STATI[$r['stato']]]));
    }

    private function regole(): array
    {
        return ['tipo' => ['required', Rule::in(array_keys(FormazioneLavoro::TIPI))], 'titolo' => 'required|string|max:160', 'ente' => 'nullable|string|max:160', 'dal' => 'required|date|after:2015-08-31', 'al' => 'required|date|after_or_equal:dal|before_or_equal:today',
            'ore' => ['required', 'numeric', 'between:0.25,500'], 'note' => 'nullable|string|max:200'];
    }

    private const MESSAGGI = ['al.before_or_equal' => 'Si registrano solo attività già concluse: la data di fine non può essere futura.', 'alunni.required' => 'Scegli almeno uno studente.', 'dal.after' => 'Controlla la data di inizio.'];

    private function esito(array $e): string
    {
        return ($e['create'] === 1 ? 'Ore registrate per uno studente.' : "Ore registrate per {$e['create']} studenti.")
            .($e['saltate'] ? " {$e['saltate']} avevano già questa attività e non sono cambiati." : '')
            .($e['fuori'] ? ' Le ore svolte prima del triennio restano visibili ma non contano nel monte ore.' : '');
    }

    /** Le stesse ore per più studenti della classe. */
    public function oreClasse(Request $request, Classe $classe)
    {
        $this->consenti($request->user()->gestisceFslClasse($classe));
        $dati = $request->validate($this->regole() + ['alunni' => 'required|array', 'alunni.*' => 'integer'], self::MESSAGGI);
        $ids = $classe->alunniIl()->pluck('id')->intersect($dati['alunni']);
        if ($ids->count() !== count(array_unique($dati['alunni']))) {
            return back()->withInput()->withErrors('Uno degli studenti scelti non è in questa classe.');
        }

        return $this->fatto($this->esito($this->fsl->aggiungi($ids, array_diff_key($dati, ['alunni' => 1]), $request->user())));
    }

    // --- Studente

    public function alunno(Request $request, Alunno $alunno)
    {
        $u = $request->user();
        $this->consenti($u->vedeFsl($alunno));
        $alunno->load(['iscrizioneCorrente.classe.indirizzoStudio', 'iscrizioneCorrente.gruppo.indirizzoStudio', 'formazioneLavoro' => fn ($q) => $q->with('classe')->orderByDesc('dal')]);

        return view('scuola-lavoro.alunno', ['alunno' => $alunno, 'situazione' => $this->fsl->alunno($alunno), 'gestisce' => $u->gestisceFslAlunno($alunno), 'fsl' => $this->fsl,
            'percorsi' => $alunno->percorsiFsl()->with(['convenzione.struttura', 'tutor', 'documenti', 'giornate'])->get()]);
    }

    public function oreAlunno(Request $request, Alunno $alunno)
    {
        $this->consenti($request->user()->gestisceFslAlunno($alunno));

        return $this->fatto($this->esito($this->fsl->aggiungi([$alunno->id], $request->validate($this->regole(), self::MESSAGGI), $request->user())));
    }

    private function modificabile(Request $request, FormazioneLavoro $ore): void
    {
        $this->consenti($request->user()->gestisceFslAlunno($ore->alunno));
        abort_if($ore->automatica(), 422, 'Queste ore arrivano da un\'attività o da un percorso: si correggono lì.');
    }

    public function aggiorna(Request $request, FormazioneLavoro $ore)
    {
        $this->modificabile($request, $ore);
        $ore->update($request->validate($this->regole(), self::MESSAGGI));

        return $this->fatto('Ore aggiornate.');
    }

    public function elimina(Request $request, FormazioneLavoro $ore)
    {
        $this->modificabile($request, $ore);
        $ore->delete();

        return $this->fatto('Ore eliminate.');
    }

    /** Monte ore di un solo studente, con il motivo; vuoto torna quello dell'indirizzo. */
    public function obiettivo(Request $request, Alunno $alunno)
    {
        $this->consenti($request->user()->gestisceFslAlunno($alunno));
        $dati = $request->validate(['ore' => 'nullable|integer|between:1,1000', 'motivo' => 'required_with:ore|nullable|string|max:200'], ['motivo.required_with' => 'Scrivi il motivo, per esempio la data del consiglio di classe.']);
        if (empty($dati['ore'])) {
            Obiettivo::firstWhere('alunno_id', $alunno->id)?->delete();

            return $this->fatto('Vale di nuovo il monte ore dell\'indirizzo.');
        }
        Obiettivo::updateOrCreate(['alunno_id' => $alunno->id], $dati + ['autore_id' => $request->user()->id]);

        return $this->fatto('Monte ore dello studente salvato.');
    }
}
