<?php

namespace App\Http\Controllers;

use App\Models\Alunno;
use App\Models\AttivitaSostegno;
use App\Models\Cattedra;
use App\Models\OraLezione;
use App\Models\User;
use App\Support\Valutazione;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Registro di sostegno. Chi è seguito è un dato riservato: lo conoscono i docenti della classe e la dirigenza;
 * la segreteria assegna gli alunni ma non legge il diario; le altre famiglie non vedono né firme né docenti di sostegno.
 */
class SostegnoController extends Controller
{
    /** Alunni seguiti, in base alle cattedre di sostegno attive; per la dirigenza quelli di tutta la scuola. */
    private function seguiti(User $u): Collection
    {
        $cattedre = $u->dirigenza()
            ? Cattedra::with(['classe', 'materia', 'docente'])->whereRelation('classe', 'anno_scolastico_id', anno_corrente()?->id)->where(fn ($q) => $q->where('tipo', 'sostegno')->orWhereRelation('materia', 'tipo', 'sostegno'))->get()
            : $u->cattedreSostegno()->each->load('docente');

        return $cattedre->each->load('alunniSeguiti')->flatMap(fn ($c) => $c->alunniSeguiti->map(fn ($a) => ['alunno' => $a, 'classe' => $c->classe, 'docente' => $c->docente]))
            ->sortBy(fn ($r) => $r['classe']->nome.$r['alunno']->nominativo)->values();
    }

    /** Scrive il diario solo il docente di sostegno dell'alunno (o chi lo supplisce). */
    private function scrive(User $u, Alunno $alunno): bool
    {
        return $u->cattedreSostegno()->contains(fn ($c) => $c->classe_id === $alunno->classe?->id && $c->alunniSeguiti->contains($alunno));
    }

    public function index(Request $request)
    {
        $u = $request->user();
        $this->consenti($u->dirigenza() || $u->cattedreSostegno()->isNotEmpty());
        $righe = $this->seguiti($u);

        return view('sostegno.index', [
            'righe' => $righe,
            'attivita' => AttivitaSostegno::whereIn('alunno_id', $righe->pluck('alunno.id'))->selectRaw('alunno_id, count(*) as n, max(data) as ultima')->groupBy('alunno_id')->toBase()->get()->keyBy('alunno_id'),
        ]);
    }

    public function show(Request $request, Alunno $alunno)
    {
        $u = $request->user();
        $this->consenti($u->vedeSostegno($alunno) && $alunno->classe && ($alunno->cattedreSostegno()->exists() || $alunno->attivitaSostegno()->exists()));
        $classe = $alunno->classe;

        return view('sostegno.show', [
            'alunno' => $alunno, 'classe' => $classe, 'scrive' => $this->scrive($u, $alunno),
            // I voti di tutte le materie servono a chi segue l'alunno; gli altri docenti vedono i propri nel registro voti.
            'periodi' => $this->scrive($u, $alunno) || $u->vedeVotiClasse($classe) ? $this->voti($alunno, $classe) : null,
            'attivita' => $alunno->attivitaSostegno()->with('docente')->orderByDesc('data')->orderByDesc('ora')->paginate(25),
            'docenti' => $alunno->cattedreSostegno()->with('docente')->where('classe_id', $classe->id)->get()->pluck('docente.nominativo')->unique(),
            'ore' => OraLezione::orderBy('numero')->pluck('numero')->mapWithKeys(fn ($n) => [$n => $n.'ª']),
        ]);
    }

    private function voti(Alunno $alunno, $classe): Collection
    {
        return (anno_corrente()?->periodi ?? collect())->map(fn ($p) => ['periodo' => $p,
            'materie' => $alunno->voti()->with(['materia', 'classe', 'docente'])->whereIn('classe_id', $classe->dellAnno())->whereBetween('data', [$p->inizio->format('Y-m-d'), $p->fine->format('Y-m-d')])->orderBy('data')->get()
                ->groupBy('materia_id')->map(fn ($v) => ['materia' => $v[0]->materia, 'voti' => $v, 'media' => Valutazione::media($v)])->sortBy('materia.ordine')]);
    }

    private function valida(Request $request): array
    {
        $anno = anno_corrente();

        return $request->validate([
            'data' => 'required|date|before_or_equal:today|after_or_equal:'.$anno?->inizio->format('Y-m-d'),
            'ora' => 'nullable|exists:ore_lezione,numero',
            'testo' => 'required|string|max:3000',
        ]) + ['ora' => null, 'visibile_famiglia' => $request->boolean('visibile_famiglia')];
    }

    public function store(Request $request, Alunno $alunno)
    {
        $this->consenti($this->scrive($request->user(), $alunno));
        $alunno->attivitaSostegno()->create($this->valida($request) + ['classe_id' => $alunno->classe->id, 'docente_id' => $request->user()->docente->id]);

        return $this->fatto('Attività registrata nel diario.');
    }

    private function propria(Request $request, AttivitaSostegno $attivita): void
    {
        $this->consenti($request->user()->insegnante() && $attivita->docente_id === $request->user()->docente->id);
    }

    public function update(Request $request, AttivitaSostegno $attivita)
    {
        $this->propria($request, $attivita);
        $attivita->update($this->valida($request));

        return $this->fatto('Attività aggiornata.');
    }

    public function destroy(Request $request, AttivitaSostegno $attivita)
    {
        $this->propria($request, $attivita);
        $attivita->delete();

        return $this->fatto('Attività eliminata.');
    }

    public function stampa(Request $request, Alunno $alunno)
    {
        $this->consenti($request->user()->dirigenza() || $this->scrive($request->user(), $alunno));

        return Pdf::loadView('pdf.sostegno', ['alunno' => $alunno, 'classe' => $alunno->classe, 'attivita' => $alunno->attivitaSostegno()->with('docente')->where('classe_id', $alunno->classe?->id)->orderBy('data')->orderBy('ora')->get()])
            ->download('registro-sostegno-'.Str::slug($alunno->nominativo).'.pdf');
    }

    /* ---------- Assegnazione degli alunni alla cattedra (dirigenza e segreteria) ---------- */

    public function alunni(Cattedra $cattedra)
    {
        abort_unless($cattedra->sostegno(), 404);

        return view('sostegno.alunni', ['cattedra' => $cattedra->load(['docente', 'classe', 'alunniSeguiti']), 'alunni' => $cattedra->classe->alunniIl()]);
    }

    public function assegna(Request $request, Cattedra $cattedra)
    {
        abort_unless($cattedra->sostegno(), 404);
        $scelti = $request->validate(['alunni' => 'nullable|array', 'alunni.*' => 'integer'])['alunni'] ?? [];
        $cattedra->alunniSeguiti()->sync($cattedra->classe->alunniIl()->pluck('id')->intersect($scelti));

        return $this->fatto('Studenti seguiti aggiornati.', 'cattedre.index');
    }
}
