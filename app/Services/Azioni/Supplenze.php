<?php

namespace App\Services\Azioni;

use App\Models\AssenzaDocente;
use App\Models\Docente;
use App\Models\OraLezione;
use App\Models\Sostituzione;
use App\Services\ControlliUscita;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Assenze dei docenti e supplenze lunghe. Vale per le pagine e per le API. */
class Supplenze extends Azione
{
    public function __construct(private ControlliUscita $controlli) {}

    public function index(Request $request): array
    {
        $data = $request->date('data') ?? today();

        return [
            'data' => $data, 'ore' => OraLezione::orderBy('numero')->pluck('numero')->mapWithKeys(fn ($n) => [$n => "{$n}ª ora"]),
            'assenti' => AssenzaDocente::valideIl($data->format('Y-m-d'))->with(['docente', 'richiesta', 'autorizzazione'])->get()->sortBy('docente.nominativo')->values(),
            'lunghe' => Sostituzione::with(['cattedra.docente', 'cattedra.classe', 'cattedra.materia', 'supplente'])->where('al', '>=', today()->format('Y-m-d'))->orderBy('dal')->get(),
            'tutti' => Docente::where('attivo', true)->orderBy('cognome')->orderBy('nome')->get(),
        ];
    }

    public function assenza(Request $request): Esito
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
            $this->rifiuta('Le ore si indicano solo per l\'assenza di un giorno.');
        }
        $nuova = new AssenzaDocente($dati);
        if ($gia = $nuova->doppione()) {
            $this->rifiuta("{$gia->docente->nominativo} risulta già assente {$gia->descrizione}. Per cambiarla, elimina prima quell'assenza.");
        }
        $nuova->save();
        $uscite = $this->controlli->accompagna($nuova);

        return $this->fatto('Assenza registrata.'.($uscite->isEmpty() ? '' : ' Attenzione: è accompagnatore di '.$uscite->map(fn ($a) => "\"{$a->titolo}\" ({$a->periodo})")->join(', ').', serve un altro docente.'));
    }

    public function eliminaAssenza(AssenzaDocente $assenza): Esito
    {
        if ($assenza->autorizzazione_id) {
            $this->rifiuta('Questa assenza dipende da un\'uscita: togli il docente dagli accompagnatori.');
        }
        $assenza->delete();

        return $this->fatto('Assenza eliminata.');
    }
}
