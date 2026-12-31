<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Models\Materia;
use App\Models\Recuperi\InCorso;
use App\Models\Scrutinio;
use App\Models\ScrutinioVoto;
use App\Models\User;
use App\Support\Valutazione;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Recuperi delle insufficienze dei periodi non finali, verificati dal docente nelle ore di lezione. */
class RecuperoInCorsoController extends Controller
{
    /** Vedono tutto dirigenza e segreteria, il coordinatore la sua classe, ogni docente la sua materia e i suoi alunni. */
    private function vede(User $u, ScrutinioVoto $v): bool
    {
        return $u->gestione() || $u->coordina($v->scrutinio->classe) || $u->proponeMateria($v->scrutinio->classe, $v->materia_id, $v->alunno);
    }

    /** Scrive il docente della materia, o chi lo supplisce, e la dirigenza. */
    private function scrive(User $u, ScrutinioVoto $v): bool
    {
        return $u->dirigenza() || $u->proponeMateria($v->scrutinio->classe, $v->materia_id, $v->alunno);
    }

    /** Insufficienze degli scrutini chiusi, esclusi quelli finali. */
    private function insufficienze(User $u, ?Scrutinio $s = null, ?Materia $m = null): Collection
    {
        $scrutini = Scrutinio::whereIn('classe_id', Classe::correnti()->reorder()->select('id'))->where('stato', 'chiuso')->whereHas('periodo', fn ($q) => $q->where('finale', false));

        return ScrutinioVoto::with(['materia', 'alunno', 'recuperoInCorso.autore', 'scrutinio' => fn ($q) => $q->with(['classe', 'periodo'])])
            ->whereIn('scrutinio_id', $scrutini->when($s, fn ($q) => $q->whereKey($s->id))->select('id'))
            ->when($m, fn ($q) => $q->where('materia_id', $m->id))->where('definitivo', '<', 6)->get()
            ->filter(fn ($v) => $v->insufficiente() && $this->vede($u, $v))->values();
    }

    public function index(Request $request)
    {
        $u = $request->user();
        $this->consenti($u->gestione() || $u->insegnante());
        $voti = $this->insufficienze($u);
        $classi = $voti->pluck('scrutinio.classe')->unique('id')->sortBy([['ordine', 'asc'], ['anno', 'asc'], ['sezione', 'asc']]);
        $gruppi = $voti->when($request->integer('classe'), fn ($v, $id) => $v->where('scrutinio.classe_id', $id))
            ->groupBy(fn ($v) => $v->scrutinio_id.'-'.$v->materia_id)
            ->map(fn ($g) => ['scrutinio' => $g[0]->scrutinio, 'materia' => $g[0]->materia, 'studenti' => $g->count(),
                'fatti' => $g->filter->recuperoInCorso->count(), 'recuperati' => $g->filter(fn ($v) => $v->recuperoInCorso?->recuperata())->count()])
            ->sortBy(fn ($g) => sprintf('%s-%d-%s-%s', $g['scrutinio']->classe->ordine, $g['scrutinio']->classe->anno, $g['scrutinio']->classe->sezione, $g['materia']->nome))->values();

        return view('recuperi.in-corso', ['gruppi' => $gruppi, 'classi' => $classi, 'periodi' => $gruppi->pluck('scrutinio.periodo_id')->unique()->count()]);
    }

    public function show(Request $request, Scrutinio $scrutinio, Materia $materia)
    {
        $voti = $this->insufficienze($request->user(), $scrutinio, $materia)->sortBy(fn ($v) => $v->alunno->nominativo);
        $this->consenti($voti->isNotEmpty());

        return view('recuperi.in-corso-materia', [
            'scrutinio' => $scrutinio, 'materia' => $materia, 'voti' => $voti, 'scala' => Valutazione::scala($scrutinio->classe->ordine, $materia->tipo),
            'scrivibili' => $this->finito($scrutinio) ? [] : $voti->filter(fn ($v) => $this->scrive($request->user(), $v))->pluck('id')->all(), 'finito' => $this->finito($scrutinio),
        ]);
    }

    /** Dopo lo scrutinio finale i recuperi del periodo precedente restano come sono. */
    private function finito(Scrutinio $s): bool
    {
        return Scrutinio::where(['classe_id' => $s->classe_id, 'stato' => 'chiuso'])->whereHas('periodo', fn ($q) => $q->where('finale', true))->exists();
    }

    public function update(Request $request, Scrutinio $scrutinio, Materia $materia)
    {
        $voti = $this->insufficienze($request->user(), $scrutinio, $materia)->filter(fn ($v) => $this->scrive($request->user(), $v))->keyBy('id');
        $this->consenti($voti->isNotEmpty());
        abort_if($this->finito($scrutinio), 422, 'Lo scrutinio finale è chiuso.');
        $dati = $request->validate([
            'righe' => 'required|array', 'righe.*.voto' => ['nullable', 'required_with:righe.*.data,righe.*.nota,righe.*.prova', Rule::in(array_keys(Valutazione::scala($scrutinio->classe->ordine, $materia->tipo)))],
            'righe.*.data' => ['nullable', 'date', 'before_or_equal:today', 'after_or_equal:'.$scrutinio->periodo->inizio->format('Y-m-d')],
            'righe.*.prova' => ['nullable', Rule::in(array_keys(config('registro.tipi_prova')))], 'righe.*.nota' => 'nullable|string|max:500',
        ], ['righe.*.voto.required_with' => 'Per ogni prova inserita scrivi anche il voto.', 'righe.*.data.before_or_equal' => 'La data della prova non può essere futura.']);
        DB::transaction(function () use ($dati, $voti, $request) {
            foreach ($dati['righe'] as $id => $r) {
                if (! $v = $voti->get($id)) {
                    continue;
                }
                if (($r['voto'] ?? null) === null) {
                    $v->recuperoInCorso?->delete();

                    continue;
                }
                $x = $v->recuperoInCorso ?? new InCorso(['scrutinio_voto_id' => $v->id]);
                $x->fill(['voto' => $r['voto'], 'data' => $r['data'] ?? $x->data ?? today(), 'prova' => $r['prova'] ?? null, 'nota' => $r['nota'] ?? null]);
                if ($x->isDirty()) {
                    $x->fill(['autore_id' => $request->user()->id])->save();
                }
            }
        });

        return $this->fatto('Recuperi salvati.');
    }
}
