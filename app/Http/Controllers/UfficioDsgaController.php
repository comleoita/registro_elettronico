<?php

namespace App\Http\Controllers;

use App\Models\ScadenzaDsga;
use App\Services\UfficioDsga;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Pagina di lavoro del DSGA: compiti, scadenze e collegamenti. La aprono anche il suo sostituto e la dirigenza. */
class UfficioDsgaController extends Controller
{
    public function index(Request $request, UfficioDsga $ufficio)
    {
        $scadenze = $ufficio->scadenze();

        return view('dsga.index', [
            'compiti' => $ufficio->compiti($request->user()), 'nome' => nome_dsga(), 'gestisce' => $request->user()->gestisceUfficioDsga(),
            'aperte' => $scadenze->whereNull('fatto_il'), 'fatte' => $scadenze->whereNotNull('fatto_il')->sortByDesc('fatto_il')->take(20),
        ]);
    }

    /** Aggiunge una scadenza propria oppure sposta una di quelle di legge. */
    public function salva(Request $request)
    {
        $this->consenti($request->user()->gestisceUfficioDsga());
        $dati = $request->validate(['titolo' => 'required_without:chiave|nullable|string|max:200', 'scadenza' => 'required|date|after:2000-01-01|before:2100-01-01', 'note' => 'nullable|string|max:500'] + $this->regole());
        $this->voce($dati)->fill(['scadenza' => $dati['scadenza'], 'note' => $dati['note'] ?? null])->save();

        return $this->fatto('Scadenza salvata.');
    }

    /** Segna come fatta, o di nuovo da fare. */
    public function fatta(Request $request)
    {
        $u = $request->user();
        $this->consenti($u->gestisceUfficioDsga());
        $v = $this->voce($request->validate(['id' => 'required_without:chiave|nullable|integer'] + $this->regole()));
        $v->fill($v->fatto_il ? ['fatto_il' => null, 'fatto_da' => null] : ['fatto_il' => now(), 'fatto_da' => $u->nominativo])->save();

        return $this->fatto($v->fatto_il ? 'Scadenza segnata come fatta.' : 'Scadenza di nuovo da fare.');
    }

    public function elimina(Request $request, ScadenzaDsga $scadenza)
    {
        $this->consenti($request->user()->gestisceUfficioDsga());
        $scadenza->delete();

        return $this->fatto($scadenza->chiave ? 'Data riportata a quella di legge.' : 'Scadenza eliminata.');
    }

    private function regole(): array
    {
        return ['id' => 'nullable|integer', 'chiave' => ['nullable', Rule::in(array_keys(UfficioDsga::DI_LEGGE))], 'anno' => 'required_with:chiave|nullable|integer|between:2000,2100'];
    }

    private function voce(array $dati): ScadenzaDsga
    {
        if ($chiave = $dati['chiave'] ?? null) {
            [$giorno, $titolo] = UfficioDsga::DI_LEGGE[$chiave];

            return ScadenzaDsga::firstOrNew(['chiave' => $chiave, 'anno' => (int) $dati['anno']], ['titolo' => $titolo, 'scadenza' => "{$dati['anno']}-$giorno"]);
        }
        $v = ! empty($dati['id']) ? ScadenzaDsga::whereNull('chiave')->findOrFail($dati['id']) : new ScadenzaDsga;

        return isset($dati['titolo']) ? $v->fill(['titolo' => $dati['titolo']]) : $v;
    }
}
