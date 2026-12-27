<?php

namespace App\Http\Controllers;

use App\Models\Chiusura;
use App\Models\Classe;
use App\Models\EventoAgenda;
use App\Models\GruppoClasse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class AgendaController extends Controller
{
    public function index(Request $request)
    {
        $u = $request->user();
        $classi = Classe::correnti()->with('gruppi')->get();
        $mese = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->query('mese')) ? Carbon::parse($request->query('mese').'-01') : today()->startOfMonth();
        $classe = $classi->firstWhere('id', $request->integer('classe'));
        $filtro = $classe ? [$classe->id] : ($u->insegnante() ? $u->cattedreAttive()->pluck('classe_id')->merge($u->classiCoordinate()->pluck('id'))->unique()->all() : $classi->pluck('id')->all());
        $da = $mese->copy()->startOfWeek();
        $a = $mese->copy()->endOfMonth()->endOfWeek();

        return view('agenda.index', [
            'classi' => $classi, 'classe' => $classe, 'mese' => $mese, 'da' => $da, 'a' => $a,
            'eventi' => EventoAgenda::with(['classe', 'materia', 'autore', 'elemento.corso.persone'])->whereIn('classe_id', $filtro)->whereBetween('data', [$da->format('Y-m-d'), $a->format('Y-m-d')])
                ->when($request->query('tipo'), fn ($q, $t) => $q->where('tipo', $t))->orderBy('data')->orderBy('ora')->get()->groupBy(fn ($e) => $e->data->format('Y-m-d')),
            'chiusure' => Chiusura::where('al', '>=', $da->format('Y-m-d'))->where('dal', '<=', $a->format('Y-m-d'))->get(),
            'cattedre' => $u->cattedreAttive(),
        ]);
    }

    /**
     * Compiti e verifiche: solo chi ha la materia assegnata in quella classe.
     * Comunicazioni: qualunque docente (o la dirigenza) su qualunque classe.
     */
    public function store(Request $request)
    {
        $u = $request->user();
        $this->consenti($u->insegnante() || $u->dirigenza());
        $dati = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(config('registro.tipi_evento')))],
            'data' => 'required|date|after_or_equal:'.anno_corrente()?->inizio->format('Y-m-d').'|before_or_equal:'.anno_corrente()?->fine->format('Y-m-d'),
            'ora' => 'nullable|exists:ore_lezione,numero',
            'titolo' => 'required|string|max:160',
            'descrizione' => 'nullable|string|max:20000',
            'cattedra_id' => 'required_unless:tipo,comunicazione|nullable|integer',
            'classi' => 'required_if:tipo,comunicazione|nullable|array',
            'classi.*' => fn ($a, $v, $no) => (GruppoClasse::daScelta($v)[0] ?? null)?->anno_scolastico_id === anno_corrente()?->id || $no('La classe scelta non esiste.'),
        ], ['cattedra_id.required_unless' => 'Scegli la classe e la materia.', 'classi.required_if' => 'Scegli almeno una classe.']);
        $base = array_intersect_key($dati, array_flip(['tipo', 'data', 'ora', 'titolo', 'descrizione'])) + ['autore_id' => $u->id];
        if ($dati['tipo'] === 'comunicazione') {
            $scelte = collect(array_unique($dati['classi']))->map(fn ($v) => GruppoClasse::daScelta($v));
            foreach ($scelte as [$classe, $gruppo]) {
                // Il gruppo di una classe già scelta per intero riceverebbe due volte la stessa comunicazione.
                if (! $gruppo || ! $scelte->contains(fn ($s) => $s[1] === null && $s[0]->is($classe))) {
                    EventoAgenda::create($base + ['classe_id' => $classe->id, 'gruppo_id' => $gruppo?->id]);
                }
            }
        } else {
            $cattedra = $u->cattedreAttive()->firstWhere('id', (int) $dati['cattedra_id']);
            $this->consenti($cattedra !== null);
            EventoAgenda::create($base + ['classe_id' => $cattedra->classe_id, 'gruppo_id' => $cattedra->gruppo_id, 'materia_id' => $cattedra->sostegno() ? null : $cattedra->materia_id]);
        }

        return $this->fatto('Evento inserito in agenda.');
    }

    private function proprio(Request $request, EventoAgenda $evento): void
    {
        abort_if($evento->elemento_id !== null, 422, 'Questo impegno nasce da un compito della classe virtuale: si modifica da lì.');
        $this->consenti($evento->autore_id === $request->user()->id || $request->user()->dirigenza());
    }

    public function edit(Request $request, EventoAgenda $evento)
    {
        $this->proprio($request, $evento);

        return view('agenda.form', ['evento' => $evento]);
    }

    public function update(Request $request, EventoAgenda $evento)
    {
        $this->proprio($request, $evento);
        $evento->update($request->validate(['data' => 'required|date', 'ora' => 'nullable|exists:ore_lezione,numero', 'titolo' => 'required|string|max:160', 'descrizione' => 'nullable|string|max:20000']));

        return $this->fatto('Evento aggiornato.', 'agenda.index', ['mese' => $evento->data->format('Y-m')]);
    }

    public function destroy(Request $request, EventoAgenda $evento)
    {
        $this->proprio($request, $evento);
        $evento->delete();

        return $this->fatto('Evento eliminato.', 'agenda.index');
    }
}
