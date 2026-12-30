<?php

namespace App\Services\Azioni;

use App\Models\Lezione;
use App\Models\Materiale;
use Illuminate\Http\Request;

/** Materiali didattici condivisi dal docente. Vale per le pagine e per le API. */
class Materiali extends Azione
{
    public function index(Request $request): array
    {
        $cattedre = $request->user()->cattedreAttive();

        return ['cattedre' => $cattedre, 'materiali' => Materiale::with(['classe', 'materia', 'allegati'])->where('docente_id', $request->user()->docente->id)->orderByDesc('id')->paginate(20)];
    }

    public function store(Request $request): Esito
    {
        $dati = $request->validate([
            'cattedra_id' => 'required_without:lezione_id|integer', 'lezione_id' => 'nullable|integer', 'titolo' => 'required|string|max:160', 'descrizione' => 'nullable|string|max:3000',
            'link' => 'nullable|url:http,https|max:255', 'allegati' => 'nullable|array|max:10', 'allegati.*' => self::REGOLE_FILE,
        ]);
        $u = $request->user();
        $lezione = isset($dati['lezione_id']) ? Lezione::where('docente_id', $u->docente->id)->find($dati['lezione_id']) : null;
        $this->consenti($lezione || ! isset($dati['lezione_id']));
        // Da una lezione firmata si ricava la cattedra: con più gruppi vale quello della firma.
        $c = $lezione
            ? $u->cattedreAttive()->where('classe_id', $lezione->classe_id)->where('materia_id', $lezione->materia_id)->sortByDesc(fn ($x) => $x->gruppo_id === $lezione->gruppo_id)->first()
            : $u->cattedreAttive()->firstWhere('id', (int) $dati['cattedra_id']);
        $this->consenti($c !== null);
        $m = Materiale::create(['classe_id' => $c->classe_id, 'gruppo_id' => $c->gruppo_id, 'materia_id' => $c->materia_id, 'docente_id' => $request->user()->docente->id, 'titolo' => $dati['titolo'], 'descrizione' => $dati['descrizione'] ?? null, 'link' => $dati['link'] ?? null, 'lezione_id' => $lezione?->id]);
        $this->allega($request, $m);

        return $this->fatto('Materiale condiviso.');
    }

    public function destroy(Request $request, Materiale $materiale): Esito
    {
        $this->consenti($materiale->docente_id === $request->user()->docente->id);
        $this->eliminaAllegati($materiale);
        $materiale->delete();

        return $this->fatto('Materiale eliminato.');
    }
}
