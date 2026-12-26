<?php

namespace App\Http\Controllers;

use App\Models\Materiale;
use Illuminate\Http\Request;

class MaterialeController extends Controller
{
    public function index(Request $request)
    {
        $cattedre = $request->user()->cattedreAttive();

        return view('materiali.index', ['cattedre' => $cattedre, 'materiali' => Materiale::with(['classe', 'materia', 'allegati'])->where('docente_id', $request->user()->docente->id)->orderByDesc('id')->paginate(20)]);
    }

    public function store(Request $request)
    {
        $dati = $request->validate([
            'cattedra_id' => 'required|integer', 'titolo' => 'required|string|max:160', 'descrizione' => 'nullable|string|max:3000',
            'link' => 'nullable|url:http,https|max:255', 'allegati' => 'nullable|array|max:10', 'allegati.*' => self::REGOLE_FILE,
        ]);
        $c = $request->user()->cattedreAttive()->firstWhere('id', (int) $dati['cattedra_id']);
        $this->consenti($c !== null);
        $m = Materiale::create(['classe_id' => $c->classe_id, 'gruppo_id' => $c->gruppo_id, 'materia_id' => $c->materia_id, 'docente_id' => $request->user()->docente->id, 'titolo' => $dati['titolo'], 'descrizione' => $dati['descrizione'] ?? null, 'link' => $dati['link'] ?? null]);
        $this->allega($request, $m);

        return $this->fatto('Materiale condiviso.');
    }

    public function destroy(Request $request, Materiale $materiale)
    {
        $this->consenti($materiale->docente_id === $request->user()->docente->id);
        $this->eliminaAllegati($materiale);
        $materiale->delete();

        return $this->fatto('Materiale eliminato.');
    }
}
