<?php

namespace App\Http\Controllers;

use App\Services\CriteriCredito;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Criteri del credito scolastico deliberati dal Collegio: li riporta la dirigenza. */
class CriteriCreditoController extends Controller
{
    public function edit(Request $request, CriteriCredito $criteri)
    {
        $this->consenti($request->user()->dirigenza());

        return view('scrutini.criteri-credito', ['r' => $criteri->regole()]);
    }

    public function update(Request $request, CriteriCredito $criteri)
    {
        $this->consenti($request->user()->dirigenza());
        $dati = $request->validate([
            'attivi' => 'nullable|array', 'attivi.*' => Rule::in(array_keys(CriteriCredito::AUTOMATICI)),
            'assenze' => 'required|integer|between:0,25', 'altri' => 'nullable|string|max:3000', 'minimo' => 'required|integer|between:1,10',
        ]);
        $altri = array_values(array_unique(array_filter(array_map(fn ($t) => mb_substr(trim($t), 0, 200), preg_split('/\R/u', (string) ($dati['altri'] ?? ''))))));
        $attivi = array_values($dati['attivi'] ?? []);
        if (count($attivi) + count($altri) < $dati['minimo']) {
            throw ValidationException::withMessages(['minimo' => 'I criteri scelti sono meno di quelli richiesti: nessuno potrebbe avere il massimo.']);
        }
        $criteri->salva(['attivi' => $attivi, 'assenze' => (int) $dati['assenze'], 'altri' => $altri, 'minimo' => (int) $dati['minimo'], 'sospesi_minimo' => $request->boolean('sospesi_minimo')]);

        return $this->fatto('Criteri del credito salvati.');
    }
}
