<?php

namespace App\Http\Controllers;

use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Materia;
use App\Models\Periodo;
use App\Models\Scrutinio;
use App\Models\User;
use App\Models\Voto;
use App\Services\EsportaTabella;
use App\Support\GrigliaVoti;
use App\Support\Valutazione;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class VotoController extends Controller
{
    public function index(Request $request)
    {
        $u = $request->user();

        return view('voti.index', [
            'cattedre' => $u->cattedreAttive()->filter(fn ($c) => $c->materia->conVoto()),
            'classi' => Classe::correnti()->get()->filter(fn ($c) => $u->vedeVotiClasse($c)),
        ]);
    }

    private function accesso(Request $request, Cattedra $cattedra): bool
    {
        $scrive = $request->user()->cattedreAttive()->contains('id', $cattedra->id);
        $this->consenti($scrive || $request->user()->vedeVotiClasse($cattedra->classe));

        return $scrive;
    }

    private function periodo(Request $request): Periodo
    {
        $periodi = anno_corrente()?->periodi ?? collect();
        abort_if($periodi->isEmpty(), 422, 'Definire i periodi dell\'anno scolastico.');

        return $periodi->firstWhere('id', $request->integer('periodo')) ?? Periodo::per(today()) ?? $periodi->last();
    }

    private function voti(Cattedra $cattedra, Periodo $p)
    {
        return Voto::with(['classe', 'docente', 'alunno'])->where('classe_id', $cattedra->classe_id)->where('materia_id', $cattedra->materia_id)
            ->whereBetween('data', [$p->inizio->format('Y-m-d'), $p->fine->format('Y-m-d')])->orderBy('data')->orderBy('id')->get()->groupBy('alunno_id');
    }

    public function show(Request $request, Cattedra $cattedra)
    {
        $scrive = $this->accesso($request, $cattedra);
        $periodi = anno_corrente()?->periodi ?? collect();
        abort_if($periodi->isEmpty(), 422, 'Definire i periodi dell\'anno scolastico.');

        return view('voti.show', [
            'cattedra' => $cattedra, 'alunni' => $cattedra->alunniIl(),
            'griglie' => $periodi->map(fn ($p) => [
                'griglia' => new GrigliaVoti($p, $this->voti($cattedra, $p)->flatten(1)), 'chiuso' => $chiuso = $this->bloccato($cattedra->classe_id, $p),
                'scrive' => $scrive && ! $chiuso && $p->inizio <= today(), 'data' => min(today(), $p->fine)->format('Y-m-d'),
            ])->all(),
        ]);
    }

    public function esporta(Request $request, Cattedra $cattedra, string $formato, EsportaTabella $esporta)
    {
        $this->accesso($request, $cattedra);
        $p = $this->periodo($request);
        $voti = $this->voti($cattedra, $p);

        return $esporta->risposta($formato, "Voti {$cattedra->classe->nome} {$cattedra->materia_gruppo} {$p->nome}", ['Studente', 'Voti', 'Media'],
            $cattedra->alunniIl()->map(function ($a) use ($voti, $cattedra) {
                $v = $voti[$a->id] ?? collect();

                return [$a->nominativo, $v->map(fn ($x) => $x->testo.' ('.$x->data->format('d/m').')')->join('; '), Valutazione::mediaTesto(Valutazione::media($v), $cattedra->classe->ordine, $cattedra->materia->tipo)];
            }));
    }

    private function bloccato(int $classeId, ?Periodo $p): bool
    {
        return $p !== null && Scrutinio::where('classe_id', $classeId)->where('periodo_id', $p->id)->where('stato', 'chiuso')->exists();
    }

    private function controllaData(int $classeId, string $data): void
    {
        $p = Periodo::per($data);
        if (! $p) {
            throw ValidationException::withMessages(['data' => 'La data non rientra in un periodo dell\'anno scolastico.']);
        }
        if ($this->bloccato($classeId, $p)) {
            throw ValidationException::withMessages(['data' => "Lo scrutinio del periodo \"{$p->nome}\" è chiuso: i voti non si possono modificare."]);
        }
    }

    private function interpreta(string $testo, string $ordine, int $materia): array
    {
        $codice = strtoupper(trim($testo));
        if (isset(config('registro.codici_voto')[$codice])) {
            return ['valore' => null, 'codice' => $codice];
        }
        $valore = Valutazione::interpreta($testo);
        $scala = Valutazione::scala($ordine, Materia::tipoDi($materia));
        if (! isset($scala[1]) && ($valore === null || ! isset($scala[(int) $valore]) || $valore !== floor($valore))) {
            throw ValidationException::withMessages(['voto' => 'Scegli un giudizio: '.implode(', ', $scala).'.']);
        }
        if ($valore === null) {
            throw ValidationException::withMessages(['voto' => "Voto non riconosciuto: \"$testo\". Valori ammessi: da 1 a 10 (anche 7+, 6-, 7½ o 7,5) oppure ".implode(', ', array_keys(config('registro.codici_voto'))).'.']);
        }

        return ['valore' => $valore, 'codice' => null];
    }

    public function store(Request $request, Cattedra $cattedra)
    {
        $this->consenti($request->user()->cattedreAttive()->contains('id', $cattedra->id) && $cattedra->materia->conVoto());
        // Una casella della griglia manda un solo voto.
        if ($id = $request->integer('alunno_id')) {
            $request->merge(['voti' => [$id => $request->boolean('senza_voto') ? 'NV' : $request->input('voto')], 'commenti' => [$id => $request->input('commento')]]);
            if (blank($request->input("voti.$id"))) {
                throw ValidationException::withMessages(['voto' => 'Scegli il voto, oppure segna "Senza voto".']);
            }
        }
        $n = $this->registra($request->user(), $cattedra, $request->all())->count();
        if (! $n) {
            return back()->withInput()->withErrors('Inserisci almeno un voto.');
        }

        return $this->fatto($n === 1 ? 'Voto registrato.' : "$n voti registrati.");
    }

    /**
     * Registra i voti di una cattedra, con tutti i controlli: vale per la griglia e per la classe virtuale.
     *
     * @return Collection<int, Voto>
     */
    public function registra(User $u, Cattedra $cattedra, array $dati): Collection
    {
        $this->consenti($u->cattedreAttive()->contains('id', $cattedra->id) && $cattedra->materia->conVoto());
        $dati = validator($dati, [
            'data' => 'required|date|before_or_equal:today',
            'tipo' => ['required', Rule::in(array_keys(config('registro.tipi_voto')))],
            'peso' => 'required|integer|between:0,100',
            'descrizione' => 'nullable|string|max:255',
            'voti' => 'required|array',
            'voti.*' => 'nullable|string|max:5',
            'commenti.*' => 'nullable|string|max:1000',
            'colonna' => 'nullable|integer|between:1,60',
            'nota_interna' => 'nullable|string|max:1000',
        ])->validate();
        $this->controllaData($cattedra->classe_id, $dati['data']);
        $iscritti = $cattedra->alunniIl($dati['data'])->pluck('id')->all();
        $righe = [];
        foreach (array_filter($dati['voti'], fn ($v) => trim((string) $v) !== '') as $id => $testo) {
            abort_unless(in_array((int) $id, $iscritti, true), 422);
            $righe[] = $this->interpreta($testo, $cattedra->classe->ordine, $cattedra->materia_id) + [
                'alunno_id' => $id, 'classe_id' => $cattedra->classe_id, 'materia_id' => $cattedra->materia_id, 'docente_id' => $u->docente->id,
                'data' => $dati['data'], 'tipo' => $dati['tipo'], 'peso' => $dati['peso'], 'descrizione' => $dati['descrizione'] ?? null, 'commento' => $dati['commenti'][$id] ?? null,
                'colonna' => $this->casella($cattedra, (int) $id, $dati), 'nota_interna' => $dati['nota_interna'] ?? null,
            ];
        }

        return DB::transaction(fn () => collect($righe)->map(fn ($r) => Voto::create($r)));
    }

    /** La colonna scelta, se nel frattempo non è stata occupata: altrimenti la decide il modello. */
    private function casella(Cattedra $cattedra, int $alunno, array $dati): ?int
    {
        $p = Periodo::per($dati['data']);
        $occupata = ! empty($dati['colonna']) && Voto::where(['alunno_id' => $alunno, 'classe_id' => $cattedra->classe_id, 'materia_id' => $cattedra->materia_id, 'tipo' => $dati['tipo'], 'colonna' => $dati['colonna']])
            ->whereBetween('data', [$p->inizio->format('Y-m-d'), $p->fine->format('Y-m-d')])->exists();

        return empty($dati['colonna']) || $occupata ? null : (int) $dati['colonna'];
    }

    private function modificabile(Request $request, Voto $voto): void
    {
        $u = $request->user();
        $this->consenti($u->dirigente() || $u->insegnaMateria($voto->classe, $voto->materia_id, null, $voto->alunno));
        if ($u->dirigente()) {
            return;
        }
        $this->controllaData($voto->classe_id, $voto->data->format('Y-m-d'));
        if (! $u->modificaVoto($voto)) {
            throw ValidationException::withMessages(['voto' => 'Sono passati più di '.Voto::giorniModifica().' giorni dall\'inserimento: il voto può essere modificato solo dal dirigente scolastico.']);
        }
    }

    public function edit(Request $request, Voto $voto)
    {
        $this->modificabile($request, $voto);

        return view('voti.form', ['voto' => $voto]);
    }

    public function update(Request $request, Voto $voto)
    {
        $this->correggi($request, $voto, $request->all());

        return $this->fatto('Voto modificato.', 'voti.show', $this->paginaVoti($request, $voto));
    }

    /** Corregge un voto entro i termini, anche dalla classe virtuale. */
    public function correggi(Request $request, Voto $voto, array $dati): void
    {
        $this->modificabile($request, $voto);
        $dati = validator($dati, [
            'voto' => 'required|string|max:5', 'data' => 'required|date|before_or_equal:today',
            'tipo' => ['required', Rule::in(array_keys(config('registro.tipi_voto')))], 'peso' => 'required|integer|between:0,100',
            'descrizione' => 'nullable|string|max:255', 'commento' => 'nullable|string|max:1000', 'nota_interna' => 'nullable|string|max:1000',
        ])->validate() + ['recuperato' => filter_var($dati['recuperato'] ?? false, FILTER_VALIDATE_BOOLEAN)];
        if ($request->user()->dirigente()) {
            abort_unless(Periodo::per($dati['data']), 422, 'La data non rientra in un periodo dell\'anno scolastico.');
        } else {
            $this->controllaData($voto->classe_id, $dati['data']);
        }
        $valori = $this->interpreta($dati['voto'], $voto->classe->ordine, $voto->materia_id);
        unset($dati['voto']);
        $voto->update($dati + $valori);
    }

    public function destroy(Request $request, Voto $voto)
    {
        $this->modificabile($request, $voto);
        $voto->delete();

        return $this->fatto('Voto eliminato.', 'voti.show', $this->paginaVoti($request, $voto));
    }

    /** Torna all'elenco dei voti della materia; il dirigente non ha cattedre proprie e usa quella della classe. */
    private function paginaVoti(Request $request, Voto $voto): array
    {
        $sua = fn ($c) => $c->classe_id === $voto->classe_id && $c->materia_id === $voto->materia_id && $c->riguarda($voto->alunno);
        $cattedra = $request->user()->cattedreAttive()->first($sua) ?? Cattedra::where('classe_id', $voto->classe_id)->where('materia_id', $voto->materia_id)->get()->sortByDesc($sua)->firstOrFail();

        return [$cattedra, 'periodo' => Periodo::per($voto->data)?->id];
    }

    /** Quadro delle medie per coordinatore e dirigenza. */
    public function classe(Request $request, Classe $classe)
    {
        $this->consenti($request->user()->vedeVotiClasse($classe));
        $p = $this->periodo($request);
        $voti = Voto::where('classe_id', $classe->id)->whereBetween('data', [$p->inizio->format('Y-m-d'), $p->fine->format('Y-m-d')])->get()
            ->groupBy(['alunno_id', 'materia_id'])->map(fn ($m) => $m->map(fn ($v) => Valutazione::media($v)));

        return view('voti.classe', ['classe' => $classe, 'periodo' => $p, 'materie' => $classe->materie(), 'alunni' => $classe->alunniIl(), 'medie' => $voti,
            'cattedre' => $classe->cattedre()->with(['materia', 'docente'])->get()->filter(fn ($c) => $c->materia->conVoto())->sortBy('materia.ordine')]);
    }
}
