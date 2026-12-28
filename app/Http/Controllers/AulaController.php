<?php

namespace App\Http\Controllers;

use App\Models\Aula;
use App\Models\Classe;
use App\Models\Materia;
use App\Models\OrarioLezione;
use App\Models\Plesso;
use App\Services\EsportaTabella;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AulaController extends Controller
{
    public function index()
    {
        $ore = OrarioLezione::correnti()->whereNotNull('aula_id')->selectRaw('aula_id, count(distinct giorno * 100 + ora) as n')->groupBy('aula_id')->pluck('n', 'aula_id');

        return view('orario.aule', ['aule' => Aula::with(['materie', 'classi' => fn ($q) => $q->correnti()])->orderBy('tipo')->orderBy('nome')->get(), 'ore' => $ore] + $this->elenchi());
    }

    private function elenchi(): array
    {
        return ['materie' => Materia::orderBy('nome')->pluck('nome', 'id'), 'classi' => Classe::correnti()->get()->pluck('nome', 'id'), 'plessi' => Plesso::scelte()];
    }

    public function store(Request $request)
    {
        return $this->salva($request, new Aula);
    }

    public function update(Request $request, Aula $aula)
    {
        return $this->salva($request, $aula);
    }

    private function salva(Request $request, Aula $aula)
    {
        $dati = $request->validate([
            'nome' => ['required', 'string', 'max:60', Rule::unique('aule')->ignore($aula->id)],
            'tipo' => ['required', Rule::in(array_keys(config('registro.tipi_aula')))],
            'sede' => ['nullable', Rule::in(array_keys(Plesso::scelte($aula->sede)))], 'posti' => 'nullable|integer|between:1,1000', 'classi_insieme' => 'required|integer|between:1,10',
            'materie' => 'nullable|array', 'materie.*' => 'exists:materie,id', 'classi' => 'nullable|array', 'classi.*' => Rule::exists('classi', 'id')->where('anno_scolastico_id', anno_corrente()?->id),
        ]);
        $aula->fill(array_diff_key($dati, ['materie' => 1, 'classi' => 1]) + ['attiva' => $aula->exists ? $request->boolean('attiva') : true])->save();
        $aula->materie()->sync($aula->tipo === 'aula' ? [] : ($dati['materie'] ?? []));
        $scelte = $aula->tipo === 'aula' ? ($dati['classi'] ?? []) : [];
        Classe::correnti()->where('aula_id', $aula->id)->whereNotIn('id', $scelte)->get()->each->update(['aula_id' => null]);
        Classe::correnti()->whereIn('id', $scelte)->get()->each->update(['aula_id' => $aula->id]);

        return $this->fatto("{$aula->nome} salvata.");
    }

    public function destroy(Aula $aula)
    {
        $aula->delete();

        return $this->fatto('Locale eliminato: le lezioni che lo usavano restano in orario senza aula.');
    }

    public function esporta(string $formato, EsportaTabella $esporta)
    {
        return $esporta->risposta($formato, 'Aule e laboratori', ['Nome', 'Tipo', 'Sede', 'Posti', 'Classi insieme', 'Materie'],
            Aula::with('materie')->orderBy('tipo')->orderBy('nome')->get()->map(fn ($a) => [$a->nome, etichetta('tipi_aula', $a->tipo), $a->sede, $a->posti, $a->classi_insieme, $a->materie->pluck('nome')->join(', ')]));
    }
}
