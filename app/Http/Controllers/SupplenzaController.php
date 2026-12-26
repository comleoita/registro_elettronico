<?php

namespace App\Http\Controllers;

use App\Models\AssenzaDocente;
use App\Models\Docente;
use App\Models\OraLezione;
use App\Models\Sostituzione;
use App\Services\ControlliUscita;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Assenze dei docenti e supplenze lunghe su cattedra; le ore di ogni giorno si coprono nel pannello Sostituzioni. */
class SupplenzaController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->date('data') ?? today();

        return view('supplenze.index', [
            'data' => $data, 'ore' => OraLezione::orderBy('numero')->pluck('numero')->mapWithKeys(fn ($n) => [$n => "{$n}ª ora"]),
            'assenti' => AssenzaDocente::valideIl($data->format('Y-m-d'))->with(['docente', 'richiesta', 'autorizzazione'])->get()->sortBy('docente.nominativo')->values(),
            'lunghe' => Sostituzione::with(['cattedra.docente', 'cattedra.classe', 'cattedra.materia', 'supplente'])->where('al', '>=', today()->format('Y-m-d'))->orderBy('dal')->get(),
            'tutti' => Docente::where('attivo', true)->orderBy('cognome')->orderBy('nome')->get(),
        ]);
    }

    public function assenza(Request $request, ControlliUscita $controlli)
    {
        $dati = $request->validate([
            'docente_id' => 'required|exists:docenti,id',
            'dal' => 'required|date',
            'al' => 'required|date|after_or_equal:dal',
            'motivo' => ['required', Rule::in(array_keys(config('registro.motivi_assenza_docente')))],
            'ora_da' => 'nullable|required_with:ora_a|exists:ore_lezione,numero',
            'ora_a' => ['nullable', 'exists:ore_lezione,numero', ...($request->filled('ora_da') ? ['gte:ora_da'] : [])],
        ]);
        if (! empty($dati['ora_da']) && $dati['dal'] !== $dati['al']) {
            return back()->withInput()->withErrors('Le ore si indicano solo per l\'assenza di un giorno.');
        }
        $nuova = new AssenzaDocente($dati);
        if ($gia = $nuova->doppione()) {
            return back()->withInput()->withErrors("{$gia->docente->nominativo} risulta già assente {$gia->descrizione}. Per cambiarla, elimina prima quell'assenza.");
        }
        $nuova->save();
        $uscite = $controlli->accompagna($nuova);

        return $this->fatto('Assenza registrata.'.($uscite->isEmpty() ? '' : ' Attenzione: è accompagnatore di '.$uscite->map(fn ($a) => "\"{$a->titolo}\" ({$a->periodo})")->join(', ').', serve un altro docente.'));
    }

    public function eliminaAssenza(AssenzaDocente $assenza)
    {
        if ($assenza->autorizzazione_id) {
            return back()->withErrors('Questa assenza dipende da un\'uscita: togli il docente dagli accompagnatori.');
        }
        $assenza->delete();

        return $this->fatto('Assenza eliminata.');
    }
}
